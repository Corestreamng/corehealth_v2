<?php

use App\Http\Controllers\Account\accountsController;
use App\Http\Controllers\Account\paymentController;
use App\Http\Controllers\Account\productAccountController;
use App\Http\Controllers\Admin\TariffManagementController;
use App\Http\Controllers\AdmissionRequestController;
use App\Http\Controllers\AuditWorkbenchController;
use App\Http\Controllers\BankController;
use App\Http\Controllers\BedController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ChecklistTemplateController;
use App\Http\Controllers\ClinicalContextController;
use App\Http\Controllers\ClinicController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\Doctor\DoctorConsultationsController;
use App\Http\Controllers\Doctor\DoctorDashboardController;
use App\Http\Controllers\EncounterController;
use App\Http\Controllers\HmoController;
use App\Http\Controllers\HmoReportsController;
use App\Http\Controllers\HmoWorkbenchController;
use App\Http\Controllers\HospitalConfigController;
use App\Http\Controllers\ImagingServiceRequestController;
use App\Http\Controllers\LabServiceRequestController;
use App\Http\Controllers\MessagesController;
use App\Http\Controllers\MiscBillController;
use App\Http\Controllers\MorgueController;
use App\Http\Controllers\MoveStockController;
use App\Http\Controllers\NursingNoteController;
use App\Http\Controllers\NursingNoteTypeController;
use App\Http\Controllers\PatientAccountController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\PatientProfileController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PriceController;
use App\Http\Controllers\ProductCategoryController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductOrServiceRequestController;
use App\Http\Controllers\ProductRequestController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\ServiceCategoryController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\ServicePriceController;
use App\Http\Controllers\SpecializationController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\StoreStockController;
use App\Http\Controllers\TariffController;
use App\Http\Controllers\TreatmentPlanController;
use App\Http\Controllers\VitalSignController;
use App\Http\Controllers\WardController;
use App\Models\Clinic;
use App\Models\Staff;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function (\Illuminate\Http\Request $request) {
    $showBrandedHomepage = (bool) (appsettings('show_branded_homepage') ?? true);

    if ($request->has('branded')) {
        $showBrandedHomepage = $request->boolean('branded');
    } elseif ($request->has('demo')) {
        $showBrandedHomepage = !$request->boolean('demo');
    }

    return view('welcome', compact('showBrandedHomepage'));
});

// Public machine-readable files (docs/developer/public-pages.md)
Route::get('/robots.txt', [\App\Http\Controllers\SeoController::class, 'robots'])->name('seo.robots');
Route::get('/sitemap.xml', [\App\Http\Controllers\SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/llms.txt', [\App\Http\Controllers\SeoController::class, 'llms'])->name('seo.llms');
Route::get('/llms-full.txt', [\App\Http\Controllers\SeoController::class, 'llmsFull'])->name('seo.llms-full');
// Public demo (non-branded installs only; 404 elsewhere). See docs/developer/demo-mode.md.
Route::post('/demo/login/{key}', [\App\Http\Controllers\DemoLoginController::class, 'login'])->middleware(['guest', 'throttle:30,1'])->where('key', '[a-z]+')->name('demo.login');
Route::get('/demo-accounts.json', [\App\Http\Controllers\DemoLoginController::class, 'accounts'])->name('demo.accounts');
Route::get('/brand/{which}', [\App\Http\Controllers\SeoController::class, 'brandImage'])->where('which', 'logo|favicon')->name('seo.brand');

//token refresh route
Route::get('/csrf-token', function () {
    return response()->json(['token' => csrf_token()]);
});

// Test route for department notifications (remove in production)
Route::get('/test-dept-notifications', function () {
    $service = app(\App\Services\DepartmentNotificationService::class);
    $results = $service->sendTestMessages();

    return response()->json([
        'message' => 'Test messages sent',
        'results' => $results,
    ]);
})->middleware('auth');

Route::group(['middleware' => ['auth']], function () {
    // Route::put('staff/updateAvatar/{id}', 'Admin\UserController@updateAvatar')->name('users.updateAvatar');

    // Shared patient search (all workbenches)
    Route::get('/patient-search', [\App\Http\Controllers\PatientSearchController::class, 'search'])->name('patient-search');

    // Messages/Chat
    Route::get('/messages', [MessagesController::class, 'index'])->name('messages');
    Route::get('/messages/create', [MessagesController::class, 'create'])->name('messages.create');

    Route::group(['middleware' => ['auth']], function () {
        Route::resource('staff', StaffController::class);
        Route::get('liststaff', [StaffController::class, 'listStaff'])->name('listStaff');
        Route::post('staff/{id}/update-status', [StaffController::class, 'updateEmploymentStatus'])->name('staff.updateStatus');

        // Locum Practitioners & Ephemeral Shift Passes (accessible via /locum and /admin/locum)
        $registerLocumRoutes = function () {
            Route::get('/', [\App\Http\Controllers\Admin\LocumManagementController::class, 'index'])->name('index');
            Route::get('/data', [\App\Http\Controllers\Admin\LocumManagementController::class, 'data'])->name('data');
            Route::post('/', [\App\Http\Controllers\Admin\LocumManagementController::class, 'store'])->name('store');
            Route::post('/{user}/issue-pass', [\App\Http\Controllers\Admin\LocumManagementController::class, 'issuePass'])->name('issue-pass');
            Route::post('/pass/{pass}/revoke', [\App\Http\Controllers\Admin\LocumManagementController::class, 'revokePass'])->name('revoke-pass');
            Route::post('/pass/{pass}/extend', [\App\Http\Controllers\Admin\LocumManagementController::class, 'extendPass'])->name('extend-pass');
            Route::get('/pass/{pass}/print', [\App\Http\Controllers\Admin\LocumManagementController::class, 'printPass'])->name('print-pass');
            Route::get('/pass/{pass}/details', [\App\Http\Controllers\Admin\LocumManagementController::class, 'passDetails'])->name('pass-details');
        };

        Route::prefix('locum')->name('locum.')->group($registerLocumRoutes);
        Route::prefix('admin/locum')->name('admin.locum.')->group($registerLocumRoutes);
    });

    Route::group(['middleware' => ['auth']], function () {
        // Creating and Listing Roles
        Route::get('listRoles', [RoleController::class, 'listRoles'])->name('listRoles');
        Route::resource('roles', RoleController::class);
    });

    Route::resource('specializations', SpecializationController::class);
    Route::resource('clinics', ClinicController::class);
    Route::resource('departments', DepartmentController::class);
    Route::get('departments-list', [DepartmentController::class, 'getAll'])->name('departments.list');

    Route::group(['middleware' => ['auth']], function () {
        // Creating and Listing Permissions
        Route::get('listPermissions', [PermissionController::class, 'listPermissions'])->name('listPermissions');
        Route::resource('permissions', PermissionController::class);
    });

    // Hospital Configuration
    Route::group(['middleware' => ['auth', 'role:SUPERADMIN|ADMIN']], function () {
        Route::get('hospital-config', [HospitalConfigController::class, 'index'])->name('hospital-config.index');
        Route::put('hospital-config', [HospitalConfigController::class, 'update'])->name('hospital-config.update');
        Route::put('hospital-config/category/{category}', [HospitalConfigController::class, 'updateCategory'])->name('hospital-config.update-category');
        Route::post('hospital-config/test-wecare', [HospitalConfigController::class, 'testWeCare'])->name('hospital-config.test-wecare');

        // SDK & Interoperability Client Management
        Route::post('hospital-config/sdk-clients', [HospitalConfigController::class, 'storeSdkClient'])->name('hospital-config.sdk-clients.store');
        Route::post('hospital-config/sdk-clients/{id}/toggle', [HospitalConfigController::class, 'toggleSdkClient'])->name('hospital-config.sdk-clients.toggle');
        Route::post('hospital-config/sdk-clients/{id}/rotate', [HospitalConfigController::class, 'rotateSdkClientSecret'])->name('hospital-config.sdk-clients.rotate');
        Route::delete('hospital-config/sdk-clients/{id}', [HospitalConfigController::class, 'deleteSdkClient'])->name('hospital-config.sdk-clients.destroy');
        Route::post('hospital-config/sdk-tokens/{jti}/revoke', [HospitalConfigController::class, 'revokeSdkToken'])->name('hospital-config.sdk-tokens.revoke');
    });

    // Vaccine Schedule Configuration
    Route::group(['prefix' => 'admin', 'middleware' => ['auth', 'role:SUPERADMIN|ADMIN']], function () {
        Route::get('vaccine-schedule', [\App\Http\Controllers\VaccineScheduleController::class, 'index'])->name('vaccine-schedule.index');

        // Templates
        Route::get('vaccine-schedule/templates', [\App\Http\Controllers\VaccineScheduleController::class, 'getTemplates'])->name('vaccine-schedule.templates.list');
        Route::post('vaccine-schedule/templates', [\App\Http\Controllers\VaccineScheduleController::class, 'storeTemplate'])->name('vaccine-schedule.templates.store');
        Route::get('vaccine-schedule/templates/{id}', [\App\Http\Controllers\VaccineScheduleController::class, 'getTemplate'])->name('vaccine-schedule.templates.show');
        Route::put('vaccine-schedule/templates/{id}', [\App\Http\Controllers\VaccineScheduleController::class, 'updateTemplate'])->name('vaccine-schedule.templates.update');
        Route::delete('vaccine-schedule/templates/{id}', [\App\Http\Controllers\VaccineScheduleController::class, 'deleteTemplate'])->name('vaccine-schedule.templates.destroy');
        Route::post('vaccine-schedule/templates/{id}/set-default', [\App\Http\Controllers\VaccineScheduleController::class, 'setDefaultTemplate'])->name('vaccine-schedule.templates.set-default');
        Route::post('vaccine-schedule/templates/{id}/duplicate', [\App\Http\Controllers\VaccineScheduleController::class, 'duplicateTemplate'])->name('vaccine-schedule.templates.duplicate');
        Route::get('vaccine-schedule/templates/{id}/export', [\App\Http\Controllers\VaccineScheduleController::class, 'exportTemplate'])->name('vaccine-schedule.templates.export');
        Route::post('vaccine-schedule/templates/import', [\App\Http\Controllers\VaccineScheduleController::class, 'importTemplate'])->name('vaccine-schedule.templates.import');

        // Schedule Items
        Route::post('vaccine-schedule/items', [\App\Http\Controllers\VaccineScheduleController::class, 'storeScheduleItem'])->name('vaccine-schedule.items.store');
        Route::put('vaccine-schedule/items/{id}', [\App\Http\Controllers\VaccineScheduleController::class, 'updateScheduleItem'])->name('vaccine-schedule.items.update');
        Route::delete('vaccine-schedule/items/{id}', [\App\Http\Controllers\VaccineScheduleController::class, 'deleteScheduleItem'])->name('vaccine-schedule.items.destroy');

        // Product Mappings
        Route::get('vaccine-schedule/mappings', [\App\Http\Controllers\VaccineScheduleController::class, 'getProductMappings'])->name('vaccine-schedule.mappings.list');
        Route::post('vaccine-schedule/mappings', [\App\Http\Controllers\VaccineScheduleController::class, 'storeProductMapping'])->name('vaccine-schedule.mappings.store');
        Route::put('vaccine-schedule/mappings/{id}', [\App\Http\Controllers\VaccineScheduleController::class, 'updateProductMapping'])->name('vaccine-schedule.mappings.update');
        Route::delete('vaccine-schedule/mappings/{id}', [\App\Http\Controllers\VaccineScheduleController::class, 'deleteProductMapping'])->name('vaccine-schedule.mappings.destroy');
        Route::post('vaccine-schedule/mappings/{id}/set-primary', [\App\Http\Controllers\VaccineScheduleController::class, 'setPrimaryMapping'])->name('vaccine-schedule.mappings.set-primary');

        // Helpers
        Route::get('vaccine-schedule/vaccines', [\App\Http\Controllers\VaccineScheduleController::class, 'getVaccineNames'])->name('vaccine-schedule.vaccines.list');
        Route::get('vaccine-schedule/products/search', [\App\Http\Controllers\VaccineScheduleController::class, 'searchProducts'])->name('vaccine-schedule.products.search');
    });

    // Bank Configuration
    Route::group(['middleware' => ['auth']], function () {
        Route::get('banks/active', [BankController::class, 'getActiveBanks'])->name('banks.active');
    });

    Route::group(['middleware' => ['auth', 'role:SUPERADMIN|ADMIN|ACCOUNTS']], function () {
        Route::get('banks', [BankController::class, 'index'])->name('banks.index');
        Route::get('banks/list', [BankController::class, 'list'])->name('banks.list');
        Route::post('banks', [BankController::class, 'store'])->name('banks.store');
        Route::put('banks/{bank}', [BankController::class, 'update'])->name('banks.update');
        Route::delete('banks/{bank}', [BankController::class, 'destroy'])->name('banks.destroy');
    });

    // Audit Logs
    Route::group(['middleware' => ['auth']], function () {
        Route::get('audit-logs', [\App\Http\Controllers\AuditLogController::class, 'index'])->name('audit-logs.index');
        Route::get('audit-logs/data', [\App\Http\Controllers\AuditLogController::class, 'getData'])->name('audit-logs.data');
        Route::get('audit-logs/stats', [\App\Http\Controllers\AuditLogController::class, 'stats'])->name('audit-logs.stats');
        Route::get('audit-logs/export', [\App\Http\Controllers\AuditLogController::class, 'export'])->name('audit-logs.export');
        Route::get('audit-logs/{id}', [\App\Http\Controllers\AuditLogController::class, 'show'])->name('audit-logs.show');
    });

    // Import/Export Module
    Route::group(['middleware' => ['auth'], 'prefix' => 'import-export'], function () {
        Route::get('/', [\App\Http\Controllers\ImportExportController::class, 'index'])->name('import-export.index');

        // Template Downloads
        Route::get('/template/products', [\App\Http\Controllers\ImportExportController::class, 'downloadProductTemplate'])->name('import-export.template.products');
        Route::get('/template/products-stock/{store}', [\App\Http\Controllers\ImportExportController::class, 'downloadProductStockTemplate'])->name('import-export.template.products-stock');
        Route::get('/template/services', [\App\Http\Controllers\ImportExportController::class, 'downloadServiceTemplate'])->name('import-export.template.services');
        Route::get('/template/staff', [\App\Http\Controllers\ImportExportController::class, 'downloadStaffTemplate'])->name('import-export.template.staff');
        Route::get('/template/patients', [\App\Http\Controllers\ImportExportController::class, 'downloadPatientTemplate'])->name('import-export.template.patients');

        // Synchronous Imports (legacy)
        Route::post('/import/products', [\App\Http\Controllers\ImportExportController::class, 'importProducts'])->name('import-export.import.products');
        Route::post('/import/services', [\App\Http\Controllers\ImportExportController::class, 'importServices'])->name('import-export.import.services');
        Route::post('/import/staff', [\App\Http\Controllers\ImportExportController::class, 'importStaff'])->name('import-export.import.staff');
        Route::post('/import/patients', [\App\Http\Controllers\ImportExportController::class, 'importPatients'])->name('import-export.import.patients');

        // Async Imports (AJAX + Queue)
        Route::post('/async-import/{type}', [\App\Http\Controllers\ImportExportController::class, 'uploadAndQueueImport'])->name('import-export.async.upload');
        Route::get('/import-status/{importId}', [\App\Http\Controllers\ImportExportController::class, 'getImportStatus'])->name('import-export.async.status');
        Route::post('/cancel-import/{importId}', [\App\Http\Controllers\ImportExportController::class, 'cancelImport'])->name('import-export.async.cancel');

        // Exports
        Route::get('/export/products', [\App\Http\Controllers\ImportExportController::class, 'exportProducts'])->name('import-export.export.products');
        Route::get('/export/services', [\App\Http\Controllers\ImportExportController::class, 'exportServices'])->name('import-export.export.services');
        Route::get('/export/staff', [\App\Http\Controllers\ImportExportController::class, 'exportStaff'])->name('import-export.export.staff');
        Route::get('/export/patients', [\App\Http\Controllers\ImportExportController::class, 'exportPatients'])->name('import-export.export.patients');
    });

    Route::group(['middleware' => ['auth']], function () {
        // Patient Management (patient.create route deprecated; creation occurs via reception workbench modal)
        Route::get('patient/create', [PatientController::class, 'create']);
        Route::resource('patient', PatientController::class)->except(['create']);
        Route::put('patient/{patient}/update-allergies', [PatientController::class, 'updateAllergies'])->name('patient.update-allergies');
        Route::get('patientsList', [PatientController::class, 'patientsList'])->name('patientsList');
        Route::get('patient-services-rendered/{patient_id}', [PatientController::class, 'PatientServicesRendered'])->name('patient-services-rendered');
        Route::get('add-to-queue', [PatientController::class, 'addToQueue'])->name('add-to-queue');
        Route::get('listReturningPatients', [PatientController::class, 'listReturningPatients'])->name('listReturningPatients');
        Route::get('getMyDependants/{id}', [PatientController::class, 'getMyDependants'])->name('getMyDependants');
        Route::get('get-doctors/{id}', [ClinicController::class, 'getDoctors'])->name('get-doctors');
    });

    Route::group(['middleware' => ['auth']], function () {
        // Creating and Listing Permissions (register `create` before `{product}` show route)
        Route::resource('products', ProductController::class)->only(['create', 'store', 'update', 'destroy'])->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|PHARMACIST');
        Route::resource('products', ProductController::class)->only(['index', 'show', 'edit']);
        Route::post('products/{id}/toggle-status', [ProductController::class, 'toggleStatus'])->name('products.toggle-status')->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|PHARMACIST');
        Route::get('product-list', [ProductController::class, 'listProducts'])->name('product-list');
        Route::get('products/{product}/packagings', [ProductController::class, 'getPackagings'])->name('products.packagings');
    });

    Route::group(['middleware' => ['auth']], function () {
        // Creating and Listing Permissions (register `create` before `{product_category}` show route)
        Route::resource('product-category', ProductCategoryController::class)->only(['create', 'store', 'update', 'destroy'])->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|PHARMACIST');
        Route::resource('product-category', ProductCategoryController::class)->only(['index', 'show', 'edit']);
        Route::get('product-category-list', [ProductCategoryController::class, 'listProductCategories'])->name('product-category-list');
        Route::get('listSalesProduct/{id}', [ProductController::class, 'listSalesProduct'])->name('listSalesProduct');
        Route::get('live-search-products', [ProductController::class, 'liveSearchProducts'])->name('live-search-products');
        Route::get('live-search-reasons', [EncounterController::class, 'liveSearchReasons'])->name('live-search-reasons');
    });

    Route::group(['middleware' => ['auth']], function () {
        // Creating and Listing Permissions
        Route::resource('product-requests', ProductRequestController::class);
        Route::post('product-bill-patient', [ProductRequestController::class, 'bill'])->name('product-bill-patient');
        Route::post('product-dispense-patient', [ProductRequestController::class, 'dispense'])->name('product-dispense-patient');
        // AJAX versions for unified prescription component
        Route::post('product-bill-patient-ajax', [ProductRequestController::class, 'billAjax'])->name('product-bill-patient-ajax');
        Route::post('product-dispense-patient-ajax', [ProductRequestController::class, 'dispenseAjax'])->name('product-dispense-patient-ajax');
        Route::post('product-dismiss-patient-ajax', [ProductRequestController::class, 'dismissAjax'])->name('product-dismiss-patient-ajax');
        Route::get('prescQueueList', [ProductRequestController::class, 'prescQueueList'])->name('prescQueueList');
        Route::get('prescQueueHistoryList', [ProductRequestController::class, 'prescQueueHistoryList'])->name('prescQueueHistoryList');
        // Prescription history DataTable endpoint
        Route::get('prescHistoryList/{patient_id}', [EncounterController::class, 'prescHistoryList'])->name('prescHistoryList');
        Route::post('service-bill-patient', [LabServiceRequestController::class, 'bill'])->name('service-bill-patient');
        Route::post('service-sample-patient', [LabServiceRequestController::class, 'takeSample'])->name('service-sample-patient');
        Route::post('service-save-result', [LabServiceRequestController::class, 'saveResult'])->name('service-save-result');
        Route::post('account-make-deposit', [PatientAccountController::class, 'makeDeposit'])->name('account-make-deposit');
        Route::post('add-misc-bill', [PatientAccountController::class, 'addMsicBill'])->name('add-misc-bill');
        Route::resource('patient-account', PatientAccountController::class);
        Route::get('patientPaymentHistoryList/{patient_id}', [PatientAccountController::class, 'patientPaymentHistoryList'])->name('patientPaymentHistoryList');
    });

    Route::group(['middleware' => ['auth']], function () {
        // Service Combo routes (defined BEFORE resource to prevent 405 Method Not Allowed)
        Route::post('encounters/apply-combo', [EncounterController::class, 'applyCombo'])->name('encounters.applyCombo.direct');
        Route::post('encounters/applyCombo', [EncounterController::class, 'applyCombo']);
        Route::post('encounters/{encounter}/apply-combo', [EncounterController::class, 'applyCombo'])->name('encounters.applyCombo');
        Route::post('encounters/{encounter}/applyCombo', [EncounterController::class, 'applyCombo.alias']);
        Route::post('encounters/remove-bundle', [EncounterController::class, 'removeBundleGeneric'])->name('encounters.removeBundle.direct');
        Route::post('encounters/{encounter}/remove-bundle', [EncounterController::class, 'removeBundle'])->name('encounters.removeBundle');
        Route::post('encounters/remove-bundle-item', [EncounterController::class, 'removeBundleItemGeneric'])->name('encounters.removeBundleItem.direct');
        Route::post('encounters/{encounter}/remove-bundle-item', [EncounterController::class, 'removeBundleItem'])->name('encounters.removeBundleItem');
        Route::post('service-combo/remove-bundle', [EncounterController::class, 'removeBundleGeneric'])->name('serviceCombo.removeBundle');
        Route::post('service-combo/remove-item', [EncounterController::class, 'removeBundleItemGeneric'])->name('serviceCombo.removeItem');

        // Creating and Listing Permissions
        Route::resource('encounters', EncounterController::class);
        // ── Encounter Intelligence Workbench ──────────────────────────────
        // Old URL kept as alias so all existing sidebar links continue to work
        Route::get('allPrevEncounters', [\App\Http\Controllers\EncounterWorkbench\EncounterWorkbenchController::class, 'index'])->name('allPrevEncounters');

        // New named route (canonical)
        Route::get('encounter-workbench', [\App\Http\Controllers\EncounterWorkbench\EncounterWorkbenchController::class, 'index'])->name('encounter.workbench');

        // AJAX tab endpoints
        Route::prefix('encounter-workbench')->name('encounter.workbench.')->group(function () {
            Route::get('logbook', [\App\Http\Controllers\EncounterWorkbench\EncounterWorkbenchController::class, 'logbookData'])->name('logbook');
            Route::get('logbook-drilldown', [\App\Http\Controllers\EncounterWorkbench\EncounterWorkbenchController::class, 'logbookDrilldown'])->name('logbook-drilldown');
            Route::get('list', [\App\Http\Controllers\EncounterWorkbench\EncounterWorkbenchController::class, 'listData'])->name('list');
            Route::get('kpi', [\App\Http\Controllers\EncounterWorkbench\EncounterWorkbenchController::class, 'kpiData'])->name('kpi');
            Route::get('kpi-strip', [\App\Http\Controllers\EncounterWorkbench\EncounterWorkbenchController::class, 'kpiStrip'])->name('kpi-strip');
            Route::get('clinic', [\App\Http\Controllers\EncounterWorkbench\EncounterWorkbenchController::class, 'clinicAnalytics'])->name('clinic');
            Route::get('doctor', [\App\Http\Controllers\EncounterWorkbench\EncounterWorkbenchController::class, 'doctorProductivity'])->name('doctor');
            Route::get('revenue', [\App\Http\Controllers\EncounterWorkbench\EncounterWorkbenchController::class, 'revenue'])->name('revenue');
            Route::get('patients', [\App\Http\Controllers\EncounterWorkbench\EncounterWorkbenchController::class, 'patientInsights'])->name('patients');
            Route::get('details/{id}', [\App\Http\Controllers\EncounterWorkbench\EncounterWorkbenchController::class, 'details'])->name('details');
            Route::get('export', [\App\Http\Controllers\EncounterWorkbench\EncounterWorkbenchController::class, 'export'])->name('export');
        });

        // Legacy list endpoint (kept for backward-compat — now served by workbench)
        Route::get('AllprevEncounterList', [EncounterController::class, 'AllprevEncounterList'])->name('AllprevEncounterList');
        Route::get('NewEncounterList', [EncounterController::class, 'NewEncounterList'])->name('NewEncounterList');
        Route::get('ContEncounterList', [EncounterController::class, 'ContEncounterList'])->name('ContEncounterList');
        Route::get('PrevEncounterList', [EncounterController::class, 'PrevEncounterList'])->name('PrevEncounterList');

        // AJAX endpoints for incremental encounter saving
        Route::post('encounters/{encounter}/save-diagnosis', [EncounterController::class, 'saveDiagnosis'])->name('encounters.saveDiagnosis');
        Route::post('encounters/{encounter}/save-labs', [EncounterController::class, 'saveLabs'])->name('encounters.saveLabs');
        Route::post('encounters/{encounter}/save-imaging', [EncounterController::class, 'saveImaging'])->name('encounters.saveImaging');
        Route::post('encounters/{encounter}/save-prescriptions', [EncounterController::class, 'savePrescriptions'])->name('encounters.savePrescriptions');
        Route::post('encounters/{encounter}/finalize', [EncounterController::class, 'finalizeEncounter'])->name('encounters.finalize');
        Route::get('encounters/{encounter}/summary', [EncounterController::class, 'getEncounterSummary'])->name('encounters.summary');

        // Diagnosis Favorites
        Route::get('diagnosis-favorites', [\App\Http\Controllers\DiagnosisFavoriteController::class, 'index'])->name('diagnosis-favorites.index');
        Route::post('diagnosis-favorites', [\App\Http\Controllers\DiagnosisFavoriteController::class, 'store'])->name('diagnosis-favorites.store');
        Route::delete('diagnosis-favorites/{id}', [\App\Http\Controllers\DiagnosisFavoriteController::class, 'destroy'])->name('diagnosis-favorites.destroy');

        // Clinic Note Templates
        Route::get('clinic-note-templates', [\App\Http\Controllers\ClinicNoteTemplateController::class, 'index'])->name('clinic-note-templates.index');
        Route::get('clinic-note-templates/data', [\App\Http\Controllers\ClinicNoteTemplateController::class, 'data'])->name('clinic-note-templates.data');
        Route::post('clinic-note-templates', [\App\Http\Controllers\ClinicNoteTemplateController::class, 'store'])->name('clinic-note-templates.store');
        Route::get('clinic-note-templates/by-clinic', [\App\Http\Controllers\ClinicNoteTemplateController::class, 'getByClinic'])->name('clinic-note-templates.by-clinic');
        Route::get('clinic-note-templates/{clinic_note_template}', [\App\Http\Controllers\ClinicNoteTemplateController::class, 'show'])->name('clinic-note-templates.show');
        Route::put('clinic-note-templates/{clinic_note_template}', [\App\Http\Controllers\ClinicNoteTemplateController::class, 'update'])->name('clinic-note-templates.update');
        Route::post('clinic-note-templates/{clinic_note_template}/toggle', [\App\Http\Controllers\ClinicNoteTemplateController::class, 'toggle'])->name('clinic-note-templates.toggle');
        Route::delete('clinic-note-templates/{clinic_note_template}', [\App\Http\Controllers\ClinicNoteTemplateController::class, 'destroy'])->name('clinic-note-templates.destroy');

        // V1 Result Templates (for lab/imaging WYSIWYG result entry)
        Route::get('v1-result-templates', [\App\Http\Controllers\V1ResultTemplateController::class, 'getTemplates'])->name('v1-result-templates.list');

        // V1 Result Templates — Admin CRUD (must be before parameterised routes)
        Route::get('v1-result-templates/manage', [\App\Http\Controllers\V1ResultTemplateController::class, 'index'])->name('v1-result-templates.index');
        Route::get('v1-result-templates/dt-data', [\App\Http\Controllers\V1ResultTemplateController::class, 'dtData'])->name('v1-result-templates.data');
        Route::post('v1-result-templates', [\App\Http\Controllers\V1ResultTemplateController::class, 'store'])->name('v1-result-templates.store');
        Route::get('v1-result-templates/{v1_result_template}', [\App\Http\Controllers\V1ResultTemplateController::class, 'show'])->name('v1-result-templates.show');
        Route::put('v1-result-templates/{v1_result_template}', [\App\Http\Controllers\V1ResultTemplateController::class, 'update'])->name('v1-result-templates.update');
        Route::post('v1-result-templates/{v1_result_template}/toggle', [\App\Http\Controllers\V1ResultTemplateController::class, 'toggle'])->name('v1-result-templates.toggle');
        Route::delete('v1-result-templates/{v1_result_template}', [\App\Http\Controllers\V1ResultTemplateController::class, 'destroy'])->name('v1-result-templates.destroy');

        // Clinic Schedules & Doctor Availability Management
        Route::get('clinic-schedules', [\App\Http\Controllers\ClinicScheduleController::class, 'index'])->name('clinic-schedules.index');

        // Clinic weekly schedule CRUD
        Route::get('clinic-schedules/data', [\App\Http\Controllers\ClinicScheduleController::class, 'clinicScheduleData'])->name('clinic-schedules.data');
        Route::post('clinic-schedules', [\App\Http\Controllers\ClinicScheduleController::class, 'storeClinicSchedule'])->name('clinic-schedules.store');
        Route::get('clinic-schedules/{schedule}', [\App\Http\Controllers\ClinicScheduleController::class, 'showClinicSchedule'])->name('clinic-schedules.show');
        Route::put('clinic-schedules/{schedule}', [\App\Http\Controllers\ClinicScheduleController::class, 'updateClinicSchedule'])->name('clinic-schedules.update');
        Route::post('clinic-schedules/{schedule}/toggle', [\App\Http\Controllers\ClinicScheduleController::class, 'toggleClinicSchedule'])->name('clinic-schedules.toggle');
        Route::delete('clinic-schedules/{schedule}', [\App\Http\Controllers\ClinicScheduleController::class, 'destroyClinicSchedule'])->name('clinic-schedules.destroy');

        // Doctor availability CRUD
        Route::get('doctor-availability/data', [\App\Http\Controllers\ClinicScheduleController::class, 'doctorAvailabilityData'])->name('doctor-availability.data');
        Route::post('doctor-availability', [\App\Http\Controllers\ClinicScheduleController::class, 'storeDoctorAvailability'])->name('doctor-availability.store');
        Route::get('doctor-availability/{availability}', [\App\Http\Controllers\ClinicScheduleController::class, 'showDoctorAvailability'])->name('doctor-availability.show');
        Route::put('doctor-availability/{availability}', [\App\Http\Controllers\ClinicScheduleController::class, 'updateDoctorAvailability'])->name('doctor-availability.update');
        Route::post('doctor-availability/{availability}/toggle', [\App\Http\Controllers\ClinicScheduleController::class, 'toggleDoctorAvailability'])->name('doctor-availability.toggle');
        Route::delete('doctor-availability/{availability}', [\App\Http\Controllers\ClinicScheduleController::class, 'destroyDoctorAvailability'])->name('doctor-availability.destroy');

        // Doctor availability overrides CRUD
        Route::get('doctor-availability-overrides/data', [\App\Http\Controllers\ClinicScheduleController::class, 'overrideData'])->name('doctor-availability-overrides.data');
        Route::post('doctor-availability-overrides', [\App\Http\Controllers\ClinicScheduleController::class, 'storeOverride'])->name('doctor-availability-overrides.store');
        Route::get('doctor-availability-overrides/{override}', [\App\Http\Controllers\ClinicScheduleController::class, 'showOverride'])->name('doctor-availability-overrides.show');
        Route::put('doctor-availability-overrides/{override}', [\App\Http\Controllers\ClinicScheduleController::class, 'updateOverride'])->name('doctor-availability-overrides.update');
        Route::delete('doctor-availability-overrides/{override}', [\App\Http\Controllers\ClinicScheduleController::class, 'destroyOverride'])->name('doctor-availability-overrides.destroy');

        // Medical Reports
        Route::post('medical-reports', [\App\Http\Controllers\MedicalReportController::class, 'store'])->name('medical-reports.store');
        Route::get('medical-reports/{medical_report}', [\App\Http\Controllers\MedicalReportController::class, 'show'])->name('medical-reports.show');
        Route::put('medical-reports/{medical_report}', [\App\Http\Controllers\MedicalReportController::class, 'update'])->name('medical-reports.update');
        Route::post('medical-reports/{medical_report}/finalize', [\App\Http\Controllers\MedicalReportController::class, 'finalize'])->name('medical-reports.finalize');
        Route::delete('medical-reports/{medical_report}', [\App\Http\Controllers\MedicalReportController::class, 'destroy'])->name('medical-reports.destroy');
        Route::get('medical-reports/{medical_report}/print', [\App\Http\Controllers\MedicalReportController::class, 'print'])->name('medical-reports.print');
        Route::get('patient/{patient_id}/medical-reports', [\App\Http\Controllers\MedicalReportController::class, 'listByPatient'])->name('medical-reports.by-patient');
        Route::get('patient/{patient_id}/report-data', [\App\Http\Controllers\MedicalReportController::class, 'getPatientData'])->name('medical-reports.patient-data');

        // Single-item add endpoints (auto-save — Plan §3.2)
        Route::post('encounters/{encounter}/add-lab', [EncounterController::class, 'addSingleLabRequest'])->name('encounters.addLab');
        Route::post('encounters/{encounter}/add-imaging', [EncounterController::class, 'addSingleImagingRequest'])->name('encounters.addImaging');
        Route::post('encounters/{encounter}/add-prescription', [EncounterController::class, 'addSinglePrescriptionRequest'])->name('encounters.addPrescription');
        Route::put('encounters/{encounter}/prescriptions/{prescription}/dose', [EncounterController::class, 'updatePrescriptionDoseRequest'])->name('encounters.updatePrescriptionDose');
        Route::put('encounters/{encounter}/labs/{lab}/note', [EncounterController::class, 'updateLabNoteRequest'])->name('encounters.updateLabNote');
        Route::put('encounters/{encounter}/imaging/{imaging}/note', [EncounterController::class, 'updateImagingNoteRequest'])->name('encounters.updateImagingNote');
        Route::post('encounters/{encounter}/add-procedure', [EncounterController::class, 'addSingleProcedureRequest'])->name('encounters.addProcedure');

        // Re-prescribe from history (Plan §5.1)
        Route::post('encounters/{encounter}/re-prescribe', [EncounterController::class, 'rePrescribe'])->name('encounters.rePrescribe');

        // Recent encounters + items for re-prescribe dropdown (Plan §5.3)
        Route::get('encounters/{encounter}/recent-encounters', [EncounterController::class, 'recentEncounters'])->name('encounters.recentEncounters');
        Route::get('encounters/{encounter}/encounter-items/{sourceEncounter}', [EncounterController::class, 'encounterItems'])->name('encounters.encounterItems');
        Route::get('encounters/{encounter}/clinical-story/timeline', [EncounterController::class, 'getClinicalStoryTimeline'])->name('encounters.clinicalStoryTimeline');
        Route::get('encounters/{encounter}/clinical-story', [EncounterController::class, 'getPatientClinicalStory'])->name('encounters.clinicalStory');
        Route::get('patients/{patient}/clinical-story/timeline', [EncounterController::class, 'getPatientClinicalStoryTimeline'])->name('patients.clinicalStoryTimeline');
        Route::get('patients/{patient}/clinical-story', [EncounterController::class, 'getPatientClinicalStoryFallback'])->name('patients.clinicalStory');

        // Apply treatment plan to encounter (Plan §6.3)
        Route::post('encounters/{encounter}/apply-treatment-plan', [TreatmentPlanController::class, 'applyToEncounter'])->name('encounters.applyTreatmentPlan');

        // Treatment plans CRUD (Plan §6.3)
        Route::get('treatment-plans', [TreatmentPlanController::class, 'index'])->name('treatmentPlans.index');
        Route::post('treatment-plans', [TreatmentPlanController::class, 'store'])->name('treatmentPlans.store');
        Route::post('treatment-plans/from-current', [TreatmentPlanController::class, 'fromCurrent'])->name('treatmentPlans.fromCurrent');
        Route::get('treatment-plans/{treatmentPlan}', [TreatmentPlanController::class, 'show'])->name('treatmentPlans.show');
        Route::put('treatment-plans/{treatmentPlan}', [TreatmentPlanController::class, 'update'])->name('treatmentPlans.update');
        Route::delete('treatment-plans/{treatmentPlan}', [TreatmentPlanController::class, 'destroy'])->name('treatmentPlans.destroy');

        // Treatment Plans v2 — Patient-scoped + progress + linked items
        Route::get('patients/{patient}/treatment-plans', [TreatmentPlanController::class, 'forPatient'])->name('patients.treatmentPlans');
        Route::post('patients/{patient}/treatment-plans', [TreatmentPlanController::class, 'storeForPatient'])->name('patients.treatmentPlans.store');
        Route::put('treatment-plans/{treatmentPlan}/progress', [TreatmentPlanController::class, 'updateProgress'])->name('treatmentPlans.updateProgress');
        Route::get('treatment-plans/{treatmentPlan}/linked-items', [TreatmentPlanController::class, 'linkedItems'])->name('treatmentPlans.linkedItems');
        Route::post('treatment-plans/{treatmentPlan}/attach-note', [TreatmentPlanController::class, 'attachNote'])->name('treatmentPlans.attachNote');
        Route::post('treatment-plans/{treatmentPlan}/delink-item', [TreatmentPlanController::class, 'delinkItem'])->name('treatmentPlans.delinkItem');
        Route::put('treatment-plans/{treatmentPlan}/retire', [TreatmentPlanController::class, 'retire'])->name('treatmentPlans.retire');

        // Delete endpoints for service requests
        Route::delete('encounters/{encounter}/labs/{lab}', [EncounterController::class, 'deleteLab'])->name('encounters.deleteLab');
        Route::delete('encounters/{encounter}/imaging/{imaging}', [EncounterController::class, 'deleteImaging'])->name('encounters.deleteImaging');
        Route::delete('encounters/{encounter}/prescriptions/{prescription}', [EncounterController::class, 'deletePrescription'])->name('encounters.deletePrescription');
        Route::delete('encounters/{encounter}', [EncounterController::class, 'deleteEncounter'])->name('encounters.delete');
        Route::put('encounters/{encounter}/notes', [EncounterController::class, 'updateEncounterNotes'])->name('encounters.updateNotes');

        // Procedure endpoints
        Route::post('encounters/{encounter}/save-procedures', [EncounterController::class, 'saveProcedures'])->name('encounters.saveProcedures');
        Route::get('procedureHistoryList/{patient_id}', [EncounterController::class, 'procedureHistoryList'])->name('procedureHistoryList');
        Route::delete('encounters/{encounter}/procedures/{procedure}', [EncounterController::class, 'deleteProcedure'])->name('encounters.deleteProcedure');
        Route::get('procedures/{procedure}', [EncounterController::class, 'getProcedureDetails'])->name('procedures.show');
        Route::put('procedures/{procedure}', [EncounterController::class, 'updateProcedure'])->name('procedures.update');
        Route::post('procedures/{procedure}/cancel', [EncounterController::class, 'cancelProcedure'])->name('procedures.cancel');
        Route::get('procedures/{procedure}/print', [EncounterController::class, 'printProcedure'])->name('procedures.print');

        // Procedure Team Members
        Route::get('procedures/{procedure}/team', [EncounterController::class, 'getProcedureTeam'])->name('procedures.team.index');
        Route::post('procedures/{procedure}/team', [EncounterController::class, 'addProcedureTeamMember'])->name('procedures.team.store');
        Route::put('procedures/{procedure}/team/{member}', [EncounterController::class, 'updateProcedureTeamMember'])->name('procedures.team.update');
        Route::delete('procedures/{procedure}/team/{member}', [EncounterController::class, 'deleteProcedureTeamMember'])->name('procedures.team.destroy');

        // Procedure Notes
        Route::get('procedures/{procedure}/notes', [EncounterController::class, 'getProcedureNotes'])->name('procedures.notes.index');
        Route::post('procedures/{procedure}/notes', [EncounterController::class, 'addProcedureNote'])->name('procedures.notes.store');
        Route::put('procedures/{procedure}/notes/{note}', [EncounterController::class, 'updateProcedureNote'])->name('procedures.notes.update');
        Route::delete('procedures/{procedure}/notes/{note}', [EncounterController::class, 'deleteProcedureNote'])->name('procedures.notes.destroy');

        // Patient Procedure Detail Page & Items Management (PatientProcedureController)
        // Spec Reference: Part 3.4, 3.5.2, 3.6
        // Staff Search API for dropdowns
        Route::get("api/staff-search", function (Illuminate\Http\Request $request) {
            $query = \App\Models\User::whereHas("staff_profile")
                ->where("status", ">", 0);

            if ($request->has("search")) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where("firstname", "LIKE", "%{$search}%")
                        ->orWhere("surname", "LIKE", "%{$search}%")
                        ->orWhere("othername", "LIKE", "%{$search}%");
                });
            }

            $staff = $query->orderBy("surname")
                ->orderBy("firstname")
                ->limit(200)
                ->get()
                ->map(function ($u) {
                    return [
                        "id" => $u->id,
                        "name" => $u->surname . " " . $u->firstname . ($u->othername ? " " . $u->othername : ""),
                    ];
                });

            return response()->json(["data" => $staff]);
        });
        Route::prefix('patient-procedures')->name('patient-procedures.')->group(function () {
            Route::get('{procedure}', [\App\Http\Controllers\PatientProcedureController::class, 'show'])->name('show');
            Route::put('{procedure}', [\App\Http\Controllers\PatientProcedureController::class, 'update'])->name('update');
            Route::put('{procedure}/outcome', [\App\Http\Controllers\PatientProcedureController::class, 'updateOutcome'])->name('outcome');
            Route::post('{procedure}/complete', [\App\Http\Controllers\PatientProcedureController::class, 'complete'])->name('complete');
            Route::post('{procedure}/cancel', [\App\Http\Controllers\PatientProcedureController::class, 'cancel'])->name('cancel');
            Route::get('{procedure}/print', [\App\Http\Controllers\PatientProcedureController::class, 'print'])->name('print');

            // Custom Pricing & Base Fee Billing
            Route::get('{procedure}/tariff-guide', [\App\Http\Controllers\PatientProcedureController::class, 'getTariffGuide'])->name('tariff-guide');
            Route::post('{procedure}/bill-base-fee', [\App\Http\Controllers\PatientProcedureController::class, 'billBaseFee'])->name('bill-base-fee');

            // Items Management (Bundled Billing)
            Route::get('{procedure}/items', [\App\Http\Controllers\PatientProcedureController::class, 'getItems'])->name('items.index');
            Route::get("{procedure}/{patient}/pending-bills", [\App\Http\Controllers\PatientProcedureController::class, "getItems"])->name("items.pending");
            Route::post('{procedure}/items/lab', [\App\Http\Controllers\PatientProcedureController::class, 'addLabRequest'])->name('items.lab');
            Route::post('{procedure}/items/imaging', [\App\Http\Controllers\PatientProcedureController::class, 'addImagingRequest'])->name('items.imaging');
            Route::post("{procedure}/items/service", [\App\Http\Controllers\PatientProcedureController::class, "addServiceBill"])->name("items.service");
            Route::post('{procedure}/items/medication', [\App\Http\Controllers\PatientProcedureController::class, 'addMedication'])->name('items.medication');
            Route::delete('{procedure}/items/{item}', [\App\Http\Controllers\PatientProcedureController::class, 'removeItem'])->name('items.destroy');

            // Team Members (via PatientProcedureController)
            Route::get('{procedure}/team', [\App\Http\Controllers\PatientProcedureController::class, 'getTeam'])->name('team.index');
            Route::post('{procedure}/team', [\App\Http\Controllers\PatientProcedureController::class, 'addTeamMember'])->name('team.store');
            Route::put('{procedure}/team/{member}', [\App\Http\Controllers\PatientProcedureController::class, 'updateTeamMember'])->name('team.update');
            Route::delete('{procedure}/team/{member}', [\App\Http\Controllers\PatientProcedureController::class, 'removeTeamMember'])->name('team.destroy');

            // Notes (via PatientProcedureController)
            Route::get('{procedure}/notes', [\App\Http\Controllers\PatientProcedureController::class, 'getNotes'])->name('notes.index');
            Route::get('{procedure}/notes/{note}/edit', [\App\Http\Controllers\PatientProcedureController::class, 'getNote'])->name('notes.edit');
            Route::post('{procedure}/notes', [\App\Http\Controllers\PatientProcedureController::class, 'addNote'])->name('notes.store');
            Route::put('{procedure}/notes/{note}', [\App\Http\Controllers\PatientProcedureController::class, 'updateNote'])->name('notes.update');
            Route::delete('{procedure}/notes/{note}', [\App\Http\Controllers\PatientProcedureController::class, 'deleteNote'])->name('notes.destroy');

            // Procedure History Lists (DataTable endpoints for orders history)
            Route::get('{procedure}/lab-history', [\App\Http\Controllers\PatientProcedureController::class, 'labHistoryList'])->name('lab-history');
            Route::get('{procedure}/imaging-history', [\App\Http\Controllers\PatientProcedureController::class, 'imagingHistoryList'])->name('imaging-history');
            Route::get('{procedure}/medication-history', [\App\Http\Controllers\PatientProcedureController::class, 'medicationHistoryList'])->name('medication-history');

            // Consent Management
            Route::patch('{procedure}/consent', [\App\Http\Controllers\PatientProcedureController::class, 'updateConsent'])->name('consent.update');
            Route::post('{procedure}/consent/sign', [\App\Http\Controllers\PatientProcedureController::class, 'signConsent'])->name('consent.sign');

            // Preparation & Safety Checklist Toggle
            Route::post('{procedure}/checklist-toggle', [\App\Http\Controllers\PatientProcedureController::class, 'toggleChecklistItem'])->name('checklist-toggle');

            // Attachments Management
            Route::post('{procedure}/attachments', [\App\Http\Controllers\PatientProcedureController::class, 'uploadAttachment'])->name('attachments.store');
            Route::get('{procedure}/attachments/{attachment}/download', [\App\Http\Controllers\PatientProcedureController::class, 'downloadAttachment'])->name('attachments.download');
            Route::delete('{procedure}/attachments/{attachment}', [\App\Http\Controllers\PatientProcedureController::class, 'deleteAttachment'])->name('attachments.destroy');

            // List procedures by patient (for clinical context modal and workbenches)
            Route::get('list-by-patient/{patient}', [\App\Http\Controllers\PatientProcedureController::class, 'listByPatient'])->name('list-by-patient');
        });

        Route::get('investigationHistoryList/{patient_id}', [EncounterController::class, 'investigationHistoryList'])->name('investigationHistoryList');
        Route::get('imagingHistoryList/{patient_id}', [EncounterController::class, 'imagingHistoryList'])->name('imagingHistoryList');
        Route::get('imagingBillList/{patient_id}', [EncounterController::class, 'imagingBillList'])->name('imagingBillList');
        Route::get('prescHistoryList/{patient_id}', [EncounterController::class, 'prescHistoryList'])->name('prescHistoryList');
        Route::get('prescBillList/{patient_id}', [EncounterController::class, 'prescBillList'])->name('prescBillList');
        Route::get('prescPendingList/{patient_id}', [EncounterController::class, 'prescPendingList'])->name('prescPendingList');
        Route::get('prescReadyList/{patient_id}', [EncounterController::class, 'prescReadyList'])->name('prescReadyList');
        Route::get('prescDispenseList/{patient_id}', [EncounterController::class, 'prescDispenseList'])->name('prescDispenseList');
        Route::get('investBillList/{patient_id}', [EncounterController::class, 'investBillList'])->name('investBillList');
        Route::get('investSampleList/{patient_id}', [EncounterController::class, 'investSampleList'])->name('investSampleList');
        Route::get('investResList/{patient_id}', [LabServiceRequestController::class, 'investResList'])->name('investResList');
        Route::resource('service-requests', LabServiceRequestController::class);
        Route::get('miscBillList/{patient_id}', [MiscBillController::class, 'miscBillList'])->name('miscBillList');
        Route::get('miscBillHistList/{patient_id?}', [MiscBillController::class, 'miscBillHistList'])->name('miscBillHistList');
        Route::post('bill-misc-bill', [MiscBillController::class, 'bill'])->name('bill-misc-bill');
        Route::get('investQueueList', [LabServiceRequestController::class, 'investQueueList'])->name('investQueueList');
        Route::get('investHistoryList', [LabServiceRequestController::class, 'investHistoryList'])->name('investHistoryList');

        // Billing Workbench Routes
        Route::get('/billing-workbench', [\App\Http\Controllers\BillingWorkbenchController::class, 'index'])->name('billing.workbench');
        Route::get('/billing-workbench/search-patients', [\App\Http\Controllers\BillingWorkbenchController::class, 'searchPatients'])->name('billing.search-patients');
        Route::get('/billing-workbench/payment-queue', [\App\Http\Controllers\BillingWorkbenchController::class, 'getPaymentQueue'])->name('billing.payment-queue');
        Route::get('/billing-workbench/queue-counts', [\App\Http\Controllers\BillingWorkbenchController::class, 'getQueueCounts'])->name('billing.queue-counts');
        Route::get('/billing-workbench/patient/{id}/billing-data', [\App\Http\Controllers\BillingWorkbenchController::class, 'getPatientBillingData'])->name('billing.patient-billing-data');
        Route::get('/billing-workbench/patient/{id}/receipts', [\App\Http\Controllers\BillingWorkbenchController::class, 'getPatientReceipts'])->name('billing.patient-receipts');
        Route::get('/billing-workbench/patient/{id}/transactions', [\App\Http\Controllers\BillingWorkbenchController::class, 'getPatientTransactions'])->name('billing.patient-transactions');
        Route::get('/billing-workbench/patient/{id}/account-transactions', [\App\Http\Controllers\BillingWorkbenchController::class, 'getAccountTransactions'])->name('billing.patient-account-transactions');
        Route::get('/billing-workbench/patient/{id}/account-summary', [\App\Http\Controllers\BillingWorkbenchController::class, 'getPatientAccountSummary'])->name('billing.patient-account-summary');
        Route::post('/billing-workbench/process-payment', [\App\Http\Controllers\BillingWorkbenchController::class, 'processPayment'])->name('billing.process-payment');
        Route::post('/billing-workbench/print-receipt', [\App\Http\Controllers\BillingWorkbenchController::class, 'printReceipt'])->middleware('printable')->name('billing.print-receipt');
        Route::post('/billing-workbench/print-invoice', [\App\Http\Controllers\BillingWorkbenchController::class, 'printInvoice'])->middleware('printable')->name('billing.print-invoice');
        Route::get('/billing-workbench/my-transactions', [\App\Http\Controllers\BillingWorkbenchController::class, 'getMyTransactions'])->name('billing.my-transactions');
        Route::get('/billing-workbench/my-activity', [\App\Http\Controllers\ProcessedTransactionsController::class, 'activity'])->name('billing.my-activity');
        Route::get('/billing-workbench/manage-transactions', [\App\Http\Controllers\BillingWorkbenchController::class, 'getManageTransactions'])->name('billing.manage-transactions');
        Route::post('/billing-workbench/adjust-payment', [\App\Http\Controllers\BillingWorkbenchController::class, 'adjustPaymentMethod'])->name('billing.adjust-payment');
        Route::post('/billing-workbench/void-transaction', [\App\Http\Controllers\BillingWorkbenchController::class, 'voidTransaction'])->name('billing.void-transaction');
        Route::get('/billing-workbench/payment/{id}/details', [\App\Http\Controllers\BillingWorkbenchController::class, 'getPaymentDetails'])->name('billing.payment-details');
        Route::post('/billing-workbench/book-walkin', [\App\Http\Controllers\ReceptionWorkbenchController::class, 'bookWalkinServices'])->name('billing.book-walkin');
        Route::get('/billing-workbench/services/lab', [\App\Http\Controllers\ReceptionWorkbenchController::class, 'getLabServices'])->name('billing.services.lab');
        Route::get('/billing-workbench/services/imaging', [\App\Http\Controllers\ReceptionWorkbenchController::class, 'getImagingServices'])->name('billing.services.imaging');
        Route::get('/billing-workbench/services/procedure', [\App\Http\Controllers\ReceptionWorkbenchController::class, 'getProcedureServices'])->name('billing.services.procedure');
        Route::get('/billing-workbench/products', [\App\Http\Controllers\ReceptionWorkbenchController::class, 'getProducts'])->name('billing.products');
        Route::post('/billing-workbench/tariff-preview', [\App\Http\Controllers\ReceptionWorkbenchController::class, 'getTariffPreview'])->name('billing.tariff-preview');
        Route::get('/billing-workbench/patient/{id}/recent-requests', [\App\Http\Controllers\ReceptionWorkbenchController::class, 'getRecentRequests'])->name('billing.patient-recent-requests');
        Route::delete('/billing-workbench/request/{type}/{id}/discard', [\App\Http\Controllers\ReceptionWorkbenchController::class, 'discardServiceRequest'])->name('billing.request.discard');
        Route::get('/billing-workbench/patient/{id}/admissions', [\App\Http\Controllers\BillingWorkbenchController::class, 'getAdmissionHistory'])->name('billing.admission-history');
        Route::get('/billing-workbench/admission/{id}/bill', [\App\Http\Controllers\BillingWorkbenchController::class, 'getAdmissionBillDetail'])->name('billing.admission-bill');
        Route::get('/billing-workbench/admission/{id}/print-bill', [\App\Http\Controllers\BillingWorkbenchController::class, 'printAdmissionBill'])->middleware('printable')->name('billing.print-admission-bill');
        Route::post('/billing-workbench/create-account', [\App\Http\Controllers\BillingWorkbenchController::class, 'createPatientAccount'])->name('billing.create-account');
        Route::post('/billing-workbench/make-deposit', [\App\Http\Controllers\BillingWorkbenchController::class, 'makeAccountDeposit'])->name('billing.make-deposit');
        Route::post('/billing-workbench/account-transaction', [\App\Http\Controllers\BillingWorkbenchController::class, 'processAccountTransaction'])->name('billing.account-transaction');
        Route::post('/billing-workbench/patient/{id}/generate-statement', [\App\Http\Controllers\BillingWorkbenchController::class, 'generateStatement'])->middleware('printable')->name('billing.generate-statement');
        Route::get('/billing-workbench/print-deposit-receipt/{id}', [\App\Http\Controllers\BillingWorkbenchController::class, 'printDepositReceipt'])->middleware('printable')->name('billing.print-deposit-receipt');
        Route::get('/billing-workbench/staff-list', [\App\Http\Controllers\BillingWorkbenchController::class, 'getStaffList'])->name('billing.staff-list');
        Route::get('/billing-workbench/organization-list', [\App\Http\Controllers\BillingWorkbenchController::class, 'getOrganizationList'])->name('billing.organization-list');
        Route::get('/billing-workbench/patient/{id}/billing-defaults', [\App\Http\Controllers\BillingWorkbenchController::class, 'getPatientBillingDefaults'])->name('billing.patient-billing-defaults');

        // Billing Shift Management
        Route::post('/billing-workbench/start-shift', [\App\Http\Controllers\BillingWorkbenchController::class, 'startBillingShift'])->name('billing.start-shift');
        Route::post('/billing-workbench/end-shift', [\App\Http\Controllers\BillingWorkbenchController::class, 'endBillingShift'])->name('billing.end-shift');
        Route::get('/billing-workbench/active-shift', [\App\Http\Controllers\BillingWorkbenchController::class, 'getActiveBillingShift'])->name('billing.active-shift');

        // Organization Admin CRUD
        Route::get('/admin/organizations', [\App\Http\Controllers\OrganizationController::class, 'index'])->name('organizations.index');
        Route::get('/admin/organizations/data', [\App\Http\Controllers\OrganizationController::class, 'data'])->name('organizations.data');
        Route::post('/admin/organizations', [\App\Http\Controllers\OrganizationController::class, 'store'])->name('organizations.store');
        Route::get('/admin/organizations/{organization}', [\App\Http\Controllers\OrganizationController::class, 'show'])->name('organizations.show');
        Route::put('/admin/organizations/{organization}', [\App\Http\Controllers\OrganizationController::class, 'update'])->name('organizations.update');
        Route::delete('/admin/organizations/{organization}', [\App\Http\Controllers\OrganizationController::class, 'destroy'])->name('organizations.destroy');
        Route::get('/admin/organizations/{organization}/bills', [\App\Http\Controllers\OrganizationController::class, 'bills'])->name('organizations.bills');
        Route::post('/admin/organizations/{organization}/settle', [\App\Http\Controllers\OrganizationController::class, 'settleBill'])->name('organizations.settle');

        // Shared Admission Module Routes
        Route::get('/admission-module/patient/{id}/admissions', [\App\Http\Controllers\AdmissionModuleController::class, 'getPatientAdmissions'])->name('admission-module.patient-admissions');
        Route::get('/admission-module/admission/{id}/detail', [\App\Http\Controllers\AdmissionModuleController::class, 'getAdmissionDetail'])->name('admission-module.admission-detail');
        Route::get('/admission-module/patient/{id}/history', [\App\Http\Controllers\AdmissionModuleController::class, 'getAdmissionHistory'])->name('admission-module.admission-history');
        Route::get('/admission-module/admission/{id}/print-bill', [\App\Http\Controllers\AdmissionModuleController::class, 'printAdmissionBill'])->middleware('printable')->name('admission-module.print-bill');

        // Store Context Override — shared across all workbenches (Plan §10 Step 1)
        Route::post('/store-context/set', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'setStoreContext'])->name('store-context.set');
        Route::post('/store-context/clear', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'clearStoreContext'])->name('store-context.clear');

        // Pharmacy Workbench Routes
        Route::get('/pharmacy-workbench', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'index'])->name('pharmacy.workbench');
        Route::get('/pharmacy-workbench/search-patients', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'searchPatients'])->name('pharmacy.search-patients');
        Route::get('/pharmacy-workbench/search-products', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'searchProducts'])->name('pharmacy.search-products');
        Route::get('/pharmacy-workbench/prescription-queue', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getPrescriptionQueue'])->name('pharmacy.prescription-queue');
        Route::get('/pharmacy-workbench/queue-counts', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getQueueCounts'])->name('pharmacy.queue-counts');
        Route::get('/pharmacy-workbench/patient/{id}/prescription-data', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getPatientPrescriptionData'])->name('pharmacy.patient-prescription-data');
        Route::get('/pharmacy-workbench/patient/{id}/dispensing-history', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getPatientDispensingHistory'])->name('pharmacy.patient-dispensing-history');
        // Store and stock routes
        Route::get('/pharmacy-workbench/stores', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getStores'])->name('pharmacy.stores');
        Route::get('/pharmacy-workbench/product/{id}/stock', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getProductStockByStore'])->name('pharmacy.product-stock');
        Route::post('/pharmacy-workbench/validate-cart-stock', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'validateCartStock'])->name('pharmacy.validate-cart-stock');
        // DataTables endpoints (matching presc.blade.php pattern)
        Route::get('/pharmacy-workbench/presc-bill-list/{patient_id}', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'prescBillList'])->name('pharmacy.presc-bill-list');
        Route::get('/pharmacy-workbench/presc-dispense-list/{patient_id}', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'prescDispenseList'])->name('pharmacy.presc-dispense-list');
        Route::get('/pharmacy-workbench/presc-history-list/{patient_id}', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'prescHistoryList'])->name('pharmacy.presc-history-list');
        Route::post('/pharmacy-workbench/dispense', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'dispenseMedication'])->name('pharmacy.dispense');
        Route::post('/pharmacy-workbench/dispense-free-form', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'dispenseFreeFormMedication'])->name('pharmacy.dispense-free-form');
        Route::post('/pharmacy/dispense-free-form', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'dispenseFreeFormMedication']);
        Route::post('/pharmacy-workbench/record-billing', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'recordBilling'])->name('pharmacy.record-billing');
        Route::post('/pharmacy-workbench/bill', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'billPrescriptions'])->name('pharmacy.bill');
        Route::post('/pharmacy-workbench/dismiss', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'dismissPrescriptions'])->name('pharmacy.dismiss');
        Route::get('/pharmacy-workbench/dismissed-prescriptions/{patientId?}', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getDismissedPrescriptions'])->whereNumber('patientId')->name('pharmacy.dismissed');
        Route::post('/pharmacy-workbench/restore-dismissed', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'restoreDismissedPrescriptions'])->name('pharmacy.restore-dismissed');
        Route::post('/pharmacy-workbench/create-request', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'createPrescriptionRequest'])->name('pharmacy.create-request');
        Route::get('/pharmacy-workbench/my-transactions', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getMyTransactions'])->name('pharmacy.my-transactions');
        Route::post('/pharmacy-workbench/print-prescription-slip', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'printPrescriptionSlip'])->name('pharmacy.print-prescription-slip');
        Route::post('/pharmacy-workbench/apply-combo', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'pharmacyApplyCombo'])->name('pharmacy.applyCombo');
        Route::post('/pharmacy-workbench/remove-bundle', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'removeBundle'])->name('pharmacy.removeBundle');
        Route::post('/pharmacy-workbench/remove-bundle-item', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'removeBundleItem'])->name('pharmacy.removeBundleItem');

        // Dispense Medication with Batch Aliases
        Route::post('/pharmacy/dispense-with-batch', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'dispenseMedicationWithBatch']);
        Route::post('/pharmacy-workbench/dispense-with-batch', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'dispenseMedicationWithBatch']);

        // Pharmacy Returns Management Routes
        Route::get('/pharmacy/returns', [\App\Http\Controllers\PharmacyReturnsController::class, 'index'])->name('pharmacy.returns.index');
        Route::get('/pharmacy/returns/index', [\App\Http\Controllers\PharmacyReturnsController::class, 'index']);
        Route::get('/pharmacy/returns/datatables', [\App\Http\Controllers\PharmacyReturnsController::class, 'datatables'])->name('pharmacy.returns.datatables');
        Route::get('/pharmacy/returns/search-dispensed', [\App\Http\Controllers\PharmacyReturnsController::class, 'searchDispensedItems']);
        Route::get('/pharmacy/returns/search-dispensed-items', [\App\Http\Controllers\PharmacyReturnsController::class, 'searchDispensedItems'])->name('pharmacy.returns.search-dispensed');
        Route::get('/pharmacy/returns/create', [\App\Http\Controllers\PharmacyReturnsController::class, 'create'])->name('pharmacy.returns.create');
        Route::post('/pharmacy/returns', [\App\Http\Controllers\PharmacyReturnsController::class, 'store'])->name('pharmacy.returns.store');
        Route::post('/pharmacy/returns/store', [\App\Http\Controllers\PharmacyReturnsController::class, 'store']);
        Route::post('/pharmacy/returns/bulk-store', [\App\Http\Controllers\PharmacyReturnsController::class, 'bulkStore'])->name('pharmacy.returns.bulk-store');
        Route::get('/pharmacy/returns/{id}', [\App\Http\Controllers\PharmacyReturnsController::class, 'show'])->name('pharmacy.returns.show');
        Route::post('/pharmacy/returns/{id}/approve', [\App\Http\Controllers\PharmacyReturnsController::class, 'approve'])->name('pharmacy.returns.approve');
        Route::post('/pharmacy/returns/{id}/reject', [\App\Http\Controllers\PharmacyReturnsController::class, 'reject'])->name('pharmacy.returns.reject');
        Route::post('/pharmacy/returns/{id}/process-refund', [\App\Http\Controllers\PharmacyReturnsController::class, 'processRefund'])->name('pharmacy.returns.process-refund');
        Route::post('/pharmacy/returns/bulk-approve', [\App\Http\Controllers\PharmacyReturnsController::class, 'bulkApprove'])->name('pharmacy.returns.bulk-approve');
        Route::post('/pharmacy/returns/bulk-reject', [\App\Http\Controllers\PharmacyReturnsController::class, 'bulkReject'])->name('pharmacy.returns.bulk-reject');

        // Pharmacy Damages Management Routes
        Route::get('/pharmacy/damages', [\App\Http\Controllers\PharmacyDamagesController::class, 'index'])->name('pharmacy.damages.index');
        Route::get('/pharmacy/damages/index', [\App\Http\Controllers\PharmacyDamagesController::class, 'index']);
        Route::get('/pharmacy/damages/datatables', [\App\Http\Controllers\PharmacyDamagesController::class, 'datatables'])->name('pharmacy.damages.datatables');
        Route::get('/pharmacy/damages/search-products', [\App\Http\Controllers\PharmacyDamagesController::class, 'searchProducts'])->name('pharmacy.damages.search-products');
        Route::get('/pharmacy/damages/get-batches', [\App\Http\Controllers\PharmacyDamagesController::class, 'getBatches'])->name('pharmacy.damages.get-batches');
        Route::get('/pharmacy/damages/create', [\App\Http\Controllers\PharmacyDamagesController::class, 'create'])->name('pharmacy.damages.create');
        Route::post('/pharmacy/damages', [\App\Http\Controllers\PharmacyDamagesController::class, 'store'])->name('pharmacy.damages.store');
        Route::post('/pharmacy/damages/store', [\App\Http\Controllers\PharmacyDamagesController::class, 'store']);
        Route::get('/pharmacy/damages/{id}', [\App\Http\Controllers\PharmacyDamagesController::class, 'show'])->name('pharmacy.damages.show');
        Route::post('/pharmacy/damages/{id}/approve', [\App\Http\Controllers\PharmacyDamagesController::class, 'approve'])->name('pharmacy.damages.approve');
        Route::post('/pharmacy/damages/{id}/reject', [\App\Http\Controllers\PharmacyDamagesController::class, 'reject'])->name('pharmacy.damages.reject');

        // Pharmacy Reports Routes & Aliases
        Route::get('/pharmacy/reports', [\App\Http\Controllers\PharmacyReportsController::class, 'index'])->name('pharmacy.reports.index');
        Route::get('/pharmacy/reports/index', [\App\Http\Controllers\PharmacyReportsController::class, 'index']);
        Route::get('/pharmacy/reports/stock-overview', [\App\Http\Controllers\PharmacyReportsController::class, 'stockReport'])->name('pharmacy.reports.stock-overview');
        Route::get('/pharmacy/reports/stock-report', [\App\Http\Controllers\PharmacyReportsController::class, 'stockReport']);
        Route::get('/pharmacy/reports/stock-by-store', [\App\Http\Controllers\PharmacyReportsController::class, 'stockByStore'])->name('pharmacy.reports.by-store');
        Route::get('/pharmacy/reports/by-store', [\App\Http\Controllers\PharmacyReportsController::class, 'stockByStore']);
        Route::get('/pharmacy/reports/stock-by-category', [\App\Http\Controllers\PharmacyReportsController::class, 'stockByCategory'])->name('pharmacy.reports.by-category');
        Route::get('/pharmacy/reports/by-category', [\App\Http\Controllers\PharmacyReportsController::class, 'stockByCategory']);
        Route::get('/pharmacy/reports/valuation', [\App\Http\Controllers\PharmacyReportsController::class, 'valuationReport'])->name('pharmacy.reports.valuation');
        Route::get('/pharmacy/reports/export-stock', [\App\Http\Controllers\PharmacyReportsController::class, 'exportStock'])->name('pharmacy.reports.export-stock');
        Route::get('/pharmacy/reports/print-stock', [\App\Http\Controllers\PharmacyReportsController::class, 'printStock'])->name('pharmacy.reports.print-stock');
        Route::get('/pharmacy-workbench/reports/print-stock', [\App\Http\Controllers\PharmacyReportsController::class, 'printStock']);
        Route::get('/pharmacy/reports/expiring-stock', [\App\Http\Controllers\PharmacyReportsController::class, 'expiringStock'])->name('pharmacy.reports.expiring');
        Route::get('/pharmacy/reports/expiring', [\App\Http\Controllers\PharmacyReportsController::class, 'expiringStock']);
        Route::get('/pharmacy/reports/movement-analysis', [\App\Http\Controllers\PharmacyReportsController::class, 'movementAnalysis'])->name('pharmacy.reports.movement-analysis');

        // Pharmacy Reports & Analytics Routes
        Route::get('/pharmacy-workbench/pharmacists', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getPharmacists'])->name('pharmacy.pharmacists');
        Route::get('/pharmacy-workbench/filter-hmos', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getHmosForFilter'])->name('pharmacy.filterHmos');
        Route::get('/pharmacy-workbench/filter-doctors', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getDoctorsForFilter'])->name('pharmacy.filterDoctors');
        Route::get('/pharmacy-workbench/product-categories', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getProductCategories'])->name('pharmacy.productCategories');
        Route::get('/pharmacy-workbench/reports/statistics', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getReportStatistics'])->name('pharmacy.reports.statistics');
        Route::get('/pharmacy-workbench/reports/dispensing', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getDispensingReport'])->name('pharmacy.reports.dispensing');
        Route::get('/pharmacy-workbench/reports/revenue', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getRevenueReport'])->name('pharmacy.reports.revenue');
        Route::get('/pharmacy-workbench/reports/stock', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getStockReport'])->name('pharmacy.reports.stock');
        Route::get('/pharmacy-workbench/reports/performance', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getPerformanceReport'])->name('pharmacy.reports.performance');
        Route::get('/pharmacy-workbench/reports/hmo-claims', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getHmoClaimsReport'])->name('pharmacy.reports.hmo-claims');
        Route::get('/pharmacy-workbench/reports/top-products', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getTopProducts'])->name('pharmacy.reports.top-products');
        Route::get('/pharmacy-workbench/reports/payment-methods', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getPaymentMethodsBreakdown'])->name('pharmacy.reports.payment-methods');
        Route::get('/pharmacy-workbench/reports/export', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'exportReports'])->name('pharmacy.reports.export');
        Route::get('/pharmacy-workbench/reports/executive-summary', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getExecutiveSummary'])->name('pharmacy.reports.executive-summary');
        Route::get('/pharmacy-workbench/reports/executive-summary/print', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'printExecutiveSummary'])->name('pharmacy.reports.executive-summary.print');

        // Lab Workbench Routes
        Route::get('/lab-workbench', [\App\Http\Controllers\LabWorkbenchController::class, 'index'])->name('lab.workbench');
        Route::get('/lab-workbench/patient-search', [\App\Http\Controllers\LabWorkbenchController::class, 'searchPatients'])->name('lab.search-patients');
        Route::get('/lab-workbench/queue', [\App\Http\Controllers\LabWorkbenchController::class, 'getLabQueue'])->name('lab.queue');
        Route::get('/lab-workbench/queue-counts', [\App\Http\Controllers\LabWorkbenchController::class, 'getQueueCounts'])->name('lab.queue-counts');
        Route::get('/lab-workbench/patient/{id}/requests', [\App\Http\Controllers\LabWorkbenchController::class, 'getPatientRequests'])->name('lab.patient-requests');
        Route::get('/lab-workbench/patient/{id}/vitals', [\App\Http\Controllers\LabWorkbenchController::class, 'getPatientVitals'])->name('lab.patient-vitals');
        Route::get('/lab-workbench/patient/{id}/notes', [\App\Http\Controllers\LabWorkbenchController::class, 'getPatientNotes'])->name('lab.patient-notes');
        Route::get('/lab-workbench/patient/{id}/medications', [\App\Http\Controllers\LabWorkbenchController::class, 'getPatientMedications'])->name('lab.patient-medications');
        Route::get('/lab-workbench/patient/{id}/clinical-context', [\App\Http\Controllers\LabWorkbenchController::class, 'getClinicalContext'])->name('lab.clinical-context');
        Route::post('/lab-workbench/record-billing', [\App\Http\Controllers\LabWorkbenchController::class, 'recordBilling'])->name('lab.recordBilling');
        Route::post('/lab-workbench/apply-combo', [\App\Http\Controllers\LabWorkbenchController::class, 'labApplyCombo'])->name('lab.applyCombo');
        Route::post('/lab-workbench/remove-bundle', [\App\Http\Controllers\LabWorkbenchController::class, 'removeBundle'])->name('lab.removeBundle');
        Route::post('/lab-workbench/remove-bundle-item', [\App\Http\Controllers\LabWorkbenchController::class, 'removeBundleItem'])->name('lab.removeBundleItem');
        Route::post('/lab-workbench/claim-self-perform', [\App\Http\Controllers\LabWorkbenchController::class, 'claimSelfPerform'])->name('lab.claimSelfPerform');
        Route::post('/lab-workbench/collect-sample', [\App\Http\Controllers\LabWorkbenchController::class, 'collectSample'])->name('lab.collectSample');
        Route::post('/lab-workbench/dismiss-requests', [\App\Http\Controllers\LabWorkbenchController::class, 'dismissRequests'])->name('lab.dismissRequests');
        Route::get('/lab-workbench/lab-service-requests/{id}', [\App\Http\Controllers\LabWorkbenchController::class, 'getLabRequest'])->name('lab.getRequest');
        Route::get('/lab-workbench/lab-service-requests/{id}/attachments', [\App\Http\Controllers\LabWorkbenchController::class, 'getRequestAttachments'])->name('lab.getAttachments');
        Route::post('/lab-workbench/save-result', [\App\Http\Controllers\LabWorkbenchController::class, 'saveResult'])->name('lab.saveResult');

        // Delete, Restore, Dismiss, Audit
        Route::delete('/lab-workbench/lab-service-requests/{id}', [\App\Http\Controllers\LabWorkbenchController::class, 'deleteRequest'])->name('lab.deleteRequest');
        Route::post('/lab-workbench/lab-service-requests/{id}/restore', [\App\Http\Controllers\LabWorkbenchController::class, 'restoreRequest'])->name('lab.restoreRequest');
        Route::post('/lab-workbench/lab-service-requests/{id}/dismiss-free-form', [\App\Http\Controllers\LabWorkbenchController::class, 'dismissFreeForm'])->name('lab.dismissFreeForm');
        Route::post('/lab-workbench/lab-service-requests/{id}/dismiss', [\App\Http\Controllers\LabWorkbenchController::class, 'dismissRequest'])->name('lab.dismissRequest');
        Route::post('/lab-workbench/lab-service-requests/{id}/undismiss', [\App\Http\Controllers\LabWorkbenchController::class, 'undismissRequest'])->name('lab.undismissRequest');
        Route::get('/lab-workbench/deleted-requests/{patientId?}', [\App\Http\Controllers\LabWorkbenchController::class, 'getDeletedRequests'])->name('lab.deletedRequests');
        Route::get('/lab-workbench/dismissed-requests/{patientId?}', [\App\Http\Controllers\LabWorkbenchController::class, 'getDismissedRequests'])->name('lab.dismissedRequests');
        Route::get('/lab-workbench/audit-logs', [\App\Http\Controllers\LabWorkbenchController::class, 'getAuditLogs'])->name('lab.auditLogs');

        // New Request & Reports Routes
        Route::post('/lab-workbench/store-request', [\App\Http\Controllers\LabWorkbenchController::class, 'storeLabRequest'])->name('lab.storeRequest');
        Route::get('/lab-workbench/reports', [\App\Http\Controllers\LabWorkbenchController::class, 'getLabReports'])->name('lab.reports');
        Route::get('/lab-workbench/statistics', [\App\Http\Controllers\LabWorkbenchController::class, 'getLabStatistics'])->name('lab.statistics');
        Route::get('/lab-workbench/filter-doctors', [\App\Http\Controllers\LabWorkbenchController::class, 'getRequestingDoctors'])->name('lab.filterDoctors');
        Route::get('/lab-workbench/filter-hmos', [\App\Http\Controllers\LabWorkbenchController::class, 'getHmosForFilter'])->name('lab.filterHmos');
        Route::get('/lab-workbench/filter-services', [\App\Http\Controllers\LabWorkbenchController::class, 'getLabServicesForFilter'])->name('lab.filterServices');

        // Shorthand Route Aliases for Lab Reports AJAX operations
        Route::get('/lab/filterDoctors', [\App\Http\Controllers\LabWorkbenchController::class, 'getRequestingDoctors']);
        Route::get('/lab/filterHmos', [\App\Http\Controllers\LabWorkbenchController::class, 'getHmosForFilter']);
        Route::get('/lab/filterServices', [\App\Http\Controllers\LabWorkbenchController::class, 'getLabServicesForFilter']);
        Route::get('/lab/statistics', [\App\Http\Controllers\LabWorkbenchController::class, 'getLabStatistics']);
        Route::get('/lab/reports', [\App\Http\Controllers\LabWorkbenchController::class, 'getLabReports']);

        // Lab Number Routes
        Route::get('/lab-workbench/next-lab-number', [\App\Http\Controllers\LabWorkbenchController::class, 'getNextLabNumber'])->name('lab.nextLabNumber');
        Route::get('/lab-workbench/check-lab-number', [\App\Http\Controllers\LabWorkbenchController::class, 'checkLabNumberExists'])->name('lab.checkLabNumber');

        // Lab Result Approval Routes
        Route::get('/lab-workbench/approval-queue', [\App\Http\Controllers\LabWorkbenchController::class, 'getApprovalQueue'])->name('lab.approvalQueue');
        Route::get('/lab-workbench/approval-count', [\App\Http\Controllers\LabWorkbenchController::class, 'getApprovalCount'])->name('lab.approvalCount');
        Route::get('/lab-workbench/approval/{id}', [\App\Http\Controllers\LabWorkbenchController::class, 'getApprovalDetail'])->name('lab.approvalDetail');
        Route::post('/lab-workbench/approval/{id}/approve', [\App\Http\Controllers\LabWorkbenchController::class, 'approveResult'])->name('lab.approveResult');
        Route::post('/lab-workbench/approval/{id}/reject', [\App\Http\Controllers\LabWorkbenchController::class, 'rejectResult'])->name('lab.rejectResult');
        Route::post('/lab-workbench/approval/{id}/reverse', [\App\Http\Controllers\LabWorkbenchController::class, 'reverseApproval'])->name('lab.reverseApproval');
        Route::post('/lab-workbench/self-approve/{id}', [\App\Http\Controllers\LabWorkbenchController::class, 'selfApproveResult'])->name('lab.selfApproveResult');

        // Imaging Workbench Routes
        Route::get('/imaging-workbench', [\App\Http\Controllers\ImagingWorkbenchController::class, 'index'])->name('imaging.workbench');
        Route::get('/imaging-workbench/patient-search', [\App\Http\Controllers\ImagingWorkbenchController::class, 'searchPatients'])->name('imaging.search-patients');
        Route::get('/imaging-workbench/queue', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getImagingQueue'])->name('imaging.queue');
        Route::get('/imaging-workbench/queue-counts', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getQueueCounts'])->name('imaging.queue-counts');
        Route::get('/imaging-workbench/patient/{id}/requests', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getPatientRequests'])->name('imaging.patient-requests');
        Route::get('/imaging-workbench/patient/{id}/vitals', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getPatientVitals'])->name('imaging.patient-vitals');
        Route::get('/imaging-workbench/patient/{id}/notes', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getPatientNotes'])->name('imaging.patient-notes');
        Route::get('/imaging-workbench/patient/{id}/medications', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getPatientMedications'])->name('imaging.patient-medications');
        Route::get('/imaging-workbench/patient/{id}/clinical-context', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getClinicalContext'])->name('imaging.clinical-context');
        Route::get('/imaging-workbench/patient/{patientId}/history', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getImagingHistoryList'])->name('imaging.patient-history');
        Route::post('/imaging-workbench/record-billing', [\App\Http\Controllers\ImagingWorkbenchController::class, 'recordBilling'])->name('imaging.recordBilling');
        Route::post('/imaging-workbench/claim-self-perform', [\App\Http\Controllers\ImagingWorkbenchController::class, 'claimSelfPerform'])->name('imaging.claimSelfPerform');
        Route::post('/imaging-workbench/dismiss-requests', [\App\Http\Controllers\ImagingWorkbenchController::class, 'dismissRequests'])->name('imaging.dismissRequests');
        Route::get('/imaging-workbench/imaging-service-requests/{id}', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getImagingRequest'])->name('imaging.getRequest');
        Route::get('/imaging-workbench/imaging-service-requests/{id}/attachments', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getRequestAttachments'])->name('imaging.getAttachments');
        Route::post('/imaging-workbench/save-result', [\App\Http\Controllers\ImagingWorkbenchController::class, 'saveResult'])->name('imaging.saveResult');
        Route::delete('/imaging-workbench/imaging-service-requests/{id}', [\App\Http\Controllers\ImagingWorkbenchController::class, 'deleteRequest'])->name('imaging.deleteRequest');
        Route::post('/imaging-workbench/imaging-service-requests/{id}/restore', [\App\Http\Controllers\ImagingWorkbenchController::class, 'restoreRequest'])->name('imaging.restoreRequest');
        Route::post('/imaging-workbench/imaging-service-requests/{id}/dismiss-free-form', [\App\Http\Controllers\ImagingWorkbenchController::class, 'dismissFreeForm'])->name('imaging.dismissFreeForm');
        Route::post('/imaging-workbench/imaging-service-requests/{id}/dismiss', [\App\Http\Controllers\ImagingWorkbenchController::class, 'dismissRequest'])->name('imaging.dismissRequest');
        Route::post('/imaging-workbench/imaging-service-requests/{id}/undismiss', [\App\Http\Controllers\ImagingWorkbenchController::class, 'undismissRequest'])->name('imaging.undismissRequest');
        Route::get('/imaging-workbench/deleted-requests/{patientId?}', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getDeletedRequests'])->name('imaging.deletedRequests');
        Route::get('/imaging-workbench/dismissed-requests/{patientId?}', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getDismissedRequests'])->name('imaging.dismissedRequests');
        Route::get('/imaging-workbench/audit-logs', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getAuditLog'])->name('imaging.auditLogs');
        Route::get('/imaging-workbench/search-services', [\App\Http\Controllers\ImagingWorkbenchController::class, 'searchServices'])->name('imaging.searchServices');
        Route::post('/imaging-workbench/create-request', [\App\Http\Controllers\ImagingWorkbenchController::class, 'createRequest'])->name('imaging.createRequest');
        Route::post('/imaging-workbench/clinical-requests/apply-combo', [\App\Http\Controllers\ImagingWorkbenchController::class, 'imagingApplyCombo'])->name('imaging.applyCombo');
        Route::post('/imaging-workbench/apply-combo', [\App\Http\Controllers\ImagingWorkbenchController::class, 'imagingApplyCombo']);
        Route::post('/imaging-workbench/remove-bundle', [\App\Http\Controllers\ImagingWorkbenchController::class, 'removeBundle'])->name('imaging.removeBundle');
        Route::post('/imaging-workbench/remove-bundle-item', [\App\Http\Controllers\ImagingWorkbenchController::class, 'removeBundleItem'])->name('imaging.removeBundleItem');

        // Imaging reports (imaging's own data; the page used to call the laboratory's endpoints)
        Route::get('/imaging-workbench/reports', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getImagingReports'])->name('imaging.reports');
        Route::get('/imaging-workbench/statistics', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getImagingStatistics'])->name('imaging.statistics');
        Route::get('/imaging-workbench/filter-doctors', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getRequestingDoctors'])->name('imaging.filterDoctors');
        Route::get('/imaging-workbench/filter-hmos', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getHmosForFilter'])->name('imaging.filterHmos');
        Route::get('/imaging-workbench/filter-services', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getImagingServicesForFilter'])->name('imaging.filterServices');

        // Imaging Result Approval Routes
        Route::get('/imaging-workbench/approval-queue', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getApprovalQueue'])->name('imaging.approvalQueue');
        Route::get('/imaging-workbench/approval-count', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getApprovalCount'])->name('imaging.approvalCount');
        Route::get('/imaging-workbench/approval/{id}', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getApprovalDetail'])->name('imaging.approvalDetail');
        Route::post('/imaging-workbench/approval/{id}/approve', [\App\Http\Controllers\ImagingWorkbenchController::class, 'approveResult'])->name('imaging.approveResult');
        Route::post('/imaging-workbench/approval/{id}/reject', [\App\Http\Controllers\ImagingWorkbenchController::class, 'rejectResult'])->name('imaging.rejectResult');
        Route::post('/imaging-workbench/approval/{id}/reverse', [\App\Http\Controllers\ImagingWorkbenchController::class, 'reverseApproval'])->name('imaging.reverseApproval');
        Route::post('/imaging-workbench/self-approve/{id}', [\App\Http\Controllers\ImagingWorkbenchController::class, 'selfApproveResult'])->name('imaging.selfApproveResult');

        // Shorthand Route Aliases for Imaging Workbench AJAX operations
        Route::post('/imaging/recordBilling', [\App\Http\Controllers\ImagingWorkbenchController::class, 'recordBilling']);
        Route::post('/imaging/saveResult', [\App\Http\Controllers\ImagingWorkbenchController::class, 'saveResult']);
        Route::post('/imaging/dismissRequests', [\App\Http\Controllers\ImagingWorkbenchController::class, 'dismissRequests']);
        Route::get('/imaging/queue-counts', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getQueueCounts']);
        Route::get('/imaging/queue', [\App\Http\Controllers\ImagingWorkbenchController::class, 'getImagingQueue']);

        // Imaging Service Request Routes (Legacy)
        Route::resource('imaging-requests', ImagingServiceRequestController::class);
        Route::post('bill-imaging', [ImagingServiceRequestController::class, 'bill'])->name('bill-imaging');
        Route::post('save-imaging-result', [ImagingServiceRequestController::class, 'saveResult'])->name('save-imaging-result');
        Route::get('imagingResList/{patient_id}', [ImagingServiceRequestController::class, 'imagingResList'])->name('imagingResList');
        Route::get('imagingBillList/{patient_id}', [ImagingServiceRequestController::class, 'imagingBillList'])->name('imagingBillList');
        Route::get('imagingQueueList', [ImagingServiceRequestController::class, 'imagingQueueList'])->name('imagingQueueList');
        Route::get('imagingHistoryList', [ImagingServiceRequestController::class, 'imagingHistoryList'])->name('imaging.historyList');

        Route::get('patientNursngNote/{patient_id}/{note_type}', [NursingNoteController::class, 'patientNursngNote'])->name('patientNursngNote');
        Route::get('EncounterHistoryList/{patient_id}', [EncounterController::class, 'EncounterHistoryList'])->name('EncounterHistoryList');
        Route::post('auto-save-encounter-note', [EncounterController::class, 'autosaveNotes'])->name('auto-save-encounter-note');
    });

    Route::group(['middleware' => ['auth']], function () {
        // Shared Clinical Context endpoints (used by all workbenches via clinical-context.js)
        Route::get('clinical-context/patient/{patientId}/vitals', [ClinicalContextController::class, 'getVitals'])->name('clinical-context.vitals');
        Route::get('clinical-context/patient/{patientId}/notes', [ClinicalContextController::class, 'getNotes'])->name('clinical-context.notes');
        Route::get('clinical-context/patient/{patientId}/medications', [ClinicalContextController::class, 'getMedications'])->name('clinical-context.medications');
        Route::get('clinical-context/patient/{patientId}/allergies', [ClinicalContextController::class, 'getAllergies'])->name('clinical-context.allergies');
        Route::get('clinical-context/patient/{patientId}/labs', [ClinicalContextController::class, 'getLabs'])->name('clinical-context.labs');
        Route::get('clinical-context/patient/{patientId}/imaging', [ClinicalContextController::class, 'getImaging'])->name('clinical-context.imaging');
        Route::get('clinical-context/patient/{patientId}/procedures', [ClinicalContextController::class, 'getProcedures'])->name('clinical-context.procedures');

        // Shared Request Details
        Route::get('shared/request/{type}/{id}/details', [\App\Http\Controllers\ReceptionWorkbenchController::class, 'getRequestDetails'])->name('shared.request.details');

        // LLM Integration Routes
        Route::post('llm/patient-summary', [\App\Http\Controllers\LlmController::class, 'generatePatientSummary'])->name('llm.patient-summary');
        Route::post('llm/polish-note', [\App\Http\Controllers\LlmController::class, 'polishNote'])->name('llm.polish-note');
        Route::post('llm/clinical-scribe/process', [\App\Http\Controllers\LlmController::class, 'processScribeSession'])->name('llm.clinical-scribe.process');
        Route::post('llm/clinical-scribe/convert-format', [\App\Http\Controllers\LlmController::class, 'convertFormat'])->name('llm.clinical-scribe.convert-format');
        Route::post('llm/clinical-scribe/sign', [\App\Http\Controllers\LlmController::class, 'signScribeSession'])->name('llm.clinical-scribe.sign');
        Route::get('llm/providers', [\App\Http\Controllers\LlmController::class, 'getProviders'])->name('llm.providers')->middleware('role:SUPERADMIN|ADMIN');
        Route::get('llm/models/{provider}', [\App\Http\Controllers\LlmController::class, 'getModels'])->name('llm.models')->middleware('role:SUPERADMIN|ADMIN');
        Route::post('llm/test-connection', [\App\Http\Controllers\LlmController::class, 'testConnection'])->name('llm.test-connection')->middleware('role:SUPERADMIN|ADMIN');

        // Clinical Alerts CRUD
        Route::get('clinical-alerts/patient/{patientId}', [\App\Http\Controllers\ClinicalAlertController::class, 'index'])->name('clinical-alerts.index');
        Route::post('clinical-alerts/patient/{patientId}', [\App\Http\Controllers\ClinicalAlertController::class, 'store'])->name('clinical-alerts.store');
        Route::put('clinical-alerts/patient/{patientId}/{alertId}', [\App\Http\Controllers\ClinicalAlertController::class, 'update'])->name('clinical-alerts.update');
        Route::delete('clinical-alerts/patient/{patientId}/{alertId}', [\App\Http\Controllers\ClinicalAlertController::class, 'destroy'])->name('clinical-alerts.destroy');

        // Result View Tracking (lab/imaging result audit trail + unviewed badges)
        Route::post('result-views', [\App\Http\Controllers\ResultViewController::class, 'store'])->name('result-views.store');
        Route::get('result-views/unviewed-counts/{patient_id}', [\App\Http\Controllers\ResultViewController::class, 'unviewedCounts'])->name('result-views.unviewed');
        Route::get('result-views/{type}/{id}', [\App\Http\Controllers\ResultViewController::class, 'show'])->name('result-views.show');

        // Non-Pharmacological Care Orders
        Route::get('non-pharm-orders/patient/{patient_id}', [\App\Http\Controllers\NonPharmOrderController::class, 'getPatientOrders'])->name('non-pharm-orders.patient');
        Route::post('non-pharm-orders', [\App\Http\Controllers\NonPharmOrderController::class, 'store'])->name('non-pharm-orders.store');
        Route::post('non-pharm-orders/{id}/complete', [\App\Http\Controllers\NonPharmOrderController::class, 'complete'])->name('non-pharm-orders.complete');
        Route::delete('non-pharm-orders/{id}', [\App\Http\Controllers\NonPharmOrderController::class, 'destroy'])->name('non-pharm-orders.destroy');

        // Service Combo Search (Web Route for Encounter selection)
        Route::get('service-combos/search', function (Illuminate\Http\Request $request) {
            $term = (string) ($request->term ?? $request->q ?? '');
            $query = App\Models\Service::with(['bundleItems.service', 'bundleItems.product', 'price'])
                ->where('is_combo', true)
                ->where('status', 1);

            if ($term !== '') {
                \App\Helpers\ClinicalSearchHelper::applyComboSearch($query, $term);
            }

            $combos = $query->limit(25)->get()->map(function ($combo) {
                $items = $combo->bundleItems->map(function ($i) {
                    return $i->item_type === 'service'
                        ? (optional($i->service)->service_name ?? 'Service')
                        : (optional($i->product)->product_name ?? 'Product');
                })->implode(', ');

                return [
                    'id' => $combo->id,
                    'service_name' => $combo->service_name,
                    'price' => optional($combo->price)->sale_price ?? 0,
                    'items_summary' => $items,
                ];
            });

            return response()->json($combos);
        })->name('api.service-combos.search');

        // Creating and Listing Permissions
        Route::resource('services', ServiceController::class);
        Route::post('services/{id}/toggle-status', [ServiceController::class, 'toggleStatus'])->name('services.toggle-status');
        Route::resource('beds', BedController::class);
        Route::get('bed-list', [BedController::class, 'listBeds'])->name('bed-list');

        // Procedure Categories Management
        Route::resource('procedure-categories', \App\Http\Controllers\ProcedureCategoryController::class);
        Route::get('procedure-categories-list', [\App\Http\Controllers\ProcedureCategoryController::class, 'list'])->name('procedure-categories.list');

        // Ward Management
        Route::resource('wards', WardController::class);
        Route::get('ward-list', [WardController::class, 'listWards'])->name('ward-list');
        Route::get('wards-for-select', [WardController::class, 'getWardsForSelect'])->name('wards-for-select');
        Route::get('ward-availability', [WardController::class, 'getAvailability'])->name('ward-availability');

        // Checklist Templates
        Route::resource('checklist-templates', ChecklistTemplateController::class);
        Route::get('checklist-template-list', [ChecklistTemplateController::class, 'listTemplates'])->name('checklist-template-list');
        Route::post('checklist-templates/{template}/items', [ChecklistTemplateController::class, 'addItem'])->name('checklist-templates.add-item');
        Route::put('checklist-template-items/{item}', [ChecklistTemplateController::class, 'updateItem'])->name('checklist-template-items.update');
        Route::delete('checklist-template-items/{item}', [ChecklistTemplateController::class, 'deleteItem'])->name('checklist-template-items.delete');

        Route::resource('admission-requests', AdmissionRequestController::class);
        Route::get('discharge-patient/{admission_req_id}', [AdmissionRequestController::class, 'dischargePatient'])->name('discharge-patient');
        Route::post('discharge-patient-api/{admission_req_id}', [AdmissionRequestController::class, 'dischargePatientApi'])->name('discharge-patient-api');
        Route::post('assign-bed', [AdmissionRequestController::class, 'assignBed'])->name('assign-bed');
        Route::post('assign-bill', [AdmissionRequestController::class, 'assignBill'])->name('assign-bill');
        Route::get('bed-coverage', [AdmissionRequestController::class, 'getBedCoverage'])->name('bed-coverage');
        Route::get('services-list', [ServiceController::class, 'listServices'])->name('services-list');
        Route::get('services/{id}/build-template', [ServiceController::class, 'buildTemplate'])->name('services.build-template');
        Route::post('services/{id}/save-template', [ServiceController::class, 'saveTemplate'])->name('services.save-template');
        Route::get('servicess/{id}', [accountsController::class, 'index'])->name('servicess');
        Route::get('services-list/{id}', [accountsController::class, 'services'])->name('service-list');
        Route::get('product-list/{id}', [accountsController::class, 'products'])->name('accounts.product-list');
        Route::get('settled-services/{id}', [accountsController::class, 'settledServices'])->name('settled-services');
        Route::get('settled-products/{id}', [accountsController::class, 'settledProducts'])->name('settled-products');
        Route::get('paid-services/{id}', [accountsController::class, 'serviceView'])->name('paid-services');
        Route::get('paid-products/{id}', [accountsController::class, 'productView'])->name('paid-products');
        Route::get('back', [paymentController::class, 'back'])->name('back');
        Route::post('service-payment', [paymentController::class, 'process'])->name('service-payment');
        Route::post('complete-payment', [paymentController::class, 'payment'])->name('complete-payment');
        // AJAX payment (no sessions)
        Route::get('ajax/unpaid-items/{user}', [paymentController::class, 'ajaxUnpaid'])->name('ajax-unpaid-items');
        Route::post('ajax/pay', [paymentController::class, 'ajaxPay'])->name('ajax-pay');
        Route::post('product-payment', [ProductAccountController::class, 'process'])->name('product-payment');
        Route::get('listSalesService/{id}', [ServiceController::class, 'listSalesService'])->name('listSalesService');
        Route::get('live-search-services', [ServiceController::class, 'liveSearchServices'])->name('live-search-services');
    });

    Route::group(['middleware' => ['auth']], function () {
        // Creating and Listing Permissions
        Route::resource('services-category', ServiceCategoryController::class);
        Route::get('services-category-list', [ServiceCategoryController::class, 'listServiceCategories'])->name('services-category-list');
    });

    Route::group(['middleware' => ['auth']], function () {
        // Creating and Listing patient forms
        Route::resource('patient-form', PatientProfileController::class);
        Route::get('patient-form-list/{patient_id}', [PatientProfileController::class, 'listPatientForm'])->name('patient-form-list');
    });

    Route::group(['middleware' => ['auth']], function () {
        // Creating and Listing Permissions
        Route::resource('stocks', StockController::class);
        Route::get('stock-list', [StockController::class, 'listStock'])->name('stock-list');
    });

    // nursig note types routes
    Route::group(['middleware' => ['auth']], function () {
        Route::resource('nursing-note-types', NursingNoteTypeController::class);
        Route::resource('nursing-note', NursingNoteController::class);
        Route::post('nursing-note/new', [NursingNoteController::class, 'new_note'])->name('nursing-note.new');
    });

    Route::group(['middleware' => ['auth']], function () {
        // Creating and Listing Permissions (register `create` before `{store}` show route)
        Route::resource('stores', StoreController::class)->only(['create', 'store', 'update', 'destroy'])->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|PHARMACIST');
        Route::resource('stores', StoreController::class)->only(['index', 'show', 'edit']);
        Route::get('store-list', [StoreController::class, 'listStores'])->name('store-list');
    });

    // Supplier routes
    Route::group(['middleware' => ['auth']], function () {
        // Supplier Reports & `create` must precede `{supplier}` show route
        Route::prefix('suppliers/reports')->name('suppliers.reports.')->group(function () {
            Route::get('/', [\App\Http\Controllers\SupplierController::class, 'reports'])->name('index');
            Route::get('/performance', [\App\Http\Controllers\SupplierController::class, 'performanceReport'])->name('performance');
            Route::get('/batches', [\App\Http\Controllers\SupplierController::class, 'batchesReport'])->name('batches');
        });
        Route::resource('suppliers', \App\Http\Controllers\SupplierController::class)->only(['create', 'store', 'update', 'destroy'])->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|ACCOUNTS');
        Route::resource('suppliers', \App\Http\Controllers\SupplierController::class)->only(['index', 'show', 'edit']);
        Route::get('supplier-list', [\App\Http\Controllers\SupplierController::class, 'listSuppliers'])->name('suppliers.list');
        Route::get('suppliers-search', [\App\Http\Controllers\SupplierController::class, 'search'])->name('suppliers.search');
        Route::get('suppliers-export', [\App\Http\Controllers\SupplierController::class, 'export'])->name('suppliers.export');
    });

    Route::group(['middleware' => ['auth']], function () {
        // Creating and Listing Permissions
        Route::resource('stores-stokes', StoreStockController::class);
        Route::resource('move-stock', MoveStockController::class);
        Route::get('store-stock-list', [StoreStockController::class, 'listStoreStock'])->name('store-stock-list');

        Route::get('listStoresProducts/{id}', [StoreStockController::class, 'listStoresProducts'])->name('listStoresProducts');
        Route::get('listProductslocations/{id}', [StoreStockController::class, 'listProductslocations'])->name('listProductslocations');
    });

    Route::group(['middleware' => ['auth']], function () {
        // Creating and Listing Permissions
        Route::resource('prices', PriceController::class);
        Route::get('price-list', [PriceController::class, 'listPrice'])->name('price-list');
        Route::get('product-tariffs/{id}', [PriceController::class, 'tariffView'])->name('product-tariffs.view');
    });

    Route::group(['middleware' => ['auth']], function () {
        // Creating and Listing Permissions
        Route::resource('service-prices', ServicePriceController::class);
        Route::get('service-price-list', [ServicePriceController::class, 'listServicePrice'])->name('service-price-list');
        Route::get('service-tariffs/{id}', [ServicePriceController::class, 'tariffView'])->name('service-tariffs.view');
    });

    Route::group(['middleware' => ['auth']], function () {
        Route::post('tariff-update', [TariffController::class, 'update'])->name('tariff.update');
    });

    Route::group(['middleware' => ['auth']], function () {
        // Creating and Listing Permissions
        Route::resource('product-or-service-request', ProductOrServiceRequestController::class);
        Route::get('product-services-requesters-list/{patient_user_id?}', [ProductOrServiceRequestController::class, 'productOrServicesRequestersList'])->name('product-services-requesters-list');
        Route::get('admission-requests-list', [AdmissionRequestController::class, 'admissionRequests'])->name('admission-requests-list');
        Route::get('my-admission-requests-list', [AdmissionRequestController::class, 'myAdmissionRequests'])->name('my-admission-requests-list');
        Route::get('patient-admission-requests-list/{patient_id}', [AdmissionRequestController::class, 'patientAdmissionRequests'])->name('patient-admission-requests-list');
        Route::resource('admission-requests', AdmissionRequestController::class);
    });

    // HMO Workbench (must come before hmo resource routes to avoid route conflict)
    Route::group(['middleware' => ['auth', 'role:SUPERADMIN|ADMIN|HMO Executive']], function () {
        Route::get('hmo/workbench', [HmoWorkbenchController::class, 'index'])->name('hmo.workbench');
        Route::get('hmo/requests', [HmoWorkbenchController::class, 'getRequests'])->name('hmo.requests');
        Route::get('hmo/requests/{id}', [HmoWorkbenchController::class, 'show'])->name('hmo.requests.show');
        Route::post('hmo/requests/{id}/approve', [HmoWorkbenchController::class, 'approveRequest'])->name('hmo.requests.approve');
        Route::post('hmo/requests/{id}/reject', [HmoWorkbenchController::class, 'rejectRequest'])->name('hmo.requests.reject');
        Route::post('hmo/requests/{id}/reverse', [HmoWorkbenchController::class, 'reverseApproval'])->name('hmo.requests.reverse');
        Route::post('hmo/requests/{id}/reapprove', [HmoWorkbenchController::class, 'reapproveRequest'])->name('hmo.requests.reapprove');
        Route::get('hmo/requests/{id}/tariff-details', [HmoWorkbenchController::class, 'getTariffDetails'])->name('hmo.requests.tariff-details');
        Route::post('hmo/requests/{id}/update-tariff', [HmoWorkbenchController::class, 'updateTariffInline'])->name('hmo.requests.update-tariff');
        Route::post('hmo/batch-approve', [HmoWorkbenchController::class, 'batchApprove'])->name('hmo.batch-approve');
        Route::post('hmo/batch-reject', [HmoWorkbenchController::class, 'batchReject'])->name('hmo.batch-reject');
        Route::get('hmo/queue-counts', [HmoWorkbenchController::class, 'getQueueCounts'])->name('hmo.queue-counts');
        Route::get('hmo/financial-summary', [HmoWorkbenchController::class, 'getFinancialSummary'])->name('hmo.financial-summary');
        Route::get('hmo/export-claims', [HmoWorkbenchController::class, 'exportClaimsReport'])->name('hmo.export-claims');
        Route::get('hmo/patient/{patientId}/history', [HmoWorkbenchController::class, 'getPatientHistory'])->name('hmo.patient.history');
        Route::get('hmo/patient/{patientId}/vitals', [HmoWorkbenchController::class, 'getPatientVitals'])->name('hmo.patient.vitals');
        Route::get('hmo/patient/{patientId}/notes', [HmoWorkbenchController::class, 'getPatientNotes'])->name('hmo.patient.notes');
        Route::get('hmo/patient/{patientId}/medications', [HmoWorkbenchController::class, 'getPatientMedications'])->name('hmo.patient.medications');
        Route::get('hmo/patient/{patientId}/allergies', [HmoWorkbenchController::class, 'getPatientAllergies'])->name('hmo.patient.allergies');
        Route::get('hmo/patient/{patientId}/pending-requests', [HmoWorkbenchController::class, 'getPatientPendingRequests'])->name('hmo.patient.pending-requests');
        Route::post('hmo/group-approve', [HmoWorkbenchController::class, 'groupApprove'])->name('hmo.group-approve');
        Route::post('hmo/group-reject', [HmoWorkbenchController::class, 'groupReject'])->name('hmo.group-reject');
        Route::post('hmo/requests/{id}/submit-auth-code', [HmoWorkbenchController::class, 'submitAuthCode'])->name('hmo.submit-auth-code');
        Route::post('hmo/requests/batch-submit-auth-code', [HmoWorkbenchController::class, 'batchSubmitAuthCode'])->name('hmo.batch-submit-auth-code');
        Route::post('hmo/patient/{patient}/update-hmo', [HmoWorkbenchController::class, 'updatePatientHmo'])->name('hmo.update-patient-hmo');
        Route::get('hmo/patient/{patientId}/all-requests', [HmoWorkbenchController::class, 'getPatientAllRequests'])->name('hmo.patient.all-requests');

        // HMO Reports
        Route::get('hmo/reports', [HmoReportsController::class, 'index'])->name('hmo.reports');
        Route::get('hmo/reports/claims', [HmoReportsController::class, 'getClaimsReport'])->name('hmo.reports.claims');
        Route::get('hmo/reports/outstanding', [HmoReportsController::class, 'getOutstandingReport'])->name('hmo.reports.outstanding');
        Route::get('hmo/reports/patient/{patientId}', [HmoReportsController::class, 'getPatientReport'])->name('hmo.reports.patient');
        Route::get('hmo/reports/patient/{patientId}/print', [HmoReportsController::class, 'getPatientPrintData'])->name('hmo.reports.patient.print');
        Route::get('hmo/reports/monthly', [HmoReportsController::class, 'getMonthlySummary'])->name('hmo.reports.monthly');
        Route::get('hmo/reports/utilization', [HmoReportsController::class, 'getUtilizationReport'])->name('hmo.reports.utilization');
        Route::get('hmo/reports/auth-codes', [HmoReportsController::class, 'getAuthCodeReport'])->name('hmo.reports.auth-codes');
        Route::get('hmo/reports/remittances', [HmoReportsController::class, 'getRemittances'])->name('hmo.reports.remittances');
        Route::post('hmo/reports/remittances', [HmoReportsController::class, 'storeRemittance'])->name('hmo.reports.remittances.store');
        Route::get('hmo/reports/remittances/{id}', [HmoReportsController::class, 'showRemittance'])->name('hmo.reports.remittances.show');
        Route::put('hmo/reports/remittances/{id}', [HmoReportsController::class, 'updateRemittance'])->name('hmo.reports.remittances.update');
        Route::delete('hmo/reports/remittances/{id}', [HmoReportsController::class, 'deleteRemittance'])->name('hmo.reports.remittances.delete');
        Route::post('hmo/reports/mark-submitted', [HmoReportsController::class, 'markAsSubmitted'])->name('hmo.reports.mark-submitted');
        Route::post('hmo/reports/link-claims', [HmoReportsController::class, 'linkClaimsToRemittance'])->name('hmo.reports.link-claims');
        Route::get('hmo/reports/print-data', [HmoReportsController::class, 'getPrintData'])->name('hmo.reports.print-data');
        Route::get('hmo/reports/export-excel', [HmoReportsController::class, 'exportExcel'])->name('hmo.reports.export-excel');
        Route::get('hmo/reports/export-pdf', [HmoReportsController::class, 'exportPdf'])->name('hmo.reports.export-pdf');
        Route::get('hmo/reports/search-patients', [HmoReportsController::class, 'searchPatients'])->name('hmo.reports.search-patients');
    });

    // HMO Tariff Management
    Route::group(['middleware' => ['auth', 'role:SUPERADMIN|ADMIN|PHARMACIST|STORE']], function () {
        Route::get('admin/hmo-tariffs', [TariffManagementController::class, 'index'])->name('hmo-tariffs.index');
        Route::get('admin/hmo-tariffs/data', [TariffManagementController::class, 'getTariffs'])->name('hmo-tariffs.data');
        Route::get('admin/hmo-tariffs/load-view', [TariffManagementController::class, 'loadView'])->name('hmo-tariffs.load-view');
        Route::post('admin/hmo-tariffs/bulk-update', [TariffManagementController::class, 'bulkUpdate'])->name('hmo-tariffs.bulk-update');
        Route::get('admin/hmo-tariffs/export/csv', [TariffManagementController::class, 'exportCsv'])->name('hmo-tariffs.export');
        Route::get('admin/hmo-tariffs/export/excel', [TariffManagementController::class, 'exportExcel'])->name('hmo-tariffs.export-excel');
        Route::post('admin/hmo-tariffs/import/csv', [TariffManagementController::class, 'importCsv'])->name('hmo-tariffs.import');
        Route::post('admin/hmo-tariffs/import/excel', [TariffManagementController::class, 'importExcel'])->name('hmo-tariffs.import-excel');
        Route::post('admin/hmo-tariffs/import/preview', [TariffManagementController::class, 'importPreview'])->name('hmo-tariffs.import-preview');
        Route::post('admin/hmo-tariffs/normalize', [TariffManagementController::class, 'normalizeScheme'])->name('hmo-tariffs.normalize');
        Route::get('admin/hmo-tariffs/scheme-hmos/{id}', [TariffManagementController::class, 'getSchemeHmos'])->name('hmo-tariffs.scheme-hmos');
        Route::post('admin/hmo-tariffs', [TariffManagementController::class, 'store'])->name('hmo-tariffs.store');
        Route::get('admin/hmo-tariffs/overrides/item-price', [TariffManagementController::class, 'getItemPrice'])->name('hmo-tariffs.overrides.item-price');

        Route::get('admin/hmo-tariffs/overrides', [TariffManagementController::class, 'overridesView'])->name('hmo-tariffs.overrides');

        Route::get('admin/hmo-tariffs/overrides/data', [TariffManagementController::class, 'getOverrides'])->name('hmo-tariffs.overrides.data');
        Route::post('admin/hmo-tariffs/overrides', [TariffManagementController::class, 'storeOverride'])->name('hmo-tariffs.overrides.store');
        Route::delete('admin/hmo-tariffs/overrides/{id}', [TariffManagementController::class, 'deleteOverride'])->name('hmo-tariffs.overrides.destroy');

        Route::get('admin/hmo-tariffs/{id}', [TariffManagementController::class, 'show'])->name('hmo-tariffs.show');
        Route::put('admin/hmo-tariffs/{id}', [TariffManagementController::class, 'update'])->name('hmo-tariffs.update');
        Route::delete('admin/hmo-tariffs/{id}', [TariffManagementController::class, 'destroy'])->name('hmo-tariffs.destroy');
    });

    // Database Backup Management
    Route::group(['middleware' => ['auth', 'role:SUPERADMIN|ADMIN']], function () {
        Route::get('admin/backups', [\App\Http\Controllers\Admin\BackupController::class, 'index'])->name('backups.index');
        Route::get('admin/backups/list', [\App\Http\Controllers\Admin\BackupController::class, 'listBackups'])->name('backups.list');
        Route::post('admin/backups/create', [\App\Http\Controllers\Admin\BackupController::class, 'createBackup'])->name('backups.create');
        Route::get('admin/backups/drives', [\App\Http\Controllers\Admin\BackupController::class, 'listDrives'])->name('backups.drives');
        Route::get('admin/backups/external', [\App\Http\Controllers\Admin\BackupController::class, 'listExternalBackups'])->name('backups.external');
        Route::post('admin/backups/restore', [\App\Http\Controllers\Admin\BackupController::class, 'restore'])->name('backups.restore');
        Route::post('admin/backups/restore-external', [\App\Http\Controllers\Admin\BackupController::class, 'restoreExternal'])->name('backups.restore-external');
        Route::delete('admin/backups/{filename}', [\App\Http\Controllers\Admin\BackupController::class, 'delete'])->name('backups.delete');
        Route::get('admin/backups/download/{filename}', [\App\Http\Controllers\Admin\BackupController::class, 'download'])->name('backups.download');

        // Slow Query Monitor
        Route::get('admin/slow-queries', [\App\Http\Controllers\Admin\SlowQueryController::class, 'index'])->name('admin.slow_queries.index');
        Route::post('admin/slow-queries/setup', [\App\Http\Controllers\Admin\SlowQueryController::class, 'setup'])->name('admin.slow_queries.setup');
        Route::post('admin/slow-queries/refresh', [\App\Http\Controllers\Admin\SlowQueryController::class, 'refresh'])->name('admin.slow_queries.refresh');
    });

    Route::group(['middleware' => ['auth']], function () {
        // Creating and Listing Permissions
        Route::resource('hmo', HmoController::class);
        Route::get('hmoList', [HmoController::class, 'listHmo'])->name('hmoList');
        Route::post('hmo/{hmo}/toggle-status', [HmoController::class, 'toggleStatus'])->name('hmo.toggle-status');
    });

    Route::group(['middleware' => ['auth']], function () {
        // Creating and Listing Permissions
        Route::resource('vitals', VitalSignController::class);
        Route::get('patientVitalsQueue/{patient_id}', [VitalSignController::class, 'patientVitals'])->name('patient-vitals');
        Route::get('patientVitalsQueue', [VitalSignController::class, 'patientVitalsQueue'])->name('patientVitalsQueue');
        Route::get('patientVitalsHistoryQueue', [VitalSignController::class, 'patientVitalsHistoryQueue'])->name('patientVitalsHistoryQueue');
        Route::get('allPatientVitals/{patient_id}', [VitalSignController::class, 'allPatientVitals'])->name('allPatientVitals');
    });

    Route::group(['middleware' => ['auth']], function () {
        // Creating and Listing Permissions
        Route::get('merged-list/{id}', [App\Http\Controllers\Account\accountsController::class, 'mergedList']);
    });

    Route::group(['middleware' => ['auth']], function () {
        // Creating and Listing Permissions
        Route::get('transactions', [App\Http\Controllers\Account\paymentController::class, 'transactions'])->name('transactions');
        Route::get('my-transactions', [App\Http\Controllers\Account\paymentController::class, 'myTransactions'])->name('my-transactions');
    });
});

Auth::routes();

// Staff app → web hand-off (one-time code from POST /api/mobile/staff/web-handoff)
Route::get('/auth/handoff', [\App\Http\Controllers\Auth\WebHandoffController::class, 'redeem'])->middleware('throttle:30,1')->name('auth.handoff');
Route::post('/login/locum-pass', [\App\Http\Controllers\Auth\LocumPassAuthController::class, 'loginWithPass'])->name('login.locum-pass');

// Global Navigation Search
Route::middleware(['auth'])->group(function () {
    Route::get('/search', [App\Http\Controllers\RouteSearchController::class, 'index'])->name('search.index');
    Route::get('/search/api', [App\Http\Controllers\RouteSearchController::class, 'search'])->name('search.api');
});

Route::get('/home', [App\Http\Controllers\HomeController::class, 'index'])->name('home');
// routes/web.php
Route::get('/api/chart/clinic-appointments', [App\Http\Controllers\HomeController::class, 'fetchClinicAppointments'])->name('api.clinic.appointments');
Route::prefix('api/chart/clinic')->group(function () {
    Route::get('/timeline', [App\Http\Controllers\HomeController::class, 'chartAppointmentsOverTime'])->name('api.chart.clinic.timeline');
    Route::get('/by', [App\Http\Controllers\HomeController::class, 'chartAppointmentsByClinic'])->name('api.chart.clinic.by');
    Route::get('/services', [App\Http\Controllers\HomeController::class, 'chartTopClinicServices'])->name('api.chart.clinic.services');
    Route::get('/status', [App\Http\Controllers\HomeController::class, 'chartQueueStatus'])->name('api.chart.clinic.status');
});

// Dashboard stats API
Route::get('/dashboard/receptionist-stats', [App\Http\Controllers\HomeController::class, 'dashboardStats'])->name('dashboard.receptionist-stats');
Route::get('/dashboard/biller-stats', [App\Http\Controllers\HomeController::class, 'billerStats'])->name('dashboard.biller-stats');
Route::get('/dashboard/admin-stats', [App\Http\Controllers\HomeController::class, 'adminStats'])->name('dashboard.admin-stats');
Route::get('/dashboard/pharmacy-stats', [App\Http\Controllers\HomeController::class, 'pharmacyStats'])->name('dashboard.pharmacy-stats');
Route::get('/dashboard/nursing-stats', [App\Http\Controllers\HomeController::class, 'nursingStats'])->name('dashboard.nursing-stats');
Route::get('/dashboard/lab-stats', [App\Http\Controllers\HomeController::class, 'labStats'])->name('dashboard.lab-stats');
Route::get('/dashboard/doctor-stats', [App\Http\Controllers\HomeController::class, 'doctorStats'])->name('dashboard.doctor-stats');
Route::get('/dashboard/hmo-stats', [App\Http\Controllers\HomeController::class, 'hmoStats'])->name('dashboard.hmo-stats');

// Dashboard charts API
Route::get('/dashboard/chart/revenue', [App\Http\Controllers\HomeController::class, 'chartRevenueOverTime'])->name('dashboard.chart.revenue');
Route::get('/dashboard/chart/registrations', [App\Http\Controllers\HomeController::class, 'chartPatientRegistrations'])->name('dashboard.chart.registrations');

// Enhanced dashboard data API (queues, insights, charts, activity)
Route::prefix('dashboard/data')->group(function () {
    Route::get('/cockpit-summary', [App\Http\Controllers\DashboardDataController::class, 'cockpitSummary'])->name('dashboard.data.cockpit-summary');
    Route::get('/reception', [App\Http\Controllers\DashboardDataController::class, 'receptionData'])->name('dashboard.data.reception');
    Route::get('/billing', [App\Http\Controllers\DashboardDataController::class, 'billingData'])->name('dashboard.data.billing');
    Route::get('/pharmacy', [App\Http\Controllers\DashboardDataController::class, 'pharmacyData'])->name('dashboard.data.pharmacy');
    Route::get('/store', [App\Http\Controllers\DashboardDataController::class, 'storeData'])->name('dashboard.data.store');
    Route::get('/maternity', [App\Http\Controllers\DashboardDataController::class, 'maternityData'])->name('dashboard.data.maternity');
    Route::get('/morgue', [App\Http\Controllers\DashboardDataController::class, 'morgueData'])->name('dashboard.data.morgue');
    Route::get('/ess', [App\Http\Controllers\DashboardDataController::class, 'essData'])->name('dashboard.data.ess');
    Route::get('/child-health', [App\Http\Controllers\DashboardDataController::class, 'childHealthData'])->name('dashboard.data.child_health');
    Route::get('/hr', [App\Http\Controllers\DashboardDataController::class, 'hrData'])->name('dashboard.data.hr');
    Route::get('/theatre', [App\Http\Controllers\DashboardDataController::class, 'theatreData'])->name('dashboard.data.theatre');
    Route::get('/nursing', [App\Http\Controllers\DashboardDataController::class, 'nursingData'])->name('dashboard.data.nursing');
    Route::get('/lab', [App\Http\Controllers\DashboardDataController::class, 'labData'])->name('dashboard.data.lab');
    Route::get('/imaging', [App\Http\Controllers\DashboardDataController::class, 'imagingData'])->name('dashboard.data.imaging');
    Route::get('/doctor', [App\Http\Controllers\DashboardDataController::class, 'doctorData'])->name('dashboard.data.doctor');
    Route::get('/hmo', [App\Http\Controllers\DashboardDataController::class, 'hmoData'])->name('dashboard.data.hmo');
    Route::get('/accounts', [App\Http\Controllers\DashboardDataController::class, 'accountsData'])->name('dashboard.data.accounts');
    Route::get('/audit-log', [App\Http\Controllers\DashboardDataController::class, 'auditLog'])->name('dashboard.data.audit-log');
    Route::get('/audit', [App\Http\Controllers\DashboardDataController::class, 'auditData'])->name('dashboard.data.audit');
});

Route::get('/accounts', [App\Http\Controllers\Account\accountsController::class, 'index']);

Route::group(['prefix' => 'doctor', 'middleware' => ['auth']], function () {
    Route::get('/home', [DoctorDashboardController::class, 'index'])->name('doctor.dashboard');

    Route::get('/consultations', [DoctorConsultationsController::class, 'index'])->name('doctor.consultations');
});
Route::group(['prefix' => 'chat', 'middleware' => ['auth']], function () {
    Route::get('/', [ChatController::class, 'index'])->name('chat.index');
    Route::get('/conversations', [ChatController::class, 'getConversations'])->name('chat.conversations');
    Route::get('/messages/{conversationId}', [ChatController::class, 'getMessages'])->name('chat.messages');
    Route::post('/mark-read/{conversationId}', [ChatController::class, 'markAsRead'])->name('chat.mark-read');
    Route::get('/check-unread', [ChatController::class, 'checkUnread'])->name('chat.check-unread');
    Route::post('/send', [ChatController::class, 'sendMessage'])->name('chat.send');
    Route::post('/create', [ChatController::class, 'createConversation'])->name('chat.create');
    Route::get('/search-users', [ChatController::class, 'searchUsers'])->name('chat.search-users');
    Route::get('/search-messages/{conversationId}', [ChatController::class, 'searchMessagesInConversation'])->name('chat.search-messages');
    Route::delete('/message/{messageId}', [ChatController::class, 'deleteMessage'])->name('chat.delete-message');
    Route::post('/archive/{conversationId}', [ChatController::class, 'archiveConversation'])->name('chat.archive');
    Route::post('/unarchive/{conversationId}', [ChatController::class, 'unarchiveConversation'])->name('chat.unarchive');
});

Route::get('my-profile', [StaffController::class, 'my_profile'])->name('my-profile');
Route::post('update-my-profile', [StaffController::class, 'update_my_profile'])->name('update-my-profile');

// Nurse Chart routes
require __DIR__ . '/nurse_chart.php';

// Reception Workbench routes
require __DIR__ . '/reception_workbench.php';

// Surgery Workbench routes
require __DIR__ . '/surgery_workbench.php';

// Appointment & Scheduling routes
require __DIR__ . '/appointments.php';

// Specialist Referral routes
require __DIR__ . '/referrals.php';

// Emergency Intake routes
require __DIR__ . '/emergency_intake.php';

// Inventory Management routes (PO, Requisitions, Store Workbench)
require __DIR__ . '/inventory.php';

// Morgue Management routes
Route::middleware(['auth'])->prefix('morgue')->name('morgue.')->group(function () {
    Route::get('/workbench', [MorgueController::class, 'index'])->name('workbench');
    Route::get('/queue', [MorgueController::class, 'getQueue'])->name('queue');
    Route::post('/admit', [MorgueController::class, 'admit'])->name('admit');
    Route::post('/add-service', [MorgueController::class, 'addService'])->name('add-service');
    Route::post('/release', [MorgueController::class, 'release'])->name('release');
    Route::get('/services', [MorgueController::class, 'getServices'])->name('services');
    Route::get('/reports', [MorgueController::class, 'getReports'])->name('reports');
    Route::get('/patient/{admissionId}/bill', [MorgueController::class, 'getPatientBill'])->name('patient.bill');
});

// Clinical Reports routes
Route::middleware(['auth'])->prefix('clinical-reports')->name('clinical-reports.')->group(function () {
    Route::get('/stats', [\App\Http\Controllers\ClinicalReportsController::class, 'getClinicalStats'])->name('stats');
    Route::get('/search-diagnosis', [\App\Http\Controllers\ClinicalReportsController::class, 'searchDiagnosis'])->name('search-diagnosis');
    Route::get('/encounter-details/{id}', [\App\Http\Controllers\ClinicalReportsController::class, 'getEncounterDrillDown'])->name('encounter-details');
    Route::get('/drill-down', [\App\Http\Controllers\ClinicalReportsController::class, 'getDrillDownDetails'])->name('drill-down');
    Route::get('/export', [\App\Http\Controllers\ClinicalReportsController::class, 'export'])->name('export');
    Route::get('/unit-visits', [\App\Http\Controllers\ClinicalReportsController::class, 'getUnitVisits'])->name('unit-visits');
    Route::get('/hmo-trends', [\App\Http\Controllers\ClinicalReportsController::class, 'getHmoTrends'])->name('hmo-trends');
    Route::get('/maternity', [\App\Http\Controllers\ClinicalReportsController::class, 'getMaternityReport'])->name('maternity');
    Route::get('/referrals', [\App\Http\Controllers\ClinicalReportsController::class, 'getReferrals'])->name('referrals');
    Route::get('/vaccinations', [\App\Http\Controllers\ClinicalReportsController::class, 'getVaccinations'])->name('vaccinations');
    Route::get('/occupancy', [\App\Http\Controllers\ClinicalReportsController::class, 'getOccupancy'])->name('occupancy');
    Route::get('/dns-report', [\App\Http\Controllers\ClinicalReportsController::class, 'getDnsReport'])->name('dns-report');
    Route::get('/dns-drill-down', [\App\Http\Controllers\ClinicalReportsController::class, 'getDnsDrillDown'])->name('dns-drill-down');
    Route::get('/dns-print', [\App\Http\Controllers\ClinicalReportsController::class, 'printDnsReport'])->name('dns-print');
});

// Internal Audit Workbench routes
Route::middleware(['auth'])->prefix('audit-workbench')->name('audit.')->group(function () {
    Route::get('/', [\App\Http\Controllers\AuditWorkbenchController::class, 'index'])->name('workbench');
    Route::post('/settle-bills', [\App\Http\Controllers\AuditWorkbenchController::class, 'settleBills'])->name('settle-bills');
    Route::get('/settlement-breakdown/{payment_id}', [\App\Http\Controllers\AuditWorkbenchController::class, 'settlementBreakdown'])->name('settlement-breakdown');
    Route::post('/stamps', [\App\Http\Controllers\AuditWorkbenchController::class, 'stampPeriod'])->name('stamps.approve');
    Route::get('/stamps/history', [\App\Http\Controllers\AuditWorkbenchController::class, 'stampHistory'])->name('stamps.history');
    Route::post('/staff-bills/{id}/approve', [\App\Http\Controllers\AuditWorkbenchController::class, 'approveStaffBill'])->name('staff-bills.approve');
    Route::post('/physical-stock/save', [\App\Http\Controllers\AuditWorkbenchController::class, 'savePhysicalCount'])->name('physical-stock.save');
    Route::get('/reports/{responsibility_key}', [\App\Http\Controllers\AuditWorkbenchController::class, 'showReport'])->name('reports.show');
    Route::get('/reports/{responsibility_key}/print', [\App\Http\Controllers\AuditWorkbenchController::class, 'printReport'])->name('reports.print');
    // Redesigned Audit Modules
    Route::get('/receivables-debtors', [\App\Http\Controllers\AuditWorkbenchController::class, 'receivablesDebtorsAudit'])->name('receivables-debtors');
    Route::match(['get', 'post'], '/data/receivables-debtors/{tab}', [\App\Http\Controllers\AuditWorkbenchController::class, 'receivablesDebtorsData'])->name('receivables-debtors.data');

    Route::get('/cashbook-accounting', [\App\Http\Controllers\AuditWorkbenchController::class, 'cashbookAccountingAudit'])->name('cashbook-accounting');
    Route::match(['get', 'post'], '/data/cashbook-accounting/{tab}', [\App\Http\Controllers\AuditWorkbenchController::class, 'cashbookAccountingData'])->name('cashbook-accounting.data');
    Route::get('/data/cashbook-stories/{story}', [\App\Http\Controllers\AuditWorkbenchController::class, 'cashbookStoryData'])->name('cashbook-stories.data');
    Route::get('/data/receivables-stories/{story}', [\App\Http\Controllers\AuditWorkbenchController::class, 'receivablesStoryData'])->name('receivables-stories.data');
    Route::get('/data/story-details/{zone}/{story}', [\App\Http\Controllers\AuditWorkbenchController::class, 'storyRowDetails'])->name('story-details.data');

    // Zone Story Data Endpoints (Pages 5–10)
    Route::get('/data/main-store-stories/{story}', [\App\Http\Controllers\AuditWorkbenchController::class, 'mainStoreStoryData'])->name('main-store-stories.data');
    Route::get('/data/ward-dept-stories/{story}', [\App\Http\Controllers\AuditWorkbenchController::class, 'wardDeptStoryData'])->name('ward-dept-stories.data');
    Route::get('/data/store-utilization-stories/{story}', [\App\Http\Controllers\AuditWorkbenchController::class, 'storeUtilizationStoryData'])->name('store-utilization-stories.data');
    Route::get('/data/hmo-nhis-stories/{story}', [\App\Http\Controllers\AuditWorkbenchController::class, 'hmoNhisStoryData'])->name('hmo-nhis-stories.data');
    Route::get('/data/service-registers-stories/{story}', [\App\Http\Controllers\AuditWorkbenchController::class, 'serviceRegistersStoryData'])->name('service-registers-stories.data');
    Route::get('/data/pharmacy-mortuary-stories/{story}', [\App\Http\Controllers\AuditWorkbenchController::class, 'pharmacyMortuaryStoryData'])->name('pharmacy-mortuary-stories.data');
    Route::get('/data/consultations-clinics-stories/{story}', [\App\Http\Controllers\AuditWorkbenchController::class, 'consultationsClinicsStoryData'])->name('consultations-clinics-stories.data');
    Route::get('/data/admissions-discharges-stories/{story}', [\App\Http\Controllers\AuditWorkbenchController::class, 'admissionsDischargesStoryData'])->name('admissions-discharges-stories.data');

    Route::get('/consultations-clinics', [\App\Http\Controllers\AuditWorkbenchController::class, 'consultationsClinicsAudit'])->name('consultations-clinics');
    Route::match(['get', 'post'], '/data/consultations-clinics/{tab}', [\App\Http\Controllers\AuditWorkbenchController::class, 'consultationsClinicsData'])->name('consultations-clinics.data');

    Route::get('/admissions-discharges', [\App\Http\Controllers\AuditWorkbenchController::class, 'admissionsDischargesAudit'])->name('admissions-discharges');
    Route::match(['get', 'post'], '/data/admissions-discharges/{tab}', [\App\Http\Controllers\AuditWorkbenchController::class, 'admissionsDischargesData'])->name('admissions-discharges.data');

    Route::get('/main-store-stock', [\App\Http\Controllers\AuditWorkbenchController::class, 'mainStoreStockAudit'])->name('main-store-stock');
    Route::match(['get', 'post'], '/data/main-store-stock/{tab}', [\App\Http\Controllers\AuditWorkbenchController::class, 'mainStoreStockData'])->name('main-store-stock.data');

    Route::get('/ward-dept-stores', [\App\Http\Controllers\AuditWorkbenchController::class, 'wardDeptStoresAudit'])->name('ward-dept-stores');
    Route::match(['get', 'post'], '/data/ward-dept-stores/{tab}', [\App\Http\Controllers\AuditWorkbenchController::class, 'wardDeptStoresData'])->name('ward-dept-stores.data');

    Route::get('/store-utilization-revenue', [\App\Http\Controllers\AuditWorkbenchController::class, 'storeUtilizationRevenueAudit'])->name('store-utilization-revenue');
    Route::match(['get', 'post'], '/data/store-utilization-revenue/{tab}', [\App\Http\Controllers\AuditWorkbenchController::class, 'storeUtilizationRevenueData'])->name('store-utilization-revenue.data');

    Route::get('/hmo-nhis-audit', [\App\Http\Controllers\AuditWorkbenchController::class, 'hmoNhisAudit'])->name('hmo-nhis-audit');
    Route::match(['get', 'post'], '/data/hmo-nhis/{tab}', [\App\Http\Controllers\AuditWorkbenchController::class, 'hmoNhisData'])->name('hmo-nhis.data');

    Route::get('/service-registers-billing', [\App\Http\Controllers\AuditWorkbenchController::class, 'serviceRegistersBillingAudit'])->name('service-registers-billing');
    Route::match(['get', 'post'], '/data/service-registers-billing/{tab}', [\App\Http\Controllers\AuditWorkbenchController::class, 'serviceRegistersBillingData'])->name('service-registers-billing.data');

    Route::get('/pharmacy-mortuary', [\App\Http\Controllers\AuditWorkbenchController::class, 'pharmacyMortuaryAudit'])->name('pharmacy-mortuary');
    Route::match(['get', 'post'], '/data/pharmacy-mortuary/{tab}', [\App\Http\Controllers\AuditWorkbenchController::class, 'pharmacyMortuaryData'])->name('pharmacy-mortuary.data');

    // Unified Query Dashboard
    Route::get('/queries-dashboard', [\App\Http\Controllers\AuditWorkbenchController::class, 'queriesDashboard'])->name('queries-dashboard');
    Route::match(['get', 'post'], '/data/queries-dashboard/{tab}', [\App\Http\Controllers\AuditWorkbenchController::class, 'queriesDashboardData'])->name('queries-dashboard.data');
    Route::get('/data/query-details/{id}', [\App\Http\Controllers\AuditWorkbenchController::class, 'getQueryDetails'])->name('query-details.data');

    // Audit actions
    // Audit Mark Polymorphic Endpoints
    Route::post('/audit/mark/stamp', [\App\Http\Controllers\AuditMarkController::class, 'stamp'])->name('mark.stamp');
    Route::post('/audit/mark/raise-query', [\App\Http\Controllers\AuditMarkController::class, 'raiseQuery'])->name('mark.raise-query');
    Route::post('/audit/mark/resolve-query', [\App\Http\Controllers\AuditMarkController::class, 'resolveQuery'])->name('mark.resolve-query');
    Route::post('/audit/mark/bulk-stamp', [\App\Http\Controllers\AuditMarkController::class, 'bulkStamp'])->name('mark.bulk-stamp');

    // Legacy Audit Endpoints to be deprecated or re-routed
    Route::post('/audit-workbench/mark-audited', [AuditWorkbenchController::class, 'markAudited'])->name('audit.mark-audited');
    Route::post('/raise-query', [\App\Http\Controllers\AuditWorkbenchController::class, 'raiseQuery'])->name('raise-query');
    Route::post('/resolve-query', [\App\Http\Controllers\AuditWorkbenchController::class, 'resolveQuery'])->name('resolve-query');
    Route::get('/audit/mark/timeline', [\App\Http\Controllers\AuditMarkController::class, 'timeline'])->name('mark.timeline');
});

// ============================================================
// Ops Audit Workbench (12 modules)
// ============================================================
Route::middleware(['auth'])->prefix('ops-audit')->name('ops-audit.')->group(function () {
    // Shared AJAX & Summary Reports
    Route::get('/search-entities', [\App\Http\Controllers\OpsAudit\OpsAuditBillingController::class, 'searchEntities'])->name('search-entities');
    Route::get('/details/{type}/{id}', [\App\Http\Controllers\OpsAudit\OpsAuditBillingController::class, 'getRecordDetails'])->name('details');
    Route::get('/shift-service-summary', [\App\Http\Controllers\OpsAudit\OpsAuditBillingController::class, 'shiftServiceSummary'])->name('shift-service-summary');

    // Module 1: Reception
    Route::get('/reception', [\App\Http\Controllers\OpsAudit\OpsAuditReceptionController::class, 'index'])->name('reception');
    Route::match(['get', 'post'], '/reception/data/{tab}', [\App\Http\Controllers\OpsAudit\OpsAuditReceptionController::class, 'data'])->name('reception.data');

    // Module 2: Doctor
    Route::get('/doctor', [\App\Http\Controllers\OpsAudit\OpsAuditDoctorController::class, 'index'])->name('doctor');
    Route::match(['get', 'post'], '/doctor/data/{tab}', [\App\Http\Controllers\OpsAudit\OpsAuditDoctorController::class, 'data'])->name('doctor.data');

    // Module 3: Nursing
    Route::get('/nursing', [\App\Http\Controllers\OpsAudit\OpsAuditNursingController::class, 'index'])->name('nursing');
    Route::match(['get', 'post'], '/nursing/data/{tab}', [\App\Http\Controllers\OpsAudit\OpsAuditNursingController::class, 'data'])->name('nursing.data');

    // Module 4: Pharmacy
    Route::get('/pharmacy', [\App\Http\Controllers\OpsAudit\OpsAuditPharmacyController::class, 'index'])->name('pharmacy');
    Route::match(['get', 'post'], '/pharmacy/data/{tab}', [\App\Http\Controllers\OpsAudit\OpsAuditPharmacyController::class, 'data'])->name('pharmacy.data');

    // Module 5: Lab
    Route::get('/lab', [\App\Http\Controllers\OpsAudit\OpsAuditLabController::class, 'index'])->name('lab');
    Route::match(['get', 'post'], '/lab/data/{tab}', [\App\Http\Controllers\OpsAudit\OpsAuditLabController::class, 'data'])->name('lab.data');

    // Module 6: Imaging
    Route::get('/imaging', [\App\Http\Controllers\OpsAudit\OpsAuditImagingController::class, 'index'])->name('imaging');
    Route::match(['get', 'post'], '/imaging/data/{tab}', [\App\Http\Controllers\OpsAudit\OpsAuditImagingController::class, 'data'])->name('imaging.data');

    // Module 7: Maternity
    Route::get('/maternity', [\App\Http\Controllers\OpsAudit\OpsAuditMaternityController::class, 'index'])->name('maternity');
    Route::match(['get', 'post'], '/maternity/data/{tab}', [\App\Http\Controllers\OpsAudit\OpsAuditMaternityController::class, 'data'])->name('maternity.data');

    // Module 8: Surgery
    Route::get('/surgery', [\App\Http\Controllers\OpsAudit\OpsAuditSurgeryController::class, 'index'])->name('surgery');
    Route::match(['get', 'post'], '/surgery/data/{tab}', [\App\Http\Controllers\OpsAudit\OpsAuditSurgeryController::class, 'data'])->name('surgery.data');

    // Module 9: Morgue
    Route::get('/morgue', [\App\Http\Controllers\OpsAudit\OpsAuditMorgueController::class, 'index'])->name('morgue');
    Route::match(['get', 'post'], '/morgue/data/{tab}', [\App\Http\Controllers\OpsAudit\OpsAuditMorgueController::class, 'data'])->name('morgue.data');

    // Module 10: HMO
    Route::get('/hmo', [\App\Http\Controllers\OpsAudit\OpsAuditHmoController::class, 'index'])->name('hmo');
    Route::match(['get', 'post'], '/hmo/data/{tab}', [\App\Http\Controllers\OpsAudit\OpsAuditHmoController::class, 'data'])->name('hmo.data');

    // Module 11: Billing
    Route::get('/billing', [\App\Http\Controllers\OpsAudit\OpsAuditBillingController::class, 'index'])->name('billing');
    Route::match(['get', 'post'], '/billing/data/{tab}', [\App\Http\Controllers\OpsAudit\OpsAuditBillingController::class, 'data'])->name('billing.data');

    // Module 12: Store
    Route::get('/store', [\App\Http\Controllers\OpsAudit\OpsAuditStoreController::class, 'index'])->name('store');
    Route::match(['get', 'post'], '/store/data/{tab}', [\App\Http\Controllers\OpsAudit\OpsAuditStoreController::class, 'data'])->name('store.data');

    // Module 13: Queries
    Route::get('/queries', [\App\Http\Controllers\OpsAudit\OpsAuditQueryController::class, 'index'])->name('queries');
    Route::match(['get', 'post'], '/queries/data/{tab}', [\App\Http\Controllers\OpsAudit\OpsAuditQueryController::class, 'data'])->name('queries.data');
    Route::get('/queries/details/{id}', [\App\Http\Controllers\OpsAudit\OpsAuditQueryController::class, 'details'])->name('queries.details.data');
});

// Workbench Shared Modals (Hospital Contacts & Price List)
Route::middleware(['auth'])->group(function () {
    // Hospital Contacts
    Route::get('/hospital-contacts', [\App\Http\Controllers\HospitalContactController::class, 'index'])->name('hospital-contacts.index');
    Route::post('/hospital-contacts', [\App\Http\Controllers\HospitalContactController::class, 'store'])->name('hospital-contacts.store');
    Route::get('/hospital-contacts/{id}', [\App\Http\Controllers\HospitalContactController::class, 'show'])->name('hospital-contacts.show');
    Route::put('/hospital-contacts/{id}', [\App\Http\Controllers\HospitalContactController::class, 'update'])->name('hospital-contacts.update');
    Route::delete('/hospital-contacts/{id}', [\App\Http\Controllers\HospitalContactController::class, 'destroy'])->name('hospital-contacts.destroy');

    // Workbench Price List
    Route::get('/workbench/price-list/products', [\App\Http\Controllers\WorkbenchPriceListController::class, 'getProducts'])->name('workbench.price-list.products');
    Route::get('/workbench/price-list/services', [\App\Http\Controllers\WorkbenchPriceListController::class, 'getServices'])->name('workbench.price-list.services');
    Route::get('/workbench/price-list/tariffs', [\App\Http\Controllers\WorkbenchPriceListController::class, 'getTariffs'])->name('workbench.price-list.tariffs');

    // NHMIS Monthly Summary Workbench
    Route::prefix('nhmis-workbench')->name('nhmis.')->group(function () {
        Route::get('/', [\App\Http\Controllers\NhmisWorkbenchController::class, 'index'])->name('workbench');
        Route::post('/compile', [\App\Http\Controllers\NhmisWorkbenchController::class, 'compile'])->name('compile');
        Route::post('/save-values', [\App\Http\Controllers\NhmisWorkbenchController::class, 'saveValues'])->name('save-values');
        Route::post('/update-status', [\App\Http\Controllers\NhmisWorkbenchController::class, 'updateStatus'])->name('update-status');
        Route::get('/audit-diagnosis', [\App\Http\Controllers\NhmisWorkbenchController::class, 'auditDiagnosis'])->name('audit-diagnosis');
        Route::get('/service-mappings', [\App\Http\Controllers\NhmisWorkbenchController::class, 'getServiceMappings'])->name('service-mappings');
        Route::post('/service-mappings', [\App\Http\Controllers\NhmisWorkbenchController::class, 'saveServiceMappings'])->name('save-service-mappings');
        Route::post('/service-mappings/auto-detect', [\App\Http\Controllers\NhmisWorkbenchController::class, 'autoDetectServiceMappings'])->name('auto-detect-service-mappings');
        Route::post('/backfill-classifications', [\App\Http\Controllers\NhmisWorkbenchController::class, 'backfillClassifications'])->name('backfill-classifications');
        Route::get('/drill-down', [\App\Http\Controllers\NhmisWorkbenchController::class, 'drillDown'])->name('drill-down');
        Route::get('/service-mapping/{serviceId}', [\App\Http\Controllers\NhmisWorkbenchController::class, 'getMappingForService'])->name('service-mapping-single');
    });
});

// Observability & Health Monitoring
Route::get('/metrics', [\App\Http\Controllers\MetricsController::class, 'index'])->name('metrics');

// Static Documentation Engine (VitePress production build)
Route::get('/docs/{any?}', function ($any = null) {
    if (!$any || $any === '/') {
        return response()->file(public_path('docs/index.html'));
    }
    $clean = trim($any, '/');
    if (str_contains($clean, '..') || str_contains($clean, "\0")) {
        abort(404);
    }
    $path = public_path('docs/' . $clean);
    if (file_exists($path) && is_file($path)) {
        return response()->file($path);
    }
    if (file_exists($path . '.html') && is_file($path . '.html')) {
        return response()->file($path . '.html');
    }
    if (file_exists($path . '/index.html') && is_file($path . '/index.html')) {
        return response()->file($path . '/index.html');
    }

    // A real 404 (not the docs home with 200), so search engines do not index phantom pages.
    $notFound = public_path('docs/404.html');

    return response(is_file($notFound) ? file_get_contents($notFound) : 'Not Found', 404, ['Content-Type' => 'text/html; charset=UTF-8']);
})->where('any', '.*')->name('docs.viewer');

// Documentation Fallback Redirects (ensures links without /docs prefix resolve seamlessly)
Route::get('/user-guides/{any?}', function ($any = null) {
    return redirect('/docs/user-guides/' . ($any ? trim($any, '/') : ''));
})->where('any', '.*');

Route::get('/developer/{any?}', function ($any = null) {
    return redirect('/docs/developer/' . ($any ? trim($any, '/') : ''));
})->where('any', '.*');

Route::get('/releases/{any?}', function ($any = null) {
    return redirect('/docs/releases/' . ($any ? trim($any, '/') : ''));
})->where('any', '.*');

/*
|--------------------------------------------------------------------------
| OpenEMR Compatibility Routes (/apis/default/...)
|--------------------------------------------------------------------------
*/
Route::prefix('apis/default')->middleware(['api', 'interop.auth', 'interop.ndpa'])->group(function () {
    Route::get('api/patient', [\App\Interoperability\Http\Controllers\OpenEmr\OpenEmrCompatibilityController::class, 'patient'])->name('openemr.patient.index');
    Route::get('api/encounter', [\App\Interoperability\Http\Controllers\OpenEmr\OpenEmrCompatibilityController::class, 'encounter'])->name('openemr.encounter.index');
    Route::get('api/vital_signs', [\App\Interoperability\Http\Controllers\OpenEmr\OpenEmrCompatibilityController::class, 'vitals'])->name('openemr.vitals.index');
    Route::get('api/ccda/{patientId}', [\App\Interoperability\Http\Controllers\OpenEmr\OpenEmrCompatibilityController::class, 'ccda'])->name('openemr.ccda.export');

    Route::get('fhir/Patient', [\App\Interoperability\Http\Controllers\Fhir\FhirPatientController::class, 'index'])->name('openemr.fhir.patient.index');
    Route::get('fhir/Patient/{id}', [\App\Interoperability\Http\Controllers\Fhir\FhirPatientController::class, 'show'])->name('openemr.fhir.patient.read');
    Route::get('fhir/Observation', [\App\Interoperability\Http\Controllers\Fhir\FhirObservationController::class, 'index'])->name('openemr.fhir.observation.index');
    Route::get('fhir/Encounter', [\App\Interoperability\Http\Controllers\Fhir\FhirEncounterController::class, 'index'])->name('openemr.fhir.encounter.index');
});

/*
|--------------------------------------------------------------------------
| AI Scribe Embed Vanity URL (/scribe?token=...)
|--------------------------------------------------------------------------
*/
Route::get('scribe', [\App\Interoperability\Http\Controllers\Sdk\SdkScribeSessionController::class, 'embed'])->name('sdk.scribe.embed.direct');
