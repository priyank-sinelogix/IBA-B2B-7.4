<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ShippingCountry;
use App\Models\ShippingRateVersion;
use App\Services\ShippingRateBook;
use App\Services\ShippingRatePdf;
use Illuminate\Http\Request;

/** Customer-facing Shipping Rates page: country + weight look-up, and the PDF chart. */
class ShippingRateWebController extends Controller
{
    public function index(Request $request, ShippingRateBook $book)
    {
        $version = ShippingRateVersion::live();
        if (! $version) {
            return view('shipping-rates.index', ['version' => null]);
        }

        $search = $book->search($version, $request->query('country'), $request->query('weight'), $request->query('unit'));

        return view('shipping-rates.index', $search + ['version' => $version]);
    }

    public function pdf(Request $request, ShippingRatePdf $pdf)
    {
        $version = ShippingRateVersion::live();
        abort_unless($version, 404);

        $disposition = $request->boolean('download') ? 'attachment' : 'inline';
        $countryId = (int) $request->query('country') ?: null;

        if ($countryId) {
            $country = ShippingCountry::where('is_active', true)->find($countryId);
            abort_unless($country, 404);

            return response($pdf->render($version, $country->id), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => $disposition.'; filename="'.$pdf->filenameFor($version, $country->name).'"',
            ]);
        }

        return response()->file($pdf->stored($version), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$pdf->filenameFor($version).'"',
        ]);
    }
}
