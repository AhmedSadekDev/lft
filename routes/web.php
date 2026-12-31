<?php

use App\Http\Controllers\SetPasswordController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\CarController;
use App\Http\Controllers\Admin\FleetController;
use App\Http\Controllers\Admin\BankController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\YardController;
use App\Http\Controllers\Admin\AgentController;
use App\Http\Controllers\Admin\VaultController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\DriverController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ReviewController;
use App\Http\Controllers\Admin\BookingController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\ExpenseController;
use App\Http\Controllers\Admin\FactoryController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SponserController;
use App\Http\Controllers\Admin\ChooseUsController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\InvoicesController;
use App\Http\Controllers\Admin\EInvoiceController;
use App\Http\Controllers\Admin\ShipmentController;
use App\Http\Controllers\Admin\CarPayingController;
use App\Http\Controllers\Admin\ContactUsController;
use App\Http\Controllers\Admin\ContainerController;
use App\Http\Controllers\Admin\DashbaordController;
use App\Http\Controllers\Admin\OurServiceController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\StaticPageController;
use App\Http\Controllers\Admin\SuperagentController;
use App\Http\Controllers\Admin\MoneyTransferController;
use App\Http\Controllers\Admin\ShippingAgentController;
use App\Http\Controllers\Admin\companyInvoiceController;
use App\Http\Controllers\Admin\AgentCarTranferController;
use App\Http\Controllers\Admin\BankTransactionController;
use App\Http\Controllers\Admin\CompanyServicesController;
use App\Http\Controllers\Admin\ServiceCategoryController;
use App\Http\Controllers\Admin\CitiesAndRegionsController;
use App\Http\Controllers\Admin\VaultTransactionController;
use App\Http\Controllers\Admin\UsdVaultController;
use App\Http\Controllers\Admin\FollowUpController;
use App\Http\Controllers\Admin\ReeferTripController as AdminReeferTripController;
use App\Http\Controllers\Admin\CompanyTransportationController;
use App\Http\Controllers\Admin\Booking\BookingInvoiceController;
use App\Http\Controllers\Admin\Booking\BookingServiceController;
use App\Http\Controllers\Admin\Booking\BookingAgentExpenseController;
use App\Http\Controllers\Admin\Booking\BookingContainerController;
use App\Http\Controllers\BookingContaBookingContrainerExtraCostsController;
use App\Http\Controllers\InvoicePaymentController;
use App\Exports\CarsExport;
use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\SupplierController;
use App\Http\Controllers\Admin\ReceiptController;
use Maatwebsite\Excel\Facades\Excel;


use App\Services\SendNotification;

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

Route::get('/index', function () {
    return auth()->check()
        ? redirect()->route('main')
        : redirect()->route('login');
});

// Guests get the login form in one response (no / → dashboard → login chain).
Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('main');
    }

    return view('auth.login');
});
Route::get('/termsAgent', function () {
    return view('termsAgent');
});
Route::get('/termsSuper', function () {
    return view('termsSuper');
});





Route::get('set_password/companies', [SetPasswordController::class, 'company']);
Route::post('companies/update_password', [SetPasswordController::class, 'updateCompany'])->name('companies.update_password');
Route::get('set_password/employees', [SetPasswordController::class, 'employees']);
Route::post('employees/update_password', [SetPasswordController::class, 'updateEmployee'])->name('employees.update_password');
Route::get('set_password/superagents', [SetPasswordController::class, 'superagent']);
Route::post('superagents/update_password', [SetPasswordController::class, 'updateSuperAgent'])->name('superagents.update_password');
Route::get('set_password/agents', [SetPasswordController::class, 'agent']);
Route::post('agents/update_password', [SetPasswordController::class, 'updateAgent'])->name('agents.update_password');



Auth::routes();
Route::get('/previewInvoicePDF/{companyId}/{invoiceUUID}', [InvoicesController::class, 'previewInvoicePDF'])->name('bookings.previewInvoicePDF');

// ----------------- companyInvoice -----------------
Route::prefix('companyInvoice')->group(function () {
    Route::get('/{id}', [companyInvoiceController::class, 'index'])->name('companyInvoice.index');
    Route::get('/{id}/create', [companyInvoiceController::class, 'create'])->name('companyInvoice.create');
    Route::get('/{id}/edit', [companyInvoiceController::class, 'edit'])->name('companyInvoice.edit');
    Route::post('/store', [companyInvoiceController::class, 'store'])->name('companyInvoice.store');
    Route::put('/{id}/update', [companyInvoiceController::class, 'update'])->name('companyInvoice.update');
    Route::delete('/{id}/destroy', [companyInvoiceController::class, 'destroy'])->name('companyInvoice.destroy');
    Route::get('/export/{from}/{to}/{company_id}', [companyInvoiceController::class, 'export'])->name('companyInvoice.export');
});

// ----------------- companyInvoice -----------------

// ----------------- CarShipments -----------------
Route::prefix('car_shipments')->group(function () {
    Route::get('/all', [ShipmentController::class, 'all'])->name('shipments.all');
    Route::get('/{id}/car', [ShipmentController::class, 'index'])->name('shipments.index');
    Route::get('/{id}/car-delivery-policies', [ShipmentController::class, 'payments'])->name('shipments.payments');
    Route::get('/{id}/create', [ShipmentController::class, 'create'])->name('shipments.create');
    Route::get('/{id}/edit', [ShipmentController::class, 'edit'])->name('shipments.edit');
    Route::post('/store', [ShipmentController::class, 'store'])->name('shipments.store');
    Route::put('/{id}/update', [ShipmentController::class, 'update'])->name('shipments.update');
    Route::delete('/{id}/destroy', [ShipmentController::class, 'destroy'])->name('shipments.destroy');
    Route::get('/export', [ShipmentController::class, 'export'])->name('shipments.export');
});

Route::prefix('car_payments')->group(function () {
    Route::get('/{id}/policy', [CarPayingController::class, 'index'])->name('car_payments.index');
    Route::get('/create', [CarPayingController::class, 'create'])->name('car_payments.create');
    Route::get('/{id}/edit', [CarPayingController::class, 'edit'])->name('car_payments.edit');
    Route::post('/store', [CarPayingController::class, 'store'])->name('car_payments.store');
    Route::put('/{id}/update', [CarPayingController::class, 'update'])->name('car_payments.update');
    Route::delete('/{id}/destroy', [CarPayingController::class, 'destroy'])->name('car_payments.destroy');
    Route::get('/{id}/export', [CarPayingController::class, 'export'])->name('car_payments.export');
});
// ----------------- CarShipments -----------------



// ----------------- superagenttransaction -----------------
    Route::get('superagent_transactions/{id}', [\App\Http\Controllers\Admin\SuperagentTransactionController::class, 'index'])->name('superagent_transactions.index');
    Route::get('superagent_transactions/{id}/create', [\App\Http\Controllers\Admin\SuperagentTransactionController::class, 'create'])->name('superagent_transactions.create');
    Route::post('superagent_transactions/{id}/store', [\App\Http\Controllers\Admin\SuperagentTransactionController::class, 'store'])->name('superagent_transactions.store');
    Route::delete('superagent_transactions/{id}/destroy', [\App\Http\Controllers\Admin\SuperagentTransactionController::class, 'destroy'])->name('superagent_transactions.destroy');
    Route::get('superagent_transactions/{id}/export', [\App\Http\Controllers\Admin\SuperagentTransactionController::class, 'export'])->name('superagent_transactions.export');
// ----------------- superagenttransaction -----------------


Route::get("get-employees-by-company", [EmployeeController::class, 'company']);
Route::get('/submit-invoice/{id}', [InvoicesController::class, 'submitInvoice'])->name('bookings.invoices.submit');
Route::get('/cancel-invoice/{id}', [InvoicesController::class, 'cancel_invoice'])->name('bookings.invoices.cancel');
Route::get('/reject-invoice/{id}', [InvoicesController::class, 'reject_invoice'])->name('bookings.invoices.reject');
Route::get('/get-invoice/{id}', [InvoicesController::class, 'get_invoice'])->name('bookings.invoices.get');


// ----------------- Dashboard -----------------
Route::group(['namespace' => 'App\Http\Controllers\Admin', 'middleware' => ['auth'], 'prefix' => 'dashboard'], function () {

    Route::get('/language/{locale}', function ($locale) {
        app()->setLocale($locale);
        session()->put('locale', $locale);
        return redirect()->back();
    });

    Route::get('/', DashbaordController::class)->name('main');
    Route::get('profile', [\App\Http\Controllers\Admin\ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [\App\Http\Controllers\Admin\ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [\App\Http\Controllers\Admin\ProfileController::class, 'password'])->middleware('throttle:6,1')->name('profile.password');

    // ----------------- Permissions -----------------
    Route::resource('permissions', PermissionController::class);
    // ----------------- Permissions -----------------


    // ----------------- manageUsers -----------------
    Route::resource('users', UserController::class);
    // ----------------- manageUsers -----------------


    Route::get('booking-containers-assignments', [\App\Http\Controllers\Admin\BookingContainerAgents::class, 'index'])->name('booking_containers_agents.index');
    Route::get('booking-containers-assignments/{id}/edit', [\App\Http\Controllers\Admin\BookingContainerAgents::class, 'edit'])->name('booking_containers_agents.edit');
    Route::post('booking-containers-assignments/{id}/update', [\App\Http\Controllers\Admin\BookingContainerAgents::class, 'update'])->name('booking_containers_agents.update');


    // ----------------- Containers -----------------
    Route::resource('containers', ContainerController::class);
    Route::get('export-booking-container-info', [ContainerController::class, 'export'])->name('booking_container.export');
    // ----------------- \Containers -----------------

    // ----------------- Companies -----------------
    Route::resource('companies', CompanyController::class);
    Route::get('companies-export-excel', [CompanyController::class, 'exportExcel'])->name('companies.export-excel');

    Route::get('company/employee/{company}', 'App\Http\Controllers\Admin\CompanyController@getEmployees')->name('company.employee');
    // ----------------- \Companies -----------------

    // ----------------- Private Companies -----------------
    Route::resource('private-companies', \App\Http\Controllers\Admin\PrivateCompanyController::class);
    // ----------------- \Private Companies -----------------

    // ----------------- Cities & Regions -----------------
    Route::resource('citiesAndRegions', CitiesAndRegionsController::class);
    // ----------------- \Cities & Regions -----------------

    // ----------------- Employees -----------------
    Route::resource('employees', EmployeeController::class);
    // ----------------- \Employees -----------------

    // ----------------- Factories -----------------
    Route::resource('factories', FactoryController::class);
    Route::get('factories/branches/{factory}', [FactoryController::class, 'getBranches'])->name('factory.branches');

    // ----------------- \Factories -----------------

    // ----------------- Branches -----------------
    Route::resource('branches', BranchController::class);
    // ----------------- \Branches -----------------

    // ----------------- Bookings -----------------
    Route::resource('bookings', BookingController::class);
    Route::patch('bookings/{booking}/certificate-number', [BookingController::class, 'updateCertificateNumber'])
        ->middleware('permission:bookings.update')
        ->name('bookings.certificate_number');

    // invoices ----------------------------------------------------------------
    Route::get('bookings-invoices/{id?}', [InvoicesController::class, 'index'])->name('bokkings.invoices');
    Route::get('bookings-invoices-exports/{id?}', [InvoicesController::class, 'export'])->name('bookings.invoices.exports');
    Route::get('/download-invoice/{companyId?}', [InvoicesController::class, 'downloadPDF'])->name('bookings.invoices.pdf');

    Route::get('e-invoices', [EInvoiceController::class, 'index'])->name('e-invoices.index');
    Route::post('e-invoices/export', [EInvoiceController::class, 'export'])->name('e-invoices.export');
    Route::post('e-invoices/lookup-uuid', [EInvoiceController::class, 'lookupUuid'])->name('e-invoices.lookup-uuid');
    Route::get('e-invoices/taxpayer-search', [EInvoiceController::class, 'taxpayerSearch'])->name('e-invoices.taxpayer-search');

    Route::get('/export-cars', function () {
        return Excel::download(new CarsExport, 'cars.xlsx');
    })->name('cars.export');

    Route::get('invoice-payments/{invoiceId}', [InvoicePaymentController::class , 'index'])->name('invoice_payments.index');
    Route::get('invoice-payments-excel/{invoiceId}', [InvoicePaymentController::class , 'excel'])->name('invoice_payments.excel');
    Route::get('invoice-payments-pdf/{invoiceId}', [InvoicePaymentController::class , 'pdf'])->name('invoice_payments.pdf');
    Route::post('invoice-payments-store/', [InvoicePaymentController::class , 'store'])->name('invoice_payments.store');
    Route::post('invoice-payments-update/{id}', [InvoicePaymentController::class , 'update'])->name('invoice_payments.update');
    Route::post('invoice-payments-destroy/{id}', [InvoicePaymentController::class , 'destroy'])->name('invoice_payments.destroy');


    // invoices ----------------------------------------------------------------

    Route::get("booking_papers/{booking}", [BookingController::class, "booking_papers"])->name("bookings.booking_papers");
    Route::post("storePapers", [BookingController::class, "storePapers"])->name("bookings.papers.store");
    Route::get("booking_notes/{booking}", [BookingController::class, "booking_notes"])->name("bookings.booking_notes");
    Route::post("booking_notes/{booking}", [BookingController::class, "store_booking_note"])
        ->middleware('permission:bookings.update')
        ->name("bookings.booking_notes.store");
    Route::delete("booking_notes/{booking}/{note}", [BookingController::class, "destroy_booking_note"])
        ->middleware('permission:bookings.update')
        ->name("bookings.booking_notes.destroy");
    Route::get("booking_container_papers/{booking}", [BookingController::class, "booking_container_papers"])->name("bookings.booking_container_papers");
    Route::get("booking_container_policies/{booking}", [BookingController::class, "booking_container_policies"])->name("bookings.booking_container_policies");
    Route::get("booking_container_policies/{booking}/create", [BookingController::class, "create_delivery_policy"])
        ->middleware('permission:bookings.update')
        ->name("bookings.delivery_policy_create");
    Route::post("booking_container_policies/{booking}", [BookingController::class, "store_delivery_policy"])
        ->middleware('permission:bookings.update')
        ->name("bookings.delivery_policy_store");
    Route::get("delivery-policies/{deliveryPolicy}/land-bol", [BookingController::class, "print_land_bol"])->name("bookings.delivery_policy_land_bol");
    Route::get("delivery-policies/{deliveryPolicy}/edit", [BookingController::class, "edit_delivery_policy"])
        ->middleware('permission:bookings.update')
        ->name("bookings.delivery_policy_edit");
    Route::put("delivery-policies/{deliveryPolicy}", [BookingController::class, "update_delivery_policy"])
        ->middleware('permission:bookings.update')
        ->name("bookings.delivery_policy_update");
    Route::delete("delete_delivery_policy/{id}", [BookingController::class, "delete_delivery_policy"])->name("bookings.delete_delivery_policy");
    Route::delete("deletePaper/{booking}", [BookingController::class, "deletePaper"])->name("admin.papers.delete");
    Route::post("booking_papers/{paper}/toggle-invoice-pdf", [BookingController::class, "togglePaperInvoicePdf"])
        ->middleware('permission:bookings.update')
        ->name("bookings.papers.toggle_invoice_pdf");
    // ----------------- Booking Containers -----------------
    Route::post('booking-containers/{booking_container}/previous-stage', [BookingContainerController::class, 'returnToPreviousStage'])
        ->middleware('permission:bookings.update')
        ->name('booking-containers.previous-stage');
    Route::resource(
        'booking-containers',
        BookingContainerController::class,
        ['only' => ['edit', 'update', 'destroy']]
    );
    // ----------------- \Booking Containers -----------------
    Route::group(
        [
            'prefix' => 'bookings/{booking}',
        ],
        function () {
            // ----------------- Booking Containers -----------------
            Route::resource(
                'booking-containers',
                BookingContainerController::class,
                ['only' => ['create', 'store']]
            );
            // ----------------- \Booking Containers -----------------
            // ----------------- Booking Services -----------------
            Route::resource(
                'booking-services',
                BookingServiceController::class,
                ['only' => ['create', 'store', 'edit', 'update']]
            );
            // ----------------- \Booking Services -----------------
            Route::get('agent-expenses/{agent_expense}/edit', [BookingAgentExpenseController::class, 'edit'])
                ->name('booking-agent-expenses.edit');
            Route::put('agent-expenses/{agent_expense}', [BookingAgentExpenseController::class, 'update'])
                ->name('booking-agent-expenses.update');
            Route::post('agent-expenses/{agent_expense}/hide-from-invoice', [BookingAgentExpenseController::class, 'hideFromInvoice'])
                ->name('booking-agent-expenses.hide-from-invoice');
            Route::post('booking-services/{booking_service}/hide-from-invoice', [BookingServiceController::class, 'hideFromInvoice'])
                ->name('booking-services.hide-from-invoice');

            // ----------------- Booking Invoices -----------------
            Route::resource(
                'booking-invoices',
                BookingInvoiceController::class,
                [
                    'only' => ['create', 'store'],
                ]
            );
            // ----------------- \Booking Invoices -----------------
        }
    );

    Route::delete(
        'booking-services/{booking_service}',
        'Booking\BookingServiceController@destroy'
    )->name('booking-services.destroy');
    // ----------------- \Bookings -----------------

    // ----------------- Invoices -----------------
    Route::resource(
        'booking-invoices',
        BookingInvoiceController::class,
        [
            'only' => ['show', 'edit', 'update', 'destroy'],
        ]
    );
    Route::get(
        'booking-invoices/{booking_invoice}/adjustment-notice',
        [BookingInvoiceController::class, 'printAdjustmentNotice']
    )->name('booking-invoices.adjustment-notice');
    Route::get(
        'booking-invoices/{booking_invoice}/download-pdf',
        [BookingInvoiceController::class, 'downloadPdf']
    )->name('booking-invoices.download-pdf');
    // ----------------- \Invoices -----------------

    // ----------------- Transportation -----------------
    Route::get('companyTransportations/export', [CompanyTransportationController::class, 'export'])->name('companyTransportations.export');
    Route::post('companyTransportations/import', [CompanyTransportationController::class, 'import'])->name('companyTransportations.import');
    Route::resource('companyTransportations', CompanyTransportationController::class)->except(['show']);
    Route::resource('{company}/companyServices', CompanyServicesController::class)->except('show');
    Route::post('{company}/companyServices/import', [CompanyServicesController::class, 'import'])->name('companyServices.import');
    // ----------------- \Transportation -----------------

    // ----------------- serviceCategories -----------------
    Route::resource('serviceCategories', ServiceCategoryController::class);
    // ----------------- \serviceCategories -----------------

    // ----------------- Services -----------------
    Route::resource('services', ServiceController::class);

    Route::post('services/import', [ServiceController::class, 'import'])->name('services.import');
    // ----------------- \Services -----------------

    // ----------------- StaticPages -----------------
    Route::resource('staticPages', StaticPageController::class);
    // ----------------- \StaticPages -----------------

    // ------------------ Our-Serivce ------------------
    Route::resource('ourServices', OurServiceController::class);

    // ------------------ Choose-Us ------------------
    Route::resource('chooseUs', ChooseUsController::class);

    // ------------------ Sponsers ------------------
    Route::resource('sponsers', SponserController::class);

    // ------------------ Reviews ------------------
    Route::resource('reviews', ReviewController::class);

    // ------------------ Settings ------------------
    Route::resource('settings', SettingController::class)->only('edit', 'update');

    // ------------------ shippingAgents ------------------
    Route::resource('shippingAgents', ShippingAgentController::class);

    // ------------------ Contact-Us ------------------
    Route::resource('contactUs', ContactUsController::class)->only('index', 'destroy');

    // ----------------- superagents -----------------
    Route::resource('superagents', SuperagentController::class);
    // ----------------- \superagents -----------------

    // ----------------- agents -----------------
    Route::resource('agents', AgentController::class);
    Route::get('agent-photos', [\App\Http\Controllers\Admin\AgentPhotoController::class, 'index'])
        ->middleware('permission:agents.index')->name('agent-photos.index');
    Route::get('agent-photos/search-bookings', [\App\Http\Controllers\Admin\AgentPhotoController::class, 'searchBookings'])
        ->middleware('permission:agents.index')->name('agent-photos.search-bookings');
    Route::post('agent-photos/assign', [\App\Http\Controllers\Admin\AgentPhotoController::class, 'assign'])
        ->middleware('permission:agents.index')->name('agent-photos.assign');
    Route::post('agent-photos/bulk-destroy', [\App\Http\Controllers\Admin\AgentPhotoController::class, 'bulkDestroy'])
        ->middleware('permission:agents.index')->name('agent-photos.bulk-destroy');
    Route::get('agent-photos/{photo}/image', [\App\Http\Controllers\Admin\AgentPhotoController::class, 'image'])
        ->middleware('permission:agents.index')->name('agent-photos.image');
    Route::delete('agent-photos/{photo}', [\App\Http\Controllers\Admin\AgentPhotoController::class, 'destroy'])
        ->middleware('permission:agents.index')->name('agent-photos.destroy');
    // ----------------- \agents -----------------

    // ----------------- \agent car tranfer -----------------
    Route::prefix('banktransactions')->group(function () {
        Route::post('/store', [BankTransactionController::class, 'store'])->name('banktransactions.store');
        Route::get('/{id}', [BankTransactionController::class, 'index'])->name('banktransactions.index');
        Route::get('/{id}/create', [BankTransactionController::class, 'create'])->name('banktransactions.create');
        Route::get('/{id}/edit', [BankTransactionController::class, 'edit'])->name('banktransactions.edit');
        Route::put('/{id}/update', [BankTransactionController::class, 'update'])->name('banktransactions.update');
        Route::delete('/{id}/destroy', [BankTransactionController::class, 'destroy'])->name('banktransactions.destroy');
        Route::get('/{id}/export', [BankTransactionController::class, 'export'])->name('banktransactions.export');
    });
    // ----------------- \agent car tranfer -----------------

    // ----------------- yards -----------------
    Route::resource('yards', YardController::class);
    // ----------------- \yards -----------------



    Route::get('booking_contrainer_extra_costs/{id}', [BookingContaBookingContrainerExtraCostsController::class, 'index'])->name('booking_contrainer_extra_costs');
    Route::get('booking_contrainer_extra_costs_create/{id}', [BookingContaBookingContrainerExtraCostsController::class, 'create'])->name('booking_contrainer_extra_costs_create');
    Route::get('booking_contrainer_extra_costs_edit/{id}', [BookingContaBookingContrainerExtraCostsController::class, 'edit'])->name('booking_contrainer_extra_costs_edit');
    Route::post('booking_contrainer_extra_costs_store', [BookingContaBookingContrainerExtraCostsController::class, 'store'])->name('booking_contrainer_extra_costs_store');
    Route::post('booking_contrainer_extra_costs_update/{id}', [BookingContaBookingContrainerExtraCostsController::class, 'update'])->name('booking_contrainer_extra_costs_update');
    Route::delete('booking_contrainer_extra_costs_destroy/{id}', [BookingContaBookingContrainerExtraCostsController::class, 'destroy'])->name('booking_contrainer_extra_costs_destroy');











    // ----------------- financial_custody_agents -----------------
    Route::resource('financial_custody_agents', MoneyTransferController::class)->except('show', 'edit', 'update');
    Route::resource('financial_custody_superagents', \App\Http\Controllers\Admin\SuperagentMoneyTransferController::class)->except('show', 'edit', 'update');
    // ----------------- \financial_custody_agents -----------------

    // ----------------- drivers -----------------
    Route::resource('drivers', DriverController::class);
    // ----------------- drivers -----------------

    // ----------------- vaults -----------------
    Route::post('vaults/spend', [VaultController::class, 'spend'])->name('vaults.spend');
    Route::resource('vaults', VaultController::class);
    Route::get('vaults-exports', [VaultController::class, 'export'])->name('vaults.export');

    Route::prefix('vaultransactions')->group(function () {
        Route::get('/', [VaultTransactionController::class, 'index'])->name('vaultransactions.index');
        Route::get('/{id}/edit', [VaultTransactionController::class, 'edit'])->name('vaultransactions.edit');
        Route::put('/{id}/update', [VaultTransactionController::class, 'update'])->name('vaultransactions.update');
        Route::delete('/{id}/destroy', [VaultTransactionController::class, 'destroy'])->name('vaultransactions.destroy');
        Route::get('/export', [VaultTransactionController::class, 'export'])->name('vaultransactions.export');
    });
    // ----------------- vaults -----------------

    // ----------------- USD vault / follow-ups / reefer trips -----------------
    Route::get('usd-vault', [UsdVaultController::class, 'index'])->name('usd_vault.index');
    Route::get('usd-vault/transactions', [UsdVaultController::class, 'transactions'])->name('usd_vault.transactions');
    Route::post('usd-vault', [UsdVaultController::class, 'store'])->name('usd_vault.store');

    Route::get('follow-ups', [FollowUpController::class, 'index'])->name('follow_ups.index');
    Route::get('follow-ups/show', [FollowUpController::class, 'show'])->name('follow_ups.show');
    Route::post('follow-ups', [FollowUpController::class, 'store'])->name('follow_ups.store');
    Route::put('follow-ups/{followUp}', [FollowUpController::class, 'update'])->name('follow_ups.update');

    // Reefer shipments are normal bookings (type 4); {reeferTrip} is the booking container (truck).
    // There is no standalone reefer page: sheet + timeline are edited from the booking page.
    Route::put('bookings/reefer/{reeferTrip}/details', [AdminReeferTripController::class, 'updateDetails'])->name('bookings.reefer.details');
    Route::put('bookings/reefer/{reeferTrip}/timeline', [AdminReeferTripController::class, 'updateTimeline'])->name('bookings.reefer.timeline');
    // ----------------- USD vault / follow-ups / reefer trips -----------------


    // ----------------- banks -----------------
    Route::post('banks/institutions', [BankController::class, 'storeInstitution'])->name('banks.institutions.store');
    Route::put('banks/institutions/{institution}', [BankController::class, 'updateInstitution'])->name('banks.institutions.update');
    Route::post('banks/{bank}/merge', [BankController::class, 'merge'])->name('banks.merge');
    Route::resource('banks', BankController::class);
    Route::prefix('agent_car_transfer')->group(function () {
        Route::post('/store', [AgentCarTranferController::class, 'store'])->name('agent_car_tranfer.store');
        Route::get('/{id}', [AgentCarTranferController::class, 'index'])->name('agent_car_tranfer.index');
        Route::get('/{id}/create', [AgentCarTranferController::class, 'create'])->name('agent_car_tranfer.create');
        Route::get('/{id}/edit', [AgentCarTranferController::class, 'edit'])->name('agent_car_tranfer.edit');
        Route::put('/{id}/update', [AgentCarTranferController::class, 'update'])->name('agent_car_tranfer.update');
        Route::delete('/{id}/destroy', [AgentCarTranferController::class, 'destroy'])->name('agent_car_tranfer.destroy');
        Route::get('/{id}/export', [AgentCarTranferController::class, 'export'])->name('agent_car_tranfer.export');
    });

    // ----------------- banks -----------------

    // ----------------- cars -----------------
    Route::resource('cars', CarController::class);
    Route::get('fleet', [FleetController::class, 'index'])->name('fleet.index');
    Route::get('fleet/export/{format}', [FleetController::class, 'indexExport'])->whereIn('format', ['excel', 'pdf'])->name('fleet.export');
    Route::get('fleet/garage/export/{format}', [FleetController::class, 'garageExport'])->whereIn('format', ['excel', 'pdf'])->name('fleet.garage.export');
    Route::get('fleet/drivers/export/{format}', [FleetController::class, 'driversExport'])->whereIn('format', ['excel', 'pdf'])->name('fleet.drivers.export');
    Route::get('fleet/drivers/{driver}/export/{format}', [FleetController::class, 'driverExport'])->whereIn('format', ['excel', 'pdf'])->name('fleet.driver.export');
    Route::get('fleet/cars/{car}/export/{format}', [FleetController::class, 'carExport'])->whereIn('format', ['excel', 'pdf'])->name('fleet.car.export');
    Route::get('fleet/report/pdf', [FleetController::class, 'reportPdf'])->name('fleet.report.pdf');
    Route::get('fleet/garage', [FleetController::class, 'garage'])->name('fleet.garage');
    Route::post('fleet/garage/purchase', [FleetController::class, 'purchase'])->name('fleet.garage.purchase');
    Route::post('fleet/garage/issue', [FleetController::class, 'issue'])->name('fleet.garage.issue');
    Route::delete('fleet/garage/issues/{issue}', [FleetController::class, 'destroyIssue'])->name('fleet.garage.issues.destroy');
    Route::delete('fleet/garage/batches/{batch}', [FleetController::class, 'destroyBatch'])->name('fleet.garage.batches.destroy');
    Route::post('fleet/cars/mark-company', [FleetController::class, 'markCompanyCars'])->name('fleet.cars.mark-company');
    Route::post('fleet/drivers/mark-company', [FleetController::class, 'markCompanyDrivers'])->name('fleet.drivers.mark-company');
    Route::get('fleet/drivers', [FleetController::class, 'drivers'])->name('fleet.drivers');
    Route::get('fleet/drivers/{driver}', [FleetController::class, 'driver'])->name('fleet.driver');
    Route::post('fleet/expense-categories', [FleetController::class, 'storeExpenseCategory'])->name('fleet.expense-categories.store');
    Route::post('fleet/drivers/{driver}/entries', [FleetController::class, 'storeDriverEntry'])->name('fleet.driver.entries.store');
    Route::put('fleet/driver-entries/{entry}', [FleetController::class, 'updateDriverEntry'])->name('fleet.driver.entries.update');
    Route::delete('fleet/driver-entries/{entry}', [FleetController::class, 'destroyDriverEntry'])->name('fleet.driver.entries.destroy');
    Route::get('fleet/report', [FleetController::class, 'report'])->name('fleet.report');
    Route::get('fleet/report/excel', [FleetController::class, 'reportExcel'])->name('fleet.report.excel');
    Route::get('fleet/cars/{car}', [FleetController::class, 'car'])->name('fleet.car');
    Route::post('fleet/cars/{car}/trips', [FleetController::class, 'storeTrip'])->name('fleet.trips.store');
    Route::put('fleet/trips/{trip}', [FleetController::class, 'updateTrip'])->name('fleet.trips.update');
    Route::delete('fleet/trips/{trip}', [FleetController::class, 'destroyTrip'])->name('fleet.trips.destroy');
    Route::post('fleet/cars/{car}/maintenance', [FleetController::class, 'storeMaintenance'])->name('fleet.maintenance.store');
    Route::put('fleet/maintenance/{maintenance}', [FleetController::class, 'updateMaintenance'])->name('fleet.maintenance.update');
    Route::delete('fleet/maintenance/{maintenance}', [FleetController::class, 'destroyMaintenance'])->name('fleet.maintenance.destroy');
    // ----------------- cars -----------------

    // ----------------- FCM Notifications -----------------
    Route::get('fcm/send', [\App\Http\Controllers\FireBasePushNotification::class, 'index'])->name('fcm.index');
    Route::post('fcm/send', [\App\Http\Controllers\FireBasePushNotification::class, 'sendNotification'])->name('fcm.send');
    // ----------------- \FCM Notifications -----------------

    Route::get('/agent_reports/{agent}', [ReportController::class, 'agent_reports'])->name('reports.agent_reports');
    Route::get('/agent_expenses/{agent}', [ExpenseController::class, 'agent_expenses'])->name('expenses.agent_expenses');
    Route::get('/agent_expenses/{agent}/export', [ExpenseController::class, 'export_agent_expenses'])->name('expenses.agent_expenses.export');
    Route::post('/agent_expenses/{agent}/review', [ExpenseController::class, 'review_agent_expenses'])->name('expenses.agent_expenses.review');
    Route::post('/expenses/{id}/approve', [ExpenseController::class, 'approve'])->name('expenses.approve');
    Route::post('/expenses/{id}/unreview', [ExpenseController::class, 'unreview'])->name('expenses.unreview');
    Route::post('/vault-returns/{id}/approve', [ExpenseController::class, 'approve_vault_return'])->name('expenses.vault_return.approve');
    Route::post('/vault-returns/{id}/reject', [ExpenseController::class, 'reject_vault_return'])->name('expenses.vault_return.reject');
    Route::delete('/expenses/{id}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');

    Route::get('/booking_container_expenses/{id}', [ExpenseController::class, 'booking_container_expenses'])->name('expenses.booking_container_expenses');

    // تم إلغاء التقارير اليومية ودمجها في المصروفات العامة
    Route::get('/export_excel', [ReportController::class, 'exportExcel'])->name('reports.export_excel');
    Route::get('/general_expenses', [ReportController::class, 'general_expenses'])->name('reports.general_expenses');
    Route::post('/general_expenses/store', [ReportController::class, 'general_expenses_store'])->name('reports.general_expenses.store');
    Route::post('/general_expenses/review', [ReportController::class, 'general_expenses_review'])->name('reports.general_expenses.review');
    Route::get('/general_expenses_export', [ReportController::class, 'general_expenses_export'])->name('reports.general_expenses.export');

    // ----------------- Suppliers -----------------
    Route::get('supplier-invoice-total', \App\Http\Controllers\Admin\SupplierInvoiceTotalController::class)
        ->name('suppliers.invoice_total');
    Route::get('suppliers/{supplier}/statement', [SupplierController::class, 'statement'])->name('suppliers.statement');
    Route::get('suppliers/{supplier}/payment', [SupplierController::class, 'showPaymentForm'])->name('suppliers.payment');
    Route::post('suppliers/{supplier}/payment', [SupplierController::class, 'processPayment'])->name('suppliers.payment.process');
    Route::resource('suppliers', SupplierController::class);
    Route::resource('receipts', ReceiptController::class)->except(['show']);
    // ----------------- \Suppliers -----------------

    // ----------------- Accounts -----------------
    Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
    Route::get('accounts/{companyId}/statement', [AccountController::class, 'statement'])->name('accounts.statement');
    Route::get('accounts/{companyId}/statement/export-excel', [AccountController::class, 'exportExcel'])->name('accounts.statement.export.excel');
    Route::get('accounts/{companyId}/statement/export-pdf', [AccountController::class, 'exportPDF'])->name('accounts.statement.export.pdf');
    Route::get('accounts/{companyId}/statement/payment-receipt', [AccountController::class, 'companyStatementPaymentReceiptPrint'])->name('accounts.statement.payment-receipt');
    Route::get('accounts/{companyId}/statement/payment-receipt-pdf', [AccountController::class, 'companyStatementPaymentReceiptPdf'])->name('accounts.statement.payment-receipt-pdf');
    Route::post('accounts/{companyId}/adjustments', [AccountController::class, 'storeCompanyAdjustment'])->name('accounts.adjustments.store');
    Route::delete('accounts/{companyId}/adjustments/{adjustmentId}', [AccountController::class, 'destroyCompanyAdjustment'])->name('accounts.adjustments.destroy');
    Route::get('accounts/{companyId}/adjustments/{adjustmentId}/print', [AccountController::class, 'printCompanyAdjustmentNotice'])->name('accounts.adjustments.print');
    Route::get('accounts/{companyId}/payment', [AccountController::class, 'showPaymentForm'])->name('accounts.payment');
    Route::post('accounts/{companyId}/payment', [AccountController::class, 'processPayment'])->name('accounts.payment.process');
    Route::delete('accounts/{companyId}/payment/{paymentId}', [AccountController::class, 'destroyPayment'])->name('accounts.payment.destroy');
    Route::delete('accounts/{companyId}/payment-group', [AccountController::class, 'destroyPaymentGroup'])->name('accounts.payment.group.destroy');

    // صفحة الشيكات
    Route::get('accounts/checks', [AccountController::class, 'checksIndex'])->name('accounts.checks.index');
    Route::post('accounts/checks/{paymentId}/mark-paid', [AccountController::class, 'markCheckAsPaid'])->name('accounts.checks.mark-paid');

    // كشف حساب السيارات
    Route::get('accounts/car/{carId}/statement', [AccountController::class, 'carStatement'])->name('accounts.car.statement');
    Route::get('accounts/car/{carId}/statement/payment-receipt', [AccountController::class, 'carPaymentGroupReceiptPrint'])->name('accounts.car.statement.payment-receipt');
    Route::get('accounts/car/{carId}/statement/payment-receipt-pdf', [AccountController::class, 'carPaymentGroupReceiptPdf'])->name('accounts.car.statement.payment-receipt-pdf');
    Route::get('accounts/car/{carId}/statement/export-excel', [AccountController::class, 'exportCarExcel'])->name('accounts.car.statement.export.excel');
    Route::get('accounts/car/{carId}/payment', [AccountController::class, 'showCarPaymentForm'])->name('accounts.car.payment');
    Route::post('accounts/car/{carId}/payment', [AccountController::class, 'processCarPayment'])->name('accounts.car.payment.process');
    Route::get('accounts/car/{carId}/payment/export-pdf', [AccountController::class, 'exportCarPaymentPDF'])->name('accounts.car.payment.export.pdf');
    Route::get('accounts/car/{carId}/statement/export-pdf', [AccountController::class, 'exportCarPDF'])->name('accounts.car.statement.export.pdf');

    // تقرير الموقف المالي - الشركات المدينة
    Route::get('accounts/financial-position', [AccountController::class, 'financialPositionReport'])->name('accounts.financial-position');
    Route::get('accounts/financial-position/export-pdf', [AccountController::class, 'exportFinancialPositionPDF'])->name('accounts.financial-position.export.pdf');
    Route::get('accounts/financial-position/export-excel', [AccountController::class, 'exportFinancialPositionExcel'])->name('accounts.financial-position.export.excel');

    // تقرير الموقف المالي - السيارات
    Route::get('accounts/cars/financial-position', [AccountController::class, 'carsFinancialPositionReport'])->name('accounts.cars.financial-position');
    Route::get('accounts/cars/financial-position/export-pdf', [AccountController::class, 'exportCarsFinancialPositionPDF'])->name('accounts.cars.financial-position.export.pdf');
    Route::get('accounts/cars/financial-position/export-excel', [AccountController::class, 'exportCarsFinancialPositionExcel'])->name('accounts.cars.financial-position.export.excel');

    // تقرير الأرباح والخسائر
    Route::get('accounts/profit-loss', [AccountController::class, 'profitLossReport'])->name('accounts.profit-loss');
    Route::get('accounts/profit-loss/export-excel', [AccountController::class, 'exportProfitLossExcel'])->name('accounts.profit-loss.export.excel');
    Route::get('accounts/profit-loss/export-pdf', [AccountController::class, 'exportProfitLossPDF'])->name('accounts.profit-loss.export.pdf');
    // ----------------- \Accounts -----------------
});
// ----------------- \Dashboard -----------------


// Keep /home for old bookmarks; send straight to the dashboard route.
Route::get('/home', function () {
    return auth()->check()
        ? redirect()->route('main')
        : redirect()->route('login');
})->name('home');
Route::get('dashboard/get/services/{serviceCategories}', [ServiceController::class, 'getServices'])->name('services.getServices');

// ⚠️ Test Email Routes - احذفها أو أضف middleware للحماية في production
if (config('app.debug')) {
    require __DIR__ . '/test-email.php';
}
