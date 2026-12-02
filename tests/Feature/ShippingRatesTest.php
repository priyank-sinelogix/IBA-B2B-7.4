<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\ShippingCountry;
use App\Models\ShippingRateVersion;
use App\Models\ShippingService;
use App\Models\User;
use App\Services\ShippingRateBook;
use App\Services\ShippingRateImporter;
use App\Support\SimpleXlsx;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Runs against the configured database inside a transaction that is rolled back, and clears the
 * shipping tables first (also rolled back), so it is safe on a development database.
 */
class ShippingRatesTest extends TestCase
{
    use DatabaseTransactions;

    /** @var User */
    private $admin;
    /** @var User */
    private $customer;
    private $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['shipping_rates', 'shipping_rate_versions', 'shipping_services', 'shipping_countries'] as $table) {
            DB::table($table)->delete();
        }

        $this->admin = User::forceCreate(['name' => 'Rates Admin', 'email' => 'rates-admin-'.uniqid().'@example.test', 'password' => bcrypt('x'), 'role' => 'admin', 'is_active' => true]);
        $company = Company::create(['name' => 'Rates Co', 'code' => 'RATES-'.uniqid(), 'is_active' => true]);
        $this->customer = User::forceCreate(['name' => 'Rates Customer', 'email' => 'rates-cust-'.uniqid().'@example.test', 'password' => bcrypt('x'), 'role' => 'customer', 'company_id' => $company->id, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        foreach (Storage::disk('local')->files('shipping-rates') as $file) {
            Storage::disk('local')->delete($file);
        }
        foreach ($this->tempFiles as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    // ------------------------------------------------------------------ helpers

    private function csv(array $rows): UploadedFile
    {
        $out = '';
        foreach ($rows as $row) {
            $out .= implode(',', array_map(function ($c) {
                return strpos((string) $c, ',') !== false ? '"'.$c.'"' : $c;
            }, $row))."\n";
        }

        return UploadedFile::fake()->createWithContent('rates.csv', $out);
    }

    private function longRows(): array
    {
        return [
            ['Country', 'Service', 'Weight (g)', 'Rate (USD)'],
            ['Spain', 'DHL E-COMM', 50, '10.00'],
            ['Spain', 'DHL E-COMM', 100, '11.00'],
            ['Spain', 'DHL E-COMM', 150, '12.00'],
            ['Spain', 'FPO', 50, '8.00'],
            ['Spain', 'FPO', 100, '9.00'],
            ['France', 'FPO', 50, '9.50'],
        ];
    }

    /** Uploads a CSV through the real endpoint and returns the draft. */
    private function uploadDraft(array $rows = null, string $mode = 'replace'): ShippingRateVersion
    {
        $this->actingAs($this->admin)->post('/admin/shipping-rates/upload', [
            'file' => $this->csv($rows ?: $this->longRows()),
            'mode' => $mode,
            'strict' => 1,
        ])->assertRedirect('/admin/shipping-rates');

        return ShippingRateVersion::draft();
    }

    private function publish(ShippingRateVersion $draft, string $date = null): void
    {
        $this->actingAs($this->admin)->post('/admin/shipping-rates/draft/publish', [
            'effective_date' => $date ?: now()->format('Y-m-d'),
        ])->assertRedirect('/admin/shipping-rates');
    }

    // ------------------------------------------------------------------ import

    public function test_a_long_csv_creates_countries_services_and_draft_rates()
    {
        $draft = $this->uploadDraft();

        $this->assertNotNull($draft);
        $this->assertSame(6, DB::table('shipping_rates')->where('version_id', $draft->id)->count());
        $this->assertSame(['France', 'Spain'], ShippingCountry::orderBy('name')->pluck('name')->all());
        $this->assertSame(['DHL E-COMM', 'FPO'], ShippingService::orderBy('name')->pluck('name')->all());
        $this->assertFalse((bool) ShippingService::where('name', 'DHL E-COMM')->value('is_ddp'), 'new services start as "duties extra"');
        $this->assertTrue($draft->fresh()->import_report['applied']);
    }

    public function test_a_wide_layout_with_kg_weights_and_blank_cells_is_understood()
    {
        $draft = $this->uploadDraft([
            ['Country', 'Weight (kg)', 'DHL-ECOMM', 'FPO (1)'],
            ['Spain', '0.05', '10', ''],
            ['Spain', '0.1', '11', '9'],
            ['Spain', '1.5 kg', '20', '15'],
        ]);

        $rows = DB::table('shipping_rates')->where('version_id', $draft->id)->orderBy('weight_g')->orderBy('service_id')->get();
        $this->assertCount(5, $rows, 'the blank cell means no rate');
        $this->assertSame([50, 100, 100, 1500, 1500], $rows->pluck('weight_g')->map(function ($w) {
            return (int) $w;
        })->all());
        $this->assertTrue(ShippingService::where('name', 'FPO (1)')->exists(), 'service names are kept exactly as written');
    }

    public function test_strict_mode_saves_nothing_when_a_row_has_an_error()
    {
        $rows = $this->longRows();
        $rows[] = ['Spain', 'FPO', 150, 'abc'];

        $this->actingAs($this->admin)->post('/admin/shipping-rates/upload', ['file' => $this->csv($rows), 'mode' => 'replace', 'strict' => 1])
            ->assertRedirect('/admin/shipping-rates');

        $this->assertNull(ShippingRateVersion::draft(), 'no draft is left behind');
        $this->assertSame(0, DB::table('shipping_rates')->count());
        $this->assertSame(0, ShippingCountry::count(), 'nothing created either');
    }

    public function test_without_strict_mode_good_rows_are_saved_and_bad_ones_reported()
    {
        $rows = $this->longRows();
        $rows[] = ['Spain', 'FPO', 150, '-1'];
        $rows[] = ['', 'FPO', 200, '5'];

        $this->actingAs($this->admin)->post('/admin/shipping-rates/upload', ['file' => $this->csv($rows), 'mode' => 'replace'])
            ->assertRedirect('/admin/shipping-rates');

        $draft = ShippingRateVersion::draft();
        $this->assertSame(6, DB::table('shipping_rates')->where('version_id', $draft->id)->count());
        $this->assertSame(2, $draft->import_report['errors']);
    }

    public function test_duplicates_use_the_later_value_and_odd_prices_are_rounded()
    {
        $draft = $this->uploadDraft([
            ['Country', 'Service', 'Weight (g)', 'Rate (USD)'],
            ['Spain', 'FPO', 50, '5.00'],
            ['Spain', 'FPO', 50, '6.00'],
            ['Spain', 'FPO', 100, '$7.126'],
        ]);

        $this->assertSame(2, DB::table('shipping_rates')->where('version_id', $draft->id)->count());
        $this->assertEquals(6.00, DB::table('shipping_rates')->where('weight_g', 50)->value('price'));
        $this->assertEquals(7.13, DB::table('shipping_rates')->where('weight_g', 100)->value('price'));
        $this->assertSame(1, $draft->fresh()->import_report['duplicates']);
    }

    public function test_update_mode_only_replaces_the_pairs_named_in_the_file()
    {
        $first = $this->uploadDraft();
        $this->publish($first);

        $draft = $this->uploadDraft([
            ['Country', 'Service', 'Weight (g)', 'Rate (USD)'],
            ['Spain', 'FPO', 50, '99.00'],
        ], 'update');

        $this->assertNotSame($first->id, $draft->id);
        $rows = DB::table('shipping_rates')->where('version_id', $draft->id)->count();
        $this->assertSame(5, $rows, 'Spain/FPO had 2 rows, now 1; all other rows were copied from the live chart');
        $this->assertEquals(99.00, DB::table('shipping_rates')->where('version_id', $draft->id)->where('weight_g', 50)
            ->where('service_id', ShippingService::where('name', 'FPO')->value('id'))
            ->where('country_id', ShippingCountry::where('name', 'Spain')->value('id'))->value('price'));
    }

    public function test_an_xlsx_workbook_with_two_sheets_imports()
    {
        $this->assertTrue(SimpleXlsx::available(), 'zip/xml extensions are needed for this test');
        $path = tempnam(sys_get_temp_dir(), 'rt').'.xlsx';
        $this->tempFiles[] = $path;
        SimpleXlsx::write($path, [
            'Up to 5 kg' => [['Country', 'Weight (g)', 'DHL ECOMM'], ['Spain', 50, 10.5], ['Spain', 100, 11.25]],
            'Above 5 kg' => [['Country', 'Weight (g)', 'DHL ECOMM'], ['Spain', 5500, 40]],
            'Notes' => [['This sheet has no header we know']],
        ]);

        $parsed = app(ShippingRateImporter::class)->parse($path, 'rates.xlsx');

        $this->assertCount(3, $parsed['rows']);
        $this->assertSame('skipped', $parsed['sheets']['Notes']['layout']);
        $this->assertSame(['Spain', 'DHL ECOMM', 5500, 40.0], array_slice($parsed['rows'][2], 0, 4));
    }

    // ------------------------------------------------------------------ look-up

    public function test_lookup_charges_the_next_slab_and_flags_services_that_stop_early()
    {
        $draft = $this->uploadDraft();
        ShippingService::where('name', 'DHL E-COMM')->update(['is_ddp' => true]);
        $this->publish($draft);
        $version = ShippingRateVersion::live();
        $spain = ShippingCountry::where('name', 'Spain')->value('id');
        $book = app(ShippingRateBook::class);

        $byName = function ($weight) use ($book, $version, $spain) {
            return collect($book->lookup($version, $spain, $weight))->keyBy('name');
        };

        $r = $byName(60);
        $this->assertEquals(11.00, $r['DHL E-COMM']['price'], '60 g is charged at the 100 g slab');
        $this->assertSame(100, $r['DHL E-COMM']['slab_g']);
        $this->assertTrue($r['DHL E-COMM']['is_ddp']);
        $this->assertFalse($r['FPO']['is_ddp']);
        $this->assertEquals(8.00, $byName(50)['FPO']['price'], 'exactly on a slab');

        $r = $byName(120);
        $this->assertEquals(12.00, $r['DHL E-COMM']['price']);
        $this->assertNull($r['FPO']['price'], 'FPO stops at 100 g');
        $this->assertSame(100, $r['FPO']['max_g']);

        $this->assertNull($byName(151)['DHL E-COMM']['price'], 'beyond the chart = contact the team');
    }

    public function test_a_service_that_only_starts_at_a_heavy_slab_is_not_quoted_for_a_light_parcel()
    {
        $draft = $this->uploadDraft([
            ['Country', 'Service', 'Weight (g)', 'Rate (USD)'],
            ['Spain', 'FPO', 50, '8.00'],
            ['Spain', 'FPO', 5000, '30.00'],
            ['Spain', 'XINDUS', 5500, '33.86'],
            ['Spain', 'XINDUS', 6000, '36.62'],
        ]);
        $this->publish($draft);
        $version = ShippingRateVersion::live();
        $spain = ShippingCountry::where('name', 'Spain')->value('id');
        $book = app(ShippingRateBook::class);
        $at = function ($weight) use ($book, $version, $spain) {
            return collect($book->lookup($version, $spain, $weight))->keyBy('name');
        };

        $r = $at(1000);
        $this->assertNull($r['XINDUS']['price'], 'XINDUS has no rate at 1 kg — the PDF shows a blank cell there');
        $this->assertTrue($r['XINDUS']['below_range']);
        $this->assertSame(5500, $r['XINDUS']['min_g']);
        $this->assertEquals(30.00, $r['FPO']['price']);
        $this->assertFalse($r['FPO']['below_range']);

        $r = $at(5200);
        $this->assertEquals(33.86, $r['XINDUS']['price'], 'between the last light slab and the first heavy slab it is charged at the heavy slab');
        $this->assertSame(5500, $r['XINDUS']['slab_g']);
        $this->assertFalse($r['XINDUS']['below_range']);
        $this->assertNull($r['FPO']['price'], 'FPO stops at 5 kg');
        $this->assertFalse($r['FPO']['below_range']);

        $page = $this->actingAs($this->customer)->get('/shipping-rates?country='.$spain.'&weight=1&unit=kg')->assertOk();
        $page->assertSee('This service starts at 5.5 kg');
        // the full slab table (collapsed) still lists 5,500 g; only the quoted-rate cell must stay empty
        $page->assertDontSee('<span class="sr-price">$33.86</span>', false);
    }

    // ------------------------------------------------------------------ publishing

    public function test_publishing_makes_the_chart_live_and_keeps_history()
    {
        $v1 = $this->uploadDraft();
        $this->publish($v1, now()->subDays(10)->format('Y-m-d'));
        $this->assertSame($v1->id, ShippingRateVersion::live()->id);
        $this->assertNotNull($v1->fresh()->pdf_path, 'the PDF is generated at publish time');
        $this->assertTrue(Storage::disk('local')->exists($v1->fresh()->pdf_path));

        $v2 = $this->uploadDraft([
            ['Country', 'Service', 'Weight (g)', 'Rate (USD)'],
            ['Spain', 'FPO', 50, '1.00'],
        ]);
        $this->publish($v2);

        $this->assertSame($v2->id, ShippingRateVersion::live()->id);
        $this->assertSame(6, DB::table('shipping_rates')->where('version_id', $v1->id)->count(), 'the old version is untouched');
    }

    public function test_a_future_dated_version_waits_for_its_date()
    {
        $v1 = $this->uploadDraft();
        $this->publish($v1);
        $v2 = $this->uploadDraft([['Country', 'Service', 'Weight (g)', 'Rate (USD)'], ['Spain', 'FPO', 50, '1.00']]);
        $this->publish($v2, now()->addDays(5)->format('Y-m-d'));

        $this->assertSame($v1->id, ShippingRateVersion::live()->id, 'customers keep seeing the old chart');
        $this->assertSame([$v2->id], ShippingRateVersion::scheduled()->pluck('id')->all());
    }

    public function test_a_date_earlier_than_the_live_chart_is_refused()
    {
        $v1 = $this->uploadDraft();
        $this->publish($v1);
        $v2 = $this->uploadDraft();

        $this->actingAs($this->admin)->post('/admin/shipping-rates/draft/publish', ['effective_date' => now()->subDays(3)->format('Y-m-d')])
            ->assertSessionHas('error');
        $this->assertTrue($v2->fresh()->isDraft());
    }

    public function test_an_empty_draft_cannot_be_published()
    {
        $this->actingAs($this->admin)->post('/admin/shipping-rates/draft/start', ['from' => 'empty']);
        $this->actingAs($this->admin)->post('/admin/shipping-rates/draft/publish', ['effective_date' => now()->format('Y-m-d')])
            ->assertSessionHas('error');
        $this->assertNull(ShippingRateVersion::live());
    }

    public function test_restoring_an_old_version_creates_a_draft_copy()
    {
        $v1 = $this->uploadDraft();
        $this->publish($v1);

        $this->actingAs($this->admin)->post('/admin/shipping-rates/versions/'.$v1->id.'/restore')->assertRedirect('/admin/shipping-rates');

        $draft = ShippingRateVersion::draft();
        $this->assertNotNull($draft);
        $this->assertNotSame($v1->id, $draft->id);
        $this->assertSame(6, DB::table('shipping_rates')->where('version_id', $draft->id)->count());
    }

    // ------------------------------------------------------------------ editing the draft

    public function test_percentage_and_fixed_adjustments_change_only_the_chosen_service()
    {
        $draft = $this->uploadDraft();
        $fpo = ShippingService::where('name', 'FPO')->value('id');

        $this->actingAs($this->admin)->post('/admin/shipping-rates/draft/adjust', ['service_id' => $fpo, 'type' => 'percent', 'value' => 10])->assertSessionHas('success');
        $this->assertEquals(8.80, DB::table('shipping_rates')->where('version_id', $draft->id)->where('service_id', $fpo)->where('weight_g', 50)->where('country_id', ShippingCountry::where('name', 'Spain')->value('id'))->value('price'));
        $this->assertEquals(10.00, DB::table('shipping_rates')->where('version_id', $draft->id)->where('service_id', ShippingService::where('name', 'DHL E-COMM')->value('id'))->where('weight_g', 50)->value('price'));

        $this->actingAs($this->admin)->post('/admin/shipping-rates/draft/adjust', ['service_id' => $fpo, 'type' => 'fixed', 'value' => -100])->assertSessionHas('error');
        $this->assertEquals(8.80, DB::table('shipping_rates')->where('version_id', $draft->id)->where('service_id', $fpo)->where('weight_g', 50)->where('country_id', ShippingCountry::where('name', 'Spain')->value('id'))->value('price'), 'a change that would make a price negative is refused as a whole');
    }

    public function test_the_country_grid_saves_from_one_json_field()
    {
        $draft = $this->uploadDraft();
        $spain = ShippingCountry::where('name', 'Spain')->first();
        $dhl = ShippingService::where('name', 'DHL E-COMM')->value('id');
        $fpo = ShippingService::where('name', 'FPO')->value('id');

        $payload = ['services' => [$dhl, $fpo], 'rows' => [
            ['w' => '50', 'p' => [$dhl => '10.50', $fpo => '']],
            ['w' => '200', 'p' => [$dhl => '13.00', $fpo => '10.00']],
            ['w' => '', 'p' => []],
        ]];
        $this->actingAs($this->admin)->put('/admin/shipping-rates/draft/countries/'.$spain->id, ['payload' => json_encode($payload)])->assertSessionHas('success');

        $rows = DB::table('shipping_rates')->where('version_id', $draft->id)->where('country_id', $spain->id)->orderBy('weight_g')->orderBy('service_id')->get();
        $this->assertCount(3, $rows);
        $this->assertSame(1, DB::table('shipping_rates')->where('version_id', $draft->id)->where('country_id', ShippingCountry::where('name', 'France')->value('id'))->count(), 'other countries are untouched');
    }

    public function test_published_versions_cannot_be_edited()
    {
        $v1 = $this->uploadDraft();
        $this->publish($v1);
        $this->actingAs($this->admin)->post('/admin/shipping-rates/draft/adjust', ['type' => 'percent', 'value' => 50])->assertRedirect('/admin/shipping-rates');
        $this->assertEquals(10.00, DB::table('shipping_rates')->where('version_id', $v1->id)->where('weight_g', 50)->where('service_id', ShippingService::where('name', 'DHL E-COMM')->value('id'))->value('price'));
    }

    // ------------------------------------------------------------------ admin pages and masters

    public function test_admin_pages_render()
    {
        $draft = $this->uploadDraft();
        $this->publish($draft);
        $draft = $this->uploadDraft();
        $spain = ShippingCountry::where('name', 'Spain')->value('id');

        foreach ([
            '/admin/shipping-rates', '/admin/shipping-rates/services', '/admin/shipping-rates/countries', '/admin/shipping-rates/draft',
            '/admin/shipping-rates/draft/countries/'.$spain, '/admin/shipping-rates/draft/countries/'.$spain.'?service='.ShippingService::value('id'),
            '/admin/shipping-rates/versions/'.$draft->id.'/preview', '/admin/shipping-rates/versions/'.$draft->id.'/preview?country='.$spain.'&weight=0.07&unit=kg',
            '/admin/shipping-rates/sample/long', '/admin/shipping-rates/sample/wide', '/admin/shipping-rates/sample/long?format=csv',
            '/admin/shipping-rates/versions/'.$draft->id.'/export', '/admin/shipping-rates/versions/'.$draft->id.'/export?format=csv',
        ] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk();
        }

        $this->actingAs($this->admin)->get('/admin/shipping-rates/versions/'.$draft->id.'/pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_services_can_be_added_changed_and_only_deleted_when_unused()
    {
        $this->actingAs($this->admin)->post('/admin/shipping-rates/services', ['name' => 'Brand New  Courier', 'is_ddp' => 1])->assertSessionHas('success');
        $svc = ShippingService::where('name', 'Brand New Courier')->first();
        $this->assertNotNull($svc, 'extra spaces are collapsed');
        $this->assertTrue($svc->is_ddp);

        $this->actingAs($this->admin)->post('/admin/shipping-rates/services', ['name' => 'brand new courier'])->assertSessionHasErrors('name');

        $this->actingAs($this->admin)->put('/admin/shipping-rates/services/'.$svc->id, ['name' => 'Brand New Courier', 'is_active' => 1])->assertSessionHas('success');
        $this->assertFalse($svc->fresh()->is_ddp, 'an unticked box means off');

        $this->uploadDraft();
        $fpo = ShippingService::where('name', 'FPO')->first();
        $this->actingAs($this->admin)->delete('/admin/shipping-rates/services/'.$fpo->id)->assertSessionHas('error');
        $this->assertTrue(ShippingService::where('id', $fpo->id)->exists());

        $this->actingAs($this->admin)->delete('/admin/shipping-rates/services/'.$svc->id)->assertSessionHas('success');
        $this->assertFalse(ShippingService::where('id', $svc->id)->exists());
    }

    // ------------------------------------------------------------------ customer portal

    public function test_the_customer_page_needs_a_login_and_admin_pages_need_an_admin()
    {
        $this->get('/shipping-rates')->assertRedirect();
        $this->get('/admin/shipping-rates')->assertRedirect();
        $this->actingAs($this->customer)->get('/admin/shipping-rates')->assertStatus(403);
    }

    public function test_customers_see_only_the_live_chart_and_never_a_draft()
    {
        $this->actingAs($this->customer)->get('/shipping-rates')->assertOk()->assertSee('not available yet');

        $draft = $this->uploadDraft();
        $this->actingAs($this->customer)->get('/shipping-rates')->assertOk()->assertSee('not available yet');

        ShippingService::where('name', 'DHL E-COMM')->update(['is_ddp' => true]);
        $this->publish($draft);
        $spain = ShippingCountry::where('name', 'Spain')->value('id');

        $this->actingAs($this->customer)->get('/shipping-rates')->assertOk()
            ->assertSee('Find a shipping rate')->assertSee('Spain')->assertSee('France')
            ->assertSee('Important information')->assertSee('Download PDF');

        $page = $this->actingAs($this->customer)->get('/shipping-rates?country='.$spain.'&weight=60&unit=g')->assertOk();
        $page->assertSee('DHL E-COMM')->assertSee('$11.00')->assertSee('$9.00')
            ->assertSee('DDP')->assertSee('Duties &amp; taxes extra', false)->assertSee('Charged at the 100 g slab');

        $page = $this->actingAs($this->customer)->get('/shipping-rates?country='.$spain.'&weight=0.12&unit=kg')->assertOk();
        $page->assertSee('$12.00')->assertSee('contact our team')->assertSee('chart ends at 100 g');

        $this->actingAs($this->customer)->get('/shipping-rates?country='.$spain.'&weight=abc&unit=kg')->assertOk()->assertSee('Enter a weight greater than zero');
        $this->actingAs($this->customer)->get('/shipping-rates?country=999999&weight=1&unit=kg')->assertOk()->assertSee('choose a country from the list');
    }

    public function test_inactive_services_and_countries_are_hidden_from_customers()
    {
        $draft = $this->uploadDraft();
        $this->publish($draft);
        ShippingService::where('name', 'FPO')->update(['is_active' => false]);
        ShippingCountry::where('name', 'France')->update(['is_active' => false]);
        $spain = ShippingCountry::where('name', 'Spain')->value('id');

        $page = $this->actingAs($this->customer)->get('/shipping-rates?country='.$spain.'&weight=60&unit=g')->assertOk();
        $page->assertDontSee('>FPO<', false)->assertSee('DHL E-COMM');
        $this->assertCount(1, app(ShippingRateBook::class)->countriesWithRates(ShippingRateVersion::live()), 'France is inactive');
    }

    public function test_customers_can_view_and_download_the_pdf_of_the_live_chart_only()
    {
        $this->actingAs($this->customer)->get('/shipping-rates/pdf')->assertStatus(404);

        $draft = $this->uploadDraft();
        $this->actingAs($this->customer)->get('/shipping-rates/pdf')->assertStatus(404);

        $this->publish($draft);
        $inline = $this->actingAs($this->customer)->get('/shipping-rates/pdf')->assertOk();
        $this->assertStringStartsWith('inline', $inline->headers->get('content-disposition'));
        $this->assertStringContainsString('Sewgo-Shipping-Rates-'.now()->format('Y-m-d').'.pdf', $inline->headers->get('content-disposition'));

        $download = $this->actingAs($this->customer)->get('/shipping-rates/pdf?download=1')->assertOk();
        $this->assertStringStartsWith('attachment', $download->headers->get('content-disposition'));

        $file = Storage::disk('local')->get(ShippingRateVersion::live()->pdf_path);
        $this->assertStringStartsWith('%PDF-', $file);

        $spain = ShippingCountry::where('name', 'Spain')->value('id');
        $this->actingAs($this->customer)->get('/shipping-rates/pdf?country='.$spain)->assertOk();
        $this->actingAs($this->customer)->get('/shipping-rates/pdf?country=999999')->assertStatus(404);
    }

    public function test_the_menu_item_sits_right_after_shipments_in_both_portals()
    {
        $customerMenu = $this->actingAs($this->customer)->get('/shipping-rates')->getContent();
        $this->assertLessThan(strpos($customerMenu, 'Shipping Rates</p>'), strpos($customerMenu, 'Shipments</p>'));
        $this->assertLessThan(strpos($customerMenu, 'Design &amp; Fabric Library</p>'), strpos($customerMenu, 'Shipping Rates</p>'));

        $adminMenu = $this->actingAs($this->admin)->get('/admin/shipping-rates')->getContent();
        $this->assertLessThan(strpos($adminMenu, 'Shipping Rates</p>'), strpos($adminMenu, 'Shipments</p>'));
        $this->assertLessThan(strpos($adminMenu, 'Design &amp; Fabric Library'), strpos($adminMenu, 'Shipping Rates</p>'));
    }

    // ------------------------------------------------------------------ health check

    public function test_price_drops_and_sharp_jumps_are_reported_but_kept()
    {
        $draft = $this->uploadDraft([
            ['Country', 'Service', 'Weight (g)', 'Rate (USD)'],
            ['Spain', 'FPO', 50, '10'],
            ['Spain', 'FPO', 100, '9'],
            ['Spain', 'FPO', 150, '20'],
            ['Spain', 'FPO', 200, '21'],
        ]);

        $health = app(ShippingRateBook::class)->health($draft);
        $this->assertSame(1, $health['decreases']['count']);
        $this->assertSame(1, $health['jumps']['count']);
        $this->assertSame(4, DB::table('shipping_rates')->where('version_id', $draft->id)->count(), 'the chart is kept as supplied');
    }
}
