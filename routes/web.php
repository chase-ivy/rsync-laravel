<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminMessageReportController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LandlordContractController;
use App\Http\Controllers\LandlordFinanceController;
use App\Http\Controllers\LandlordTransactionController;
use App\Http\Controllers\LandlordController;
use App\Http\Controllers\LandlordTenantController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\RoomApplicationController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\TenantApplicationController;
use App\Http\Controllers\TenantDashboardController;
use App\Http\Controllers\TenantRequestController;
use App\Http\Controllers\TenantBillController;
use App\Http\Controllers\MaintenancePhotoController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
| RSYNC routes. Each legacy .php page gets a route as it is migrated.
*/

// Public pages (index.php, rooms.php, room_detail.php)
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/rooms', [RoomController::class, 'index'])->name('rooms.index');
// Live search (every keystroke): no session, so no session read/write per key; throttled per IP.
Route::get('/rooms/suggest', [RoomController::class, 'suggest'])->middleware('throttle:120,1')->name('rooms.suggest')   // before /rooms/{id}
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class]);
Route::get('/rooms/{id}', [RoomController::class, 'show'])->name('rooms.show');
Route::post('/rooms/apply', [RoomApplicationController::class, 'store'])->middleware('throttle:20,1')->name('rooms.apply');
Route::view('/how-it-works', 'how-it-works')->name('how');   // new: the steps for tenants and landlords, in plain words

// Login / logout (login.php, logout.php)
Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');
Route::match(['get', 'post'], '/logout', [LoginController::class, 'logout'])->name('logout');

// Registration (registration.php)
Route::get('/register', [RegisterController::class, 'show'])->name('register');
Route::post('/register', [RegisterController::class, 'store'])->name('register.store');

// Email verification (new feature). The link in the email works even when not logged in.
Route::middleware(['auth', 'account.active'])->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1')->name('verification.send');
});
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');

// Account page: details, email verification and password in one place. Any active logged-in user.
Route::middleware(['auth', 'account.active'])->group(function () {
    Route::get('/account', [AccountController::class, 'show'])->name('account');
    Route::post('/account/password', [AccountController::class, 'updatePassword'])->middleware('throttle:6,1')->name('account.password');
    Route::get('/account/permit/{id}', [AccountController::class, 'permit'])->whereNumber('id')->name('account.permit.show');   // owner or admin only
    Route::get('/account/documents/{id}/{type}', [AccountController::class, 'document'])->whereNumber('id')->where('type', '[a-z_]+')->name('account.documents.show');   // owner or admin only
    Route::get('/account/valid-id/{id}', [AccountController::class, 'validId'])->whereNumber('id')->name('account.valid-id.show');   // tenant, admin, their landlord

    // Filling in your details needs a verified email first.
    Route::middleware('verified')->group(function () {
        Route::post('/account/profile', [AccountController::class, 'updateProfile'])->middleware('throttle:10,1')->name('account.profile');
        Route::post('/account/photo', [AccountController::class, 'updatePhoto'])->middleware('throttle:10,1')->name('account.photo');
        Route::post('/account/photo/remove', [AccountController::class, 'removePhoto'])->name('account.photo.remove');
        Route::post('/account/permit', [AccountController::class, 'uploadPermit'])->middleware('throttle:10,1')->name('account.permit');
        Route::post('/account/documents/{type}', [AccountController::class, 'uploadDocument'])->where('type', '[a-z_]+')->middleware('throttle:10,1')->name('account.documents.upload');
        Route::post('/account/valid-id', [AccountController::class, 'uploadValidId'])->middleware('throttle:10,1')->name('account.valid-id');
    });
});

// New: messages about one application, between the tenant who applied and the room's landlord (JSON).
// Only those two people get an answer (checked in the controller); sending and reporting need a verified email.
// Also about one running contract (/messages/tenancy/{tenancy}): only its tenant and the room's owner.
Route::middleware(['auth', 'account.active'])->prefix('messages')->name('messages.')->group(function () {
    Route::get('/tenancy/{tenancy}', [MessageController::class, 'tenancyIndex'])->whereNumber('tenancy')->middleware('throttle:120,1')->name('tenancy.index');
    Route::get('/{application}', [MessageController::class, 'index'])->whereNumber('application')->middleware('throttle:120,1')->name('index');
    Route::middleware('verified')->group(function () {
        Route::post('/tenancy/{tenancy}', [MessageController::class, 'tenancyStore'])->whereNumber('tenancy')->middleware('throttle:messages')->name('tenancy.store');
        Route::post('/{application}', [MessageController::class, 'store'])->whereNumber('application')->middleware('throttle:messages')->name('store');
        Route::post('/report/{message}', [MessageController::class, 'report'])->whereNumber('message')->middleware('throttle:20,1')->name('report');
    });
});

// New: the bell in the top bar. Only the person's own notices; the list is loaded when the bell opens (JSON).
Route::middleware(['auth', 'account.active'])->prefix('notices')->name('notices.')->group(function () {
    Route::get('/', [NoticeController::class, 'index'])->middleware('throttle:60,1')->name('index');
    Route::post('/read', [NoticeController::class, 'readAll'])->middleware('throttle:30,1')->name('read');
    Route::get('/{id}', [NoticeController::class, 'open'])->where('id', '[0-9a-fA-F-]{36}')->name('open');   // marks it read, then goes to its page
});

// Printable rental agreement: the tenant, the room's landlord and admins (checked in the controller).
Route::get('/contracts/{tenancy}', [ContractController::class, 'show'])->middleware(['auth', 'account.active'])->whereNumber('tenancy')->name('contracts.show');
// The tenant of the contract accepts it ("I agree"); checked again in the controller.
Route::post('/contracts/{tenancy}/accept', [ContractController::class, 'accept'])->middleware(['role:tenant', 'verified', 'throttle:10,1'])->whereNumber('tenancy')->name('contracts.accept');

// Forgot password (forgot_password.php + the missing verify_otp step + new password)
Route::get('/forgot-password', [ForgotPasswordController::class, 'showEmailForm'])->name('password.request');
Route::post('/forgot-password', [ForgotPasswordController::class, 'sendCode'])->middleware('throttle:5,1')->name('password.email');
Route::get('/verify-otp', [ForgotPasswordController::class, 'showCodeForm'])->name('password.otp');
Route::post('/verify-otp', [ForgotPasswordController::class, 'checkCode'])->middleware('throttle:10,1')->name('password.otp.check');
Route::get('/reset-password', [ForgotPasswordController::class, 'showResetForm'])->name('password.reset');
Route::post('/reset-password', [ForgotPasswordController::class, 'reset'])->name('password.update');

// Tenant dashboard (tenant_dashboard.php)
Route::middleware('role:tenant')->group(function () {
    Route::get('/tenant/dashboard', [TenantDashboardController::class, 'index'])->name('tenant.dashboard');   // tenant_dashboard.php: My room
    // New: the tenant's own pages (top tabs Payments, Repairs, Applications).
    Route::get('/tenant/payments', [TenantDashboardController::class, 'payments'])->name('tenant.payments');
    Route::get('/tenant/payment-history', [TenantDashboardController::class, 'paymentHistory'])->name('tenant.payment-history');
    Route::get('/tenant/maintenance', [TenantDashboardController::class, 'maintenance'])->name('tenant.maintenance');
    Route::get('/tenant/bills', [TenantBillController::class, 'tenantIndex'])->name('tenant.bills');
    Route::get('/tenant/repairs', [TenantDashboardController::class, 'repairs'])->name('tenant.repairs');
    Route::get('/tenant/applications', [TenantDashboardController::class, 'applications'])->name('tenant.applications');

    // New: tenant forms (need a verified email).
    Route::middleware('verified')->group(function () {
        Route::post('/tenant/maintenance', [TenantRequestController::class, 'storeMaintenance'])->name('tenant.maintenance.store');
        Route::post('/tenant/payments', [TenantRequestController::class, 'storePayment'])->name('tenant.payments.store');
        Route::post('/tenant/notifications/read', [TenantDashboardController::class, 'markNotificationsRead'])->name('tenant.notifications.read');
        // New: the tenant's own applications (cancel, viewing time).
        Route::middleware('throttle:20,1')->whereNumber('id')->group(function () {
            Route::post('/tenant/applications/{id}/cancel', [TenantApplicationController::class, 'cancel'])->name('tenant.applications.cancel');
            Route::post('/tenant/applications/{id}/viewing/accept', [TenantApplicationController::class, 'acceptViewing'])->name('tenant.applications.viewing.accept');
            Route::post('/tenant/applications/{id}/viewing/propose', [TenantApplicationController::class, 'proposeViewing'])->name('tenant.applications.viewing.propose');
        });
    });
});

// Landlord dashboard (landlord_dashboard.php). Looking is allowed; changing anything needs a verified email.
Route::middleware('role:landlord,sublessor')->prefix('landlord')->name('landlord.')->group(function () {
    Route::get('/dashboard', [LandlordController::class, 'index'])->name('dashboard');
    Route::get('/maintenance', [MaintenanceController::class, 'index'])->name('maintenance');   // maintenance.php
    Route::get('/bills', [TenantBillController::class, 'landlordIndex'])->name('bills');
    Route::get('/tenants', [LandlordTenantController::class, 'page'])->name('tenants');   // new: my current tenants
    Route::get('/applicants', [LandlordTenantController::class, 'applicantsPage'])->name('applicants');   // new: everyone who applied to my rooms
    Route::get('/contract', [LandlordContractController::class, 'template'])->name('contract');   // new: my contract format
    Route::get('/contract/preview', [LandlordContractController::class, 'preview'])->name('contract.preview');
    Route::get('/contracts/{tenancy}/edit', [LandlordContractController::class, 'edit'])->whereNumber('tenancy')->name('contracts.edit');

    Route::middleware('verified')->group(function () {
        Route::get('/payments', [LandlordFinanceController::class, 'index'])->name('finance');
        Route::get('/payments/print', [LandlordFinanceController::class, 'print'])->name('finance.print');
        Route::get('/payments/export.pdf', [LandlordFinanceController::class, 'downloadPdf'])->name('finance.export.pdf');
        Route::get('/payments/export.csv', [LandlordFinanceController::class, 'downloadCsv'])->name('finance.export.csv');
        Route::post('/payments/{payment}/verify', [LandlordFinanceController::class, 'verify'])->whereNumber('payment')->name('payments.verify');
        Route::get('/transactions', [LandlordTransactionController::class, 'index'])->name('transactions');
        Route::get('/transactions/print', [LandlordTransactionController::class, 'print'])->name('transactions.print');
        Route::get('/transactions/export.pdf', [LandlordTransactionController::class, 'downloadPdf'])->name('transactions.export.pdf');
        Route::get('/transactions/export.csv', [LandlordTransactionController::class, 'downloadCsv'])->name('transactions.export.csv');
        Route::post('/transactions', [LandlordTransactionController::class, 'store'])->name('transactions.store');
        Route::post('/transactions/{transaction}/paid', [LandlordTransactionController::class, 'markPaid'])->where('transaction', '[0-9]{6}-RM[0-9]+')->name('transactions.paid');

        Route::post('/rooms', [LandlordController::class, 'store'])->name('rooms.store');
        Route::post('/maintenance/status', [MaintenanceController::class, 'updateStatus'])->name('maintenance.status');
        Route::post('/bills', [TenantBillController::class, 'store'])->name('bills.store');
        Route::post('/bills/{bill}/paid', [TenantBillController::class, 'markPaid'])->whereNumber('bill')->name('bills.paid');
        Route::post('/rooms/update', [LandlordController::class, 'update'])->name('rooms.update');
        Route::post('/rooms/delete', [LandlordController::class, 'destroy'])->name('rooms.delete');
        Route::post('/rooms/images', [LandlordController::class, 'images'])->name('rooms.images');
        Route::post('/rooms/images/delete', [LandlordController::class, 'destroyImage'])->name('rooms.images.delete');

        Route::post('/rooms/tenants', [LandlordTenantController::class, 'roomTenants'])->name('rooms.tenants');
        Route::post('/rooms/applicants', [LandlordTenantController::class, 'applicants'])->name('rooms.applicants');
        Route::post('/contract', [LandlordContractController::class, 'saveTemplate'])->name('contract.save');
        Route::post('/contracts/{tenancy}/edit', [LandlordContractController::class, 'update'])->whereNumber('tenancy')->name('contracts.update');
        Route::post('/tenants/assign', [LandlordTenantController::class, 'assign'])->name('tenants.assign');
        Route::post('/tenants/remove', [LandlordTenantController::class, 'remove'])->name('tenants.remove');
        Route::post('/applications/verify', [LandlordTenantController::class, 'verify'])->name('applications.verify');
        Route::post('/applications/reject', [LandlordTenantController::class, 'reject'])->name('applications.reject');
        // New: the viewing time an applicant asked for (confirm it, or pick another time).
        Route::post('/applications/viewing/confirm', [LandlordTenantController::class, 'confirmViewing'])->middleware('throttle:30,1')->name('applications.viewing.confirm');
        Route::post('/applications/viewing/propose', [LandlordTenantController::class, 'proposeViewing'])->middleware('throttle:30,1')->name('applications.viewing.propose');
        Route::post('/notifications/read', [LandlordController::class, 'markNotificationsRead'])->name('notifications.read');
    });
});

// Admin is for platform operations, not landlord financial/property reporting.
Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/messages', [AdminMessageReportController::class, 'index'])->name('messages');

    Route::middleware('verified')->group(function () {
        Route::post('/users/{id}/approve', [AdminDashboardController::class, 'approveUser'])->whereNumber('id')->name('users.approve');
        Route::post('/users/{id}/reject', [AdminDashboardController::class, 'rejectUser'])->whereNumber('id')->name('users.reject');
        Route::post('/users/{id}/suspend', [AdminDashboardController::class, 'suspendAccount'])->whereNumber('id')->name('users.suspend');
        Route::post('/users/{id}/resume', [AdminDashboardController::class, 'resumeAccount'])->whereNumber('id')->name('users.resume');
        Route::post('/message-reports/{id}/dismiss', [AdminMessageReportController::class, 'dismiss'])->whereNumber('id')->name('messages.dismiss');
    });

    // Old admin URLs no longer expose operational reporting or tenancy-management tools.
    Route::get('/tenants', fn () => redirect()->route('admin.dashboard'))->name('tenants');
    Route::get('/finance', fn () => redirect()->route('admin.dashboard'))->name('finance');
    Route::get('/maintenance', fn () => redirect()->route('admin.dashboard'))->name('maintenance');
    Route::get('/transactions/export.pdf', fn () => redirect()->route('admin.dashboard'))->name('transactions.export.pdf');
    Route::get('/transactions/print', fn () => redirect()->route('admin.dashboard'))->name('transactions.print');
    Route::get('/transactions/export.csv', fn () => redirect()->route('admin.dashboard'))->name('transactions.export.csv');
    Route::get('/transactions/{path?}', fn () => redirect()->route('admin.dashboard'))->where('path', '.*');
});

Route::get('/maintenance-requests/{requestId}/photo', [MaintenancePhotoController::class, 'show'])->middleware(['auth', 'account.active'])->whereNumber('requestId')->name('maintenance.photo');

// Old addresses keep working (bookmarks, old links).
Route::permanentRedirect('/index.php', '/');
Route::get('/rooms.php', function (Request $request) {
    $name = trim((string) $request->query('name', ''));       // rooms.php?name=... search
    return redirect()->route('rooms.index', $name !== '' ? ['name' => $name] : [], 301);
});
Route::get('/room_detail.php', fn (Request $request) => redirect()->route('rooms.show', (int) $request->query('id', 0), 301));
Route::get('/tenant_dashboard.php', fn () => redirect()->route('tenant.dashboard', [], 301));
Route::get('/landlord_dashboard.php', fn () => redirect()->route('landlord.dashboard', [], 301));
Route::get('/report.php', fn (Request $request) => redirect()->route($request->user()?->isOwner() ? 'landlord.transactions' : ($request->user()?->role === 'admin' ? 'admin.dashboard' : 'login')));
Route::get('/maintainance.php', fn (Request $request) => redirect()->route($request->user()?->isOwner() ? 'landlord.maintenance' : ($request->user()?->role === 'admin' ? 'admin.dashboard' : 'login')));
Route::get('/tenants.php', fn (Request $request) => redirect()->route($request->user()?->isOwner() ? 'landlord.tenants' : ($request->user()?->role === 'admin' ? 'admin.dashboard' : 'login')));
Route::get('/admin_dashboard.php', fn () => redirect()->route('admin.dashboard', [], 301));
Route::get('/maintenance.php', fn () => redirect()->route('landlord.maintenance', [], 301));
Route::permanentRedirect('/login.php', '/login');
Route::permanentRedirect('/logout.php', '/logout');
Route::permanentRedirect('/forgot_password.php', '/forgot-password');
Route::permanentRedirect('/verify_otp.php', '/verify-otp');
Route::get('/registration.php', function (Request $request) {
    $query = $request->getQueryString();          // keeps ?role=landlord&plan=... from old pricing links
    return redirect('/register' . ($query ? '?' . $query : ''), 301);
});
