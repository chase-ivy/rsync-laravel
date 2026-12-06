<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminFeedbackController;
use App\Http\Controllers\Admin\AdminReportController;
use App\Http\Controllers\Admin\AdminFinanceController;
use App\Http\Controllers\Admin\AdminMaintenanceController;
use App\Http\Controllers\Admin\AdminMessageReportController;
use App\Http\Controllers\Admin\AdminTenantController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LandlordContractController;
use App\Http\Controllers\LandlordController;
use App\Http\Controllers\LandlordTenantController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\RoomApplicationController;
use App\Http\Controllers\RoomInquiryController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\TenantApplicationController;
use App\Http\Controllers\TenantDashboardController;
use App\Http\Controllers\TenantRequestController;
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
// New: a visitor can look at a room and ask its landlord a question without an account.
Route::post('/rooms/{id}/inquire', [RoomInquiryController::class, 'store'])->whereNumber('id')->middleware('throttle:5,1')->name('rooms.inquire');
// New: ratings and feedback. Reading is public; writing needs a verified account (the controller checks who may rate what).
Route::get('/feedback', [ReviewController::class, 'site'])->name('feedback');
Route::post('/reviews', [ReviewController::class, 'store'])->middleware(['auth', 'verified', 'throttle:10,1'])->name('reviews.store');
// New: a tenant reports a listing or its landlord to the admin.
Route::post('/reports', [ReportController::class, 'store'])->middleware(['auth', 'verified', 'throttle:5,1'])->name('reports.store');
Route::view('/how-it-works', 'how-it-works')->name('how');   // new: the steps for tenants and landlords, in plain words

// Login / logout (login.php, logout.php)
Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');
Route::get('/logout', [LoginController::class, 'confirmLogout'])->name('logout.confirm');   // "Log out?" page (Cancel / Log out)
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// Registration (registration.php)
Route::get('/register', [RegisterController::class, 'show'])->name('register');
Route::post('/register', [RegisterController::class, 'store'])->name('register.store');

// Email verification (new feature). The link in the email works even when not logged in.
Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1')->name('verification.send');
});
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');

// Account page: details, email verification and password in one place. Any logged-in user.
Route::middleware('auth')->group(function () {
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
Route::middleware('auth')->prefix('messages')->name('messages.')->group(function () {
    Route::get('/tenancy/{tenancy}', [MessageController::class, 'tenancyIndex'])->whereNumber('tenancy')->middleware('throttle:120,1')->name('tenancy.index');
    Route::get('/{application}', [MessageController::class, 'index'])->whereNumber('application')->middleware('throttle:120,1')->name('index');
    Route::middleware('verified')->group(function () {
        Route::post('/tenancy/{tenancy}', [MessageController::class, 'tenancyStore'])->whereNumber('tenancy')->middleware('throttle:messages')->name('tenancy.store');
        Route::post('/{application}', [MessageController::class, 'store'])->whereNumber('application')->middleware('throttle:messages')->name('store');
        Route::post('/report/{message}', [MessageController::class, 'report'])->whereNumber('message')->middleware('throttle:20,1')->name('report');
    });
});

// New: the bell in the top bar. Only the person's own notices; the list is loaded when the bell opens (JSON).
Route::middleware('auth')->prefix('notices')->name('notices.')->group(function () {
    Route::get('/', [NoticeController::class, 'index'])->middleware('throttle:60,1')->name('index');
    Route::post('/read', [NoticeController::class, 'readAll'])->middleware('throttle:30,1')->name('read');
    Route::get('/{id}', [NoticeController::class, 'open'])->where('id', '[0-9a-fA-F-]{36}')->name('open');   // marks it read, then goes to its page
});

// Printable rental agreement: the tenant, the room's landlord and admins (checked in the controller).
Route::get('/contracts/{tenancy}', [ContractController::class, 'show'])->middleware('auth')->whereNumber('tenancy')->name('contracts.show');
Route::get('/contracts/{tenancy}/download', [ContractController::class, 'download'])->middleware(['auth', 'throttle:20,1'])->whereNumber('tenancy')->name('contracts.download');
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
    Route::get('/tenant/repairs', [TenantDashboardController::class, 'repairs'])->name('tenant.repairs');
    Route::get('/tenant/applications', [TenantDashboardController::class, 'applications'])->name('tenant.applications');

    // New: tenant forms (need a verified email).
    Route::middleware('verified')->group(function () {
        Route::post('/tenant/maintenance', [TenantRequestController::class, 'storeMaintenance'])->name('tenant.maintenance.store');
        Route::post('/tenant/payments', [TenantRequestController::class, 'storePayment'])->name('tenant.payments.store');
        Route::post('/tenant/maintenance/{id}/cancel', [TenantRequestController::class, 'cancelMaintenance'])->whereNumber('id')->middleware('throttle:20,1')->name('tenant.maintenance.cancel');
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
    Route::get('/tenants', [LandlordTenantController::class, 'page'])->name('tenants');   // new: my current tenants
    Route::get('/subscription', [SubscriptionController::class, 'show'])->name('subscription');   // new: my plan
    Route::get('/reviews', [ReviewController::class, 'landlord'])->name('reviews');   // new: ratings of my rooms and of me
    Route::get('/applicants', [LandlordTenantController::class, 'applicantsPage'])->name('applicants');   // new: everyone who applied to my rooms
    Route::get('/contract', [LandlordContractController::class, 'template'])->name('contract');   // new: my contract format
    Route::get('/contract/preview', [LandlordContractController::class, 'preview'])->name('contract.preview');
    Route::get('/contracts/{tenancy}/edit', [LandlordContractController::class, 'edit'])->whereNumber('tenancy')->name('contracts.edit');

    Route::middleware('verified')->group(function () {
        Route::post('/subscription/subscribe', [SubscriptionController::class, 'subscribe'])->middleware('throttle:10,1')->name('subscription.subscribe');
        Route::post('/subscription/upgrade', [SubscriptionController::class, 'upgrade'])->middleware('throttle:10,1')->name('subscription.upgrade');
        Route::post('/subscription/downgrade', [SubscriptionController::class, 'downgrade'])->middleware('throttle:10,1')->name('subscription.downgrade');
        Route::post('/subscription/cancel', [SubscriptionController::class, 'cancel'])->middleware('throttle:10,1')->name('subscription.cancel');
        Route::post('/rooms', [LandlordController::class, 'store'])->name('rooms.store');
        Route::post('/maintenance/status', [MaintenanceController::class, 'updateStatus'])->name('maintenance.status');
        Route::post('/rooms/update', [LandlordController::class, 'update'])->name('rooms.update');
        Route::post('/rooms/delete', [LandlordController::class, 'destroy'])->name('rooms.delete');
        Route::post('/rooms/status', [LandlordController::class, 'setStatus'])->name('rooms.status');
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

// Admin (admin_dashboard.php). Only admins; actions need a verified email.
Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/tenants', [AdminTenantController::class, 'index'])->name('tenants');   // tenants.php
    Route::get('/finance', [AdminFinanceController::class, 'index'])->name('finance');   // report.php
    Route::get('/maintenance', [AdminMaintenanceController::class, 'index'])->name('maintenance');   // maintainance.php
    Route::get('/messages', [AdminMessageReportController::class, 'index'])->name('messages');   // new: reported messages
    Route::get('/feedback', [AdminFeedbackController::class, 'index'])->name('feedback');   // new: ratings and feedback
    Route::get('/reports', [AdminReportController::class, 'index'])->name('reports');   // new: reported listings and landlords

    Route::middleware('verified')->group(function () {
        Route::post('/users/{id}/approve', [AdminDashboardController::class, 'approveUser'])->whereNumber('id')->name('users.approve');
        Route::post('/users/{id}/reject', [AdminDashboardController::class, 'rejectUser'])->whereNumber('id')->name('users.reject');
        Route::post('/users/{id}/suspend', [AdminDashboardController::class, 'suspendAccount'])->whereNumber('id')->name('users.suspend');
        Route::post('/users/{id}/resume', [AdminDashboardController::class, 'resumeAccount'])->whereNumber('id')->name('users.resume');
        Route::post('/payments/{id}/verify', [AdminDashboardController::class, 'verifyPayment'])->whereNumber('id')->name('payments.verify');
        Route::post('/payments/{id}/reject', [AdminDashboardController::class, 'rejectPayment'])->whereNumber('id')->name('payments.reject');
        Route::post('/contracts/update', [AdminTenantController::class, 'updateContract'])->name('contracts.update');
        Route::post('/contracts/status', [AdminTenantController::class, 'updateStatus'])->name('contracts.status');
        Route::post('/transactions', [AdminFinanceController::class, 'store'])->name('transactions.store');
        Route::post('/transactions/paid', [AdminFinanceController::class, 'markPaid'])->name('transactions.paid');
        Route::post('/maintenance/status', [AdminMaintenanceController::class, 'updateStatus'])->name('maintenance.status');
        Route::post('/reports/{id}/status', [AdminReportController::class, 'status'])->whereNumber('id')->name('reports.status');
        Route::post('/feedback/{id}/delete', [AdminFeedbackController::class, 'destroy'])->whereNumber('id')->name('feedback.delete');
        Route::post('/message-reports/{id}/dismiss', [AdminMessageReportController::class, 'dismiss'])->whereNumber('id')->name('messages.dismiss');
    });
});

// Old addresses keep working (bookmarks, old links).
Route::permanentRedirect('/index.php', '/');
Route::get('/rooms.php', function (Request $request) {
    $name = trim((string) $request->query('name', ''));       // rooms.php?name=... search
    return redirect()->route('rooms.index', $name !== '' ? ['name' => $name] : [], 301);
});
Route::get('/room_detail.php', fn (Request $request) => redirect()->route('rooms.show', (int) $request->query('id', 0), 301));
Route::get('/tenant_dashboard.php', fn () => redirect()->route('tenant.dashboard', [], 301));
Route::get('/landlord_dashboard.php', fn () => redirect()->route('landlord.dashboard', [], 301));
Route::get('/report.php', fn () => redirect()->route('admin.finance', [], 301));
Route::get('/maintainance.php', fn () => redirect()->route('admin.maintenance', [], 301));
Route::get('/tenants.php', fn () => redirect()->route('admin.tenants', [], 301));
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
