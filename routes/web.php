<?php

use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\SampleWebController;
use App\Http\Controllers\Web\OrderWebController;
use App\Http\Controllers\Web\ShipmentWebController;
use App\Http\Controllers\Web\FinanceWebController;
use App\Http\Controllers\Web\MessageWebController;
use App\Http\Controllers\Web\SampleRequestWebController;
use App\Http\Controllers\Web\BrandingAssetWebController;
use App\Http\Controllers\Admin\Web\AdminAuthController;
use App\Http\Controllers\Admin\Web\CompanyController;
use App\Http\Controllers\Admin\Web\LedgerController;
use App\Http\Controllers\Admin\Web\AuditLogController;
use App\Http\Controllers\Admin\Web\SkuController;
use App\Http\Controllers\Admin\Web\PricingController;
use App\Http\Controllers\Admin\Web\PdfController;
use App\Http\Controllers\Site\SiteController;
use Illuminate\Support\Facades\Route;


// Route::get('/new-feature', function () {
//     return app(\App\Http\Controllers\Site\SiteController::class)->comingSoon('New Feature');
// });


// Public marketing site (Sewgo) — no auth required
Route::get('/', [SiteController::class, 'home']);
Route::get('/sitemap.xml', [SiteController::class, 'sitemap']);
Route::get('/about', [SiteController::class, 'about']);
Route::get('/services', [SiteController::class, 'services']);
Route::get('/how-jit-works', [SiteController::class, 'howJitWorks']);
Route::get('/who-we-help', [SiteController::class, 'whoWeHelp']);
Route::get('/sustainability', [SiteController::class, 'sustainability']);
Route::get('/media', [SiteController::class, 'media']);
Route::get('/awards', [SiteController::class, 'awards']);
Route::get('/contact', [SiteController::class, 'contact']);
Route::post('/contact', [SiteController::class, 'submitContact'])->middleware('throttle:5,1');
Route::get('/privacy-policy', [SiteController::class, 'privacyPolicy']);

// SEO landing pages (Phase 2)
Route::get('/on-demand-garment-manufacturing', [SiteController::class, 'onDemandManufacturing']);
Route::get('/private-label-garment-manufacturing', [SiteController::class, 'privateLabelManufacturing']);
Route::get('/custom-garment-manufacturer-india', [SiteController::class, 'customGarmentManufacturerIndia']);
Route::get('/small-batch-garment-manufacturing', [SiteController::class, 'smallBatchManufacturing']);
Route::get('/womens-garment-manufacturer', [SiteController::class, 'womensGarmentManufacturer']);
Route::get('/plus-size-garment-manufacturer', [SiteController::class, 'plusSizeGarmentManufacturer']);

// Guest - customer
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

// Guest - internal staff
Route::middleware('guest')->prefix('admin')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLogin']);
    Route::post('/login', [AdminAuthController::class, 'login']);
});

// Authenticated customer portal (AdminLTE views)
Route::middleware(['auth', 'customer.scope'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/dashboard', [DashboardController::class, 'index']);

    Route::get('/samples', [SampleWebController::class, 'index']);
    Route::get('/samples/{sample}', [SampleWebController::class, 'show']);
    Route::post('/samples/{sample}/approve', [SampleWebController::class, 'approve']);
    Route::post('/samples/{sample}/revise', [SampleWebController::class, 'requestRevision']);
    Route::post('/samples/{sample}/comment', [SampleWebController::class, 'storeComment']);
    Route::post('/samples/{sample}/size-chart/approve', [SampleWebController::class, 'approveSizeChart']);

    Route::get('/sample-requests', [SampleRequestWebController::class, 'index']);
    Route::get('/sample-requests/create', [SampleRequestWebController::class, 'create']);
    Route::post('/sample-requests', [SampleRequestWebController::class, 'store']);
    Route::get('/sample-requests/{sampleRequest}/edit', [SampleRequestWebController::class, 'edit']);
    Route::put('/sample-requests/{sampleRequest}', [SampleRequestWebController::class, 'update']);

    Route::get('/branding-assets', [BrandingAssetWebController::class, 'index']);
    Route::post('/branding-assets/request', [BrandingAssetWebController::class, 'storeRequest']);
    Route::get('/branding-assets/{brandingAsset}', [BrandingAssetWebController::class, 'show']);
    Route::post('/branding-assets/{brandingAsset}/approve', [BrandingAssetWebController::class, 'approve']);
    Route::post('/branding-assets/{brandingAsset}/revise', [BrandingAssetWebController::class, 'requestRevision']);
    Route::post('/branding-assets/{brandingAsset}/comment', [BrandingAssetWebController::class, 'storeComment']);

    Route::get('/orders', [OrderWebController::class, 'index']);

    Route::get('/shipments', [ShipmentWebController::class, 'index']);

    Route::get('/shipping-rates', [\App\Http\Controllers\Web\ShippingRateWebController::class, 'index']);
    Route::get('/shipping-rates/pdf', [\App\Http\Controllers\Web\ShippingRateWebController::class, 'pdf']);

    Route::get('/design-library', [\App\Http\Controllers\Web\DesignLibraryWebController::class, 'index']);
    Route::get('/design-library/prints', [\App\Http\Controllers\Web\DesignPrintWebController::class, 'index']);
    Route::get('/design-library/prints/{print}', [\App\Http\Controllers\Web\DesignPrintWebController::class, 'show']);
    Route::get('/design-library/fabrics', [\App\Http\Controllers\Web\DesignFabricWebController::class, 'index']);
    Route::get('/design-library/fabrics/{fabric}', [\App\Http\Controllers\Web\DesignFabricWebController::class, 'show']);
    Route::get('/design-library/selections', [\App\Http\Controllers\Web\DesignSelectionWebController::class, 'index']);
    Route::post('/design-library/selections', [\App\Http\Controllers\Web\DesignSelectionWebController::class, 'store']);
    Route::post('/design-library/selections/toggle', [\App\Http\Controllers\Web\DesignSelectionWebController::class, 'toggle']);
    Route::post('/design-library/selections/submit', [\App\Http\Controllers\Web\DesignSelectionWebController::class, 'submit']);
    Route::delete('/design-library/selections/{selection}', [\App\Http\Controllers\Web\DesignSelectionWebController::class, 'destroy']);

    Route::get('/finance', [FinanceWebController::class, 'index']);
    Route::get('/finance/statement/download', [FinanceWebController::class, 'downloadStatement']);

    Route::get('/messages', [MessageWebController::class, 'index']);
    Route::post('/messages', [MessageWebController::class, 'store']);

    Route::get('/change-password', [\App\Http\Controllers\Web\ProfileController::class, 'editPassword']);
    Route::put('/change-password', [\App\Http\Controllers\Web\ProfileController::class, 'updatePassword']);
});

// Authenticated internal admin panel — full CRUD for the IBA team
Route::middleware(['auth', 'role:admin,super_admin'])->prefix('admin')->group(function () {
    Route::post('/logout', [AdminAuthController::class, 'logout']);

    Route::get('/dashboard', [\App\Http\Controllers\Admin\Web\DashboardController::class, 'index']);

    // Full resource routes now include 'show' — every list row is clickable
    Route::resource('companies', CompanyController::class);
    Route::resource('currencies', \App\Http\Controllers\Admin\Web\CurrencyController::class)->except(['show']);
    Route::resource('samples', \App\Http\Controllers\Admin\Web\SampleController::class);
    // Orders are now sourced live from VMS (matched by SKU) — manual creation
    // disabled for now per requirement; uncomment 'create','store' to restore it.
    Route::resource('orders', \App\Http\Controllers\Admin\Web\OrderController::class)
        ->except(['create', 'store']);
    Route::resource('shipments', \App\Http\Controllers\Admin\Web\ShipmentController::class);

    // Shipping Rates: upload -> draft -> preview -> publish, with version history
    Route::prefix('shipping-rates')->group(function () {
        $rates = \App\Http\Controllers\Admin\Web\ShippingRateController::class;
        $editor = \App\Http\Controllers\Admin\Web\ShippingRateEditorController::class;
        $services = \App\Http\Controllers\Admin\Web\ShippingServiceController::class;
        $countries = \App\Http\Controllers\Admin\Web\ShippingCountryController::class;

        Route::get('/', [$rates, 'index']);
        Route::post('upload', [$rates, 'upload']);
        Route::get('sample/{layout}', [$rates, 'sample']);
        Route::post('draft/start', [$rates, 'startDraft']);
        Route::post('draft/discard', [$rates, 'discardDraft']);
        Route::post('draft/publish', [$rates, 'publish']);
        Route::get('versions/{version}/preview', [$rates, 'preview']);
        Route::get('versions/{version}/pdf', [$rates, 'pdf']);
        Route::get('versions/{version}/export', [$rates, 'export']);
        Route::post('versions/{version}/restore', [$rates, 'restore']);
        Route::post('versions/{version}/regenerate-pdf', [$rates, 'regeneratePdf']);

        Route::get('draft', [$editor, 'index']);
        Route::get('draft/countries/{country}', [$editor, 'edit']);
        Route::put('draft/countries/{country}', [$editor, 'update']);
        Route::post('draft/adjust', [$editor, 'adjust']);

        Route::get('services', [$services, 'index']);
        Route::post('services', [$services, 'store']);
        Route::put('services/{service}', [$services, 'update']);
        Route::delete('services/{service}', [$services, 'destroy']);

        Route::get('countries', [$countries, 'index']);
        Route::post('countries', [$countries, 'store']);
        Route::put('countries/{country}', [$countries, 'update']);
        Route::delete('countries/{country}', [$countries, 'destroy']);
    });

    Route::get('/design-library', [\App\Http\Controllers\Admin\Web\DesignLibraryController::class, 'index']);
    Route::prefix('design-library')->group(function () {
        // Prints (static paths first so they are not swallowed by {print})
        Route::get('prints', [\App\Http\Controllers\Admin\Web\DesignPrintController::class, 'index']);
        Route::get('prints/create', [\App\Http\Controllers\Admin\Web\DesignPrintController::class, 'create']);
        Route::post('prints', [\App\Http\Controllers\Admin\Web\DesignPrintController::class, 'store']);
        Route::post('prints/bulk', [\App\Http\Controllers\Admin\Web\DesignPrintController::class, 'bulk']);
        Route::get('prints/{print}/edit', [\App\Http\Controllers\Admin\Web\DesignPrintController::class, 'edit']);
        Route::put('prints/{print}', [\App\Http\Controllers\Admin\Web\DesignPrintController::class, 'update']);
        Route::delete('prints/{print}', [\App\Http\Controllers\Admin\Web\DesignPrintController::class, 'destroy']);
        Route::post('prints/{print}/toggle', [\App\Http\Controllers\Admin\Web\DesignPrintController::class, 'toggle']);
        Route::get('prints/{print}/original', [\App\Http\Controllers\Admin\Web\DesignPrintController::class, 'original']);

        // Fabrics
        Route::get('fabrics', [\App\Http\Controllers\Admin\Web\DesignFabricController::class, 'index']);
        Route::get('fabrics/create', [\App\Http\Controllers\Admin\Web\DesignFabricController::class, 'create']);
        Route::post('fabrics', [\App\Http\Controllers\Admin\Web\DesignFabricController::class, 'store']);
        Route::post('fabrics/bulk', [\App\Http\Controllers\Admin\Web\DesignFabricController::class, 'bulk']);
        Route::get('fabrics/{fabric}/edit', [\App\Http\Controllers\Admin\Web\DesignFabricController::class, 'edit']);
        Route::put('fabrics/{fabric}', [\App\Http\Controllers\Admin\Web\DesignFabricController::class, 'update']);
        Route::delete('fabrics/{fabric}', [\App\Http\Controllers\Admin\Web\DesignFabricController::class, 'destroy']);
        Route::post('fabrics/{fabric}/toggle', [\App\Http\Controllers\Admin\Web\DesignFabricController::class, 'toggle']);

        // Categories, bulk import, customer shortlists
        Route::get('categories', [\App\Http\Controllers\Admin\Web\DesignCategoryController::class, 'index']);
        Route::post('categories', [\App\Http\Controllers\Admin\Web\DesignCategoryController::class, 'store']);
        Route::put('categories/{category}', [\App\Http\Controllers\Admin\Web\DesignCategoryController::class, 'update']);
        Route::delete('categories/{category}', [\App\Http\Controllers\Admin\Web\DesignCategoryController::class, 'destroy']);
        Route::get('import', [\App\Http\Controllers\Admin\Web\DesignImportController::class, 'index']);
        Route::post('import', [\App\Http\Controllers\Admin\Web\DesignImportController::class, 'store']);
        Route::get('submissions', [\App\Http\Controllers\Admin\Web\DesignSubmissionController::class, 'index']);
        Route::get('submissions/{submission}', [\App\Http\Controllers\Admin\Web\DesignSubmissionController::class, 'show']);
        Route::put('submissions/{submission}', [\App\Http\Controllers\Admin\Web\DesignSubmissionController::class, 'update']);
    });
    Route::post('companies/{company}/design-library/assign', [\App\Http\Controllers\Admin\Web\DesignAssignmentController::class, 'assign']);
    Route::resource('users', \App\Http\Controllers\Admin\Web\UserController::class);

    // Quick inline rename from the sample's detail page (just the code, no other fields)
    Route::patch('/samples/{sample}/code', [\App\Http\Controllers\Admin\Web\SampleController::class, 'updateCode']);

    // Remove a single image from an already-saved sample version
    Route::delete('/samples/{sample}/versions/{version}/images/{image}', [\App\Http\Controllers\Admin\Web\SampleController::class, 'destroyVersionImage']);

    // Admin posting their own point/comment on a sample (visible to the client too)
    Route::post('/samples/{sample}/comment', [\App\Http\Controllers\Admin\Web\SampleController::class, 'storeComment']);
    Route::post('/samples/{sample}/size-chart', [\App\Http\Controllers\Admin\Web\SampleController::class, 'updateSizeChart']);
    Route::post('/samples/{sample}/size-chart/import-csv', [\App\Http\Controllers\Admin\Web\SampleController::class, 'importSizeChartCsv']);
    Route::get('/samples/{sample}/pdf', [PdfController::class, 'generate']);

    // Client-submitted new sample requests
    Route::get('/sample-requests', [\App\Http\Controllers\Admin\Web\SampleRequestController::class, 'index']);
    Route::get('/sample-requests/{sampleRequest}', [\App\Http\Controllers\Admin\Web\SampleRequestController::class, 'show']);
    Route::post('/sample-requests/{sampleRequest}/status', [\App\Http\Controllers\Admin\Web\SampleRequestController::class, 'updateStatus']);
    Route::post('/sample-requests/{sampleRequest}/convert', [\App\Http\Controllers\Admin\Web\SampleRequestController::class, 'convert']);

    Route::resource('branding-assets', \App\Http\Controllers\Admin\Web\BrandingAssetController::class);
    Route::post('/branding-assets/{brandingAsset}/comment', [\App\Http\Controllers\Admin\Web\BrandingAssetController::class, 'storeComment']);
    Route::delete('/branding-assets/{brandingAsset}/versions/{version}/images/{image}', [\App\Http\Controllers\Admin\Web\BrandingAssetController::class, 'destroyVersionImage']);

    // Client-submitted new branding asset requests
    Route::get('/branding-asset-requests', [\App\Http\Controllers\Admin\Web\BrandingAssetRequestController::class, 'index']);
    Route::get('/branding-asset-requests/{brandingAssetRequest}', [\App\Http\Controllers\Admin\Web\BrandingAssetRequestController::class, 'show']);
    Route::post('/branding-asset-requests/{brandingAssetRequest}/status', [\App\Http\Controllers\Admin\Web\BrandingAssetRequestController::class, 'updateStatus']);
    Route::post('/branding-asset-requests/{brandingAssetRequest}/convert', [\App\Http\Controllers\Admin\Web\BrandingAssetRequestController::class, 'convert']);

    // SKU generation
    Route::resource('skus', SkuController::class)->except(['show']);

    // Pricing table
    Route::resource('pricing', PricingController::class)->except(['show']);

    Route::get('/finance', [LedgerController::class, 'index']);
    Route::get('/finance/create', [LedgerController::class, 'create']);
    Route::post('/finance', [LedgerController::class, 'store']);
    Route::delete('/finance/{entry}', [LedgerController::class, 'destroy']);

    Route::get('/audit-logs', [AuditLogController::class, 'index']);

    Route::get('/change-password', [\App\Http\Controllers\Admin\Web\ProfileController::class, 'editPassword']);
    Route::put('/change-password', [\App\Http\Controllers\Admin\Web\ProfileController::class, 'updatePassword']);

    // Client <-> IBA messaging, viewed/replied to from the admin side
    Route::get('/messages', [\App\Http\Controllers\Admin\Web\MessageController::class, 'index']);
    Route::get('/messages/{company}', [\App\Http\Controllers\Admin\Web\MessageController::class, 'show']);
    Route::post('/messages/{company}', [\App\Http\Controllers\Admin\Web\MessageController::class, 'store']);

    // AJAX search backing Select2 dropdowns (companies/samples/orders) so
    // forms don't have to dump every row into the page as the tables grow.
    Route::get('/ajax/search/{type}', [\App\Http\Controllers\Admin\Web\AjaxSearchController::class, 'search']);
    Route::get('/ajax/vms-orders', [\App\Http\Controllers\Admin\Web\AjaxSearchController::class, 'vmsOrders']);
    Route::get('/ajax/vms-order-skus', [\App\Http\Controllers\Admin\Web\AjaxSearchController::class, 'vmsOrderSkus']);
});
