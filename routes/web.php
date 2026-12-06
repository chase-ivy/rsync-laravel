<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountDataController;
use App\Http\Controllers\Admin\AdminAccountController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminFeedbackController;
use App\Http\Controllers\Admin\AdminReportController;
use App\Http\Controllers\Admin\AdminActivityController;
use App\Http\Controllers\Admin\AdminDeletionController;
use App\Http\Controllers\Admin\AdminMessageReportController;
use App\Http\Controllers\Admin\AdminSubscriptionController;
use App\Http\Controllers\Admin\AdminVerificationController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BillCronController;
use App\Http\Controllers\ChecklistController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LandlordBillController;
use App\Http\Controllers\LandlordContractController;
use App\Http\Controllers\LandlordController;
use App\Http\Controllers\LandlordFinanceController;
use App\Http\Controllers\LandlordTenantController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\MaintenanceImageController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\RoomApplicationController;
use App\Http\Controllers\RoomInquiryController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\TenantApplicationController;
use App\Http\Controllers\TenantBillController;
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
Route::view('/how-it-works', 'how-it-works')->name('how');
// Phase A (Data Privacy Act): the Terms and conditions and the Privacy notice, linked in every footer and at sign-up.
Route::view('/terms', 'legal.terms')->name('terms');
Route::view('/privacy', 'legal.privacy')->name('privacy');   // new: the steps for tenants and landlords, in plain words

// New: the daily bill job for an outside scheduler (docs/BILLS.md). Only with the secret BILLS_CRON_TOKEN; else 404.
Route::post('/cron/bills', [BillCronController::class, 'run'])->middleware('throttle:6,1')->name('cron.bills')
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class]);
// Any other method answers 404 as well (not 405), so trying GET can't reveal that the address exists.
Route::match(['GET', 'HEAD', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], '/cron/bills', fn () => abort(404))
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class]);

// Login / logout (login.php, logout.php)
Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1')->name('login.attempt');   // per IP, on top of the per-email lock
// Log out only with a form (POST + CSRF token), so another site cannot log people out with a link (review L1).
// GET /logout shows a small page with the Log out button.
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
Route::get('/logout', [LoginController::class, 'confirmLogout'])->name('logout.confirm');

// Registration (registration.php)
Route::get('/register', [RegisterController::class, 'show'])->name('register');
Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:5,1')->name('register.store');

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
    Route::get('/maintenance-images/{image}', [MaintenanceImageController::class, 'show'])->whereNumber('image')->middleware('throttle:240,1')->name('maintenance.images.show');   // repair photo: its tenant, the room's landlord, admins

    // Filling in your details needs a verified email first.
    Route::middleware('verified')->group(function () {
        Route::post('/account/profile', [AccountController::class, 'updateProfile'])->middleware('throttle:10,1')->name('account.profile');
        Route::post('/account/photo', [AccountController::class, 'updatePhoto'])->middleware('throttle:10,1')->name('account.photo');
        Route::post('/account/photo/remove', [AccountController::class, 'removePhoto'])->name('account.photo.remove');
        Route::post('/account/permit', [AccountController::class, 'uploadPermit'])->middleware('throttle:10,1')->name('account.permit');
        Route::post('/account/documents/{type}', [AccountController::class, 'uploadDocument'])->where('type', '[a-z_]+')->middleware('throttle:10,1')->name('account.documents.upload');
        Route::post('/account/valid-id', [AccountController::class, 'uploadValidId'])->middleware('throttle:10,1')->name('account.valid-id');
    });

    // Phase A (Data Privacy Act): download my data (JSON) and ask for the account to be deleted.
    Route::get('/account/my-data.json', [AccountDataController::class, 'download'])->middleware('throttle:5,1')->name('account.data');
    Route::post('/account/deletion', [AccountDataController::class, 'requestDeletion'])->middleware('throttle:5,1')->name('account.deletion');
    Route::post('/account/deletion/cancel', [AccountDataController::class, 'cancelDeletion'])->middleware('throttle:5,1')->name('account.deletion.cancel');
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
// The tenant of the contract accepts it ("I agree"); checked again in the controller.
Route::post('/contracts/{tenancy}/accept', [ContractController::class, 'accept'])->middleware(['role:tenant', 'verified', 'throttle:10,1'])->whereNumber('tenancy')->name('contracts.accept');
// New: ending a contract early (ported from repair-reports/contracts). Only its tenant and the room's landlord (checked
// in the controller): ask, confirm, or withdraw. Needs a verified email.
Route::middleware(['auth', 'verified', 'throttle:10,1'])->whereNumber('tenancy')->group(function () {
    Route::post('/contracts/{tenancy}/termination', [ContractController::class, 'requestTermination'])->name('contracts.termination.request');
    Route::post('/contracts/{tenancy}/termination/confirm', [ContractController::class, 'confirmTermination'])->name('contracts.termination.confirm');
    Route::post('/contracts/{tenancy}/termination/withdraw', [ContractController::class, 'withdrawTermination'])->name('contracts.termination.withdraw');
});

// Phase B: the move-in checklist of a contract. Only its tenant and the room's landlord (checked in the controller;
// admins and everyone else get 403, photos 404). Changing it needs a verified email.
Route::middleware('auth')->whereNumber('tenancy')->group(function () {
    Route::get('/contracts/{tenancy}/checklist', [ChecklistController::class, 'show'])->name('checklists.show');
    Route::middleware(['verified', 'throttle:20,1'])->group(function () {
        Route::post('/contracts/{tenancy}/checklist', [ChecklistController::class, 'save'])->name('checklists.save');
        Route::post('/contracts/{tenancy}/checklist/submit', [ChecklistController::class, 'submit'])->name('checklists.submit');
        Route::post('/contracts/{tenancy}/checklist/acknowledge', [ChecklistController::class, 'acknowledge'])->name('checklists.acknowledge');
    });
});
Route::get('/checklist-photos/{photo}', [ChecklistController::class, 'photo'])->middleware(['auth', 'throttle:240,1'])->whereNumber('photo')->name('checklists.photos.show');
Route::post('/checklist-photos/{photo}/delete', [ChecklistController::class, 'deletePhoto'])->middleware(['auth', 'verified', 'throttle:20,1'])->whereNumber('photo')->name('checklists.photos.delete');

// Forgot password (forgot_password.php + the missing verify_otp step + new password)
Route::get('/forgot-password', [ForgotPasswordController::class, 'showEmailForm'])->name('password.request');
Route::post('/forgot-password', [ForgotPasswordController::class, 'sendCode'])->middleware('throttle:5,1')->name('password.email');
Route::get('/verify-otp', [ForgotPasswordController::class, 'showCodeForm'])->name('password.otp');
Route::post('/verify-otp', [ForgotPasswordController::class, 'checkCode'])->middleware('throttle:10,1')->name('password.otp.check');
Route::get('/reset-password', [ForgotPasswordController::class, 'showResetForm'])->name('password.reset');
Route::post('/reset-password', [ForgotPasswordController::class, 'reset'])->middleware('throttle:10,1')->name('password.update');

// Tenant dashboard (tenant_dashboard.php)
Route::middleware('role:tenant')->group(function () {
    Route::get('/tenant/dashboard', [TenantDashboardController::class, 'index'])->name('tenant.dashboard');   // tenant_dashboard.php: My room
    // New: the tenant's own pages (top tabs Payments, Repairs, Applications).
    Route::get('/tenant/payments', [TenantDashboardController::class, 'payments'])->name('tenant.payments');
    Route::get('/tenant/repairs', [TenantDashboardController::class, 'repairs'])->name('tenant.repairs');
    Route::get('/tenant/applications', [TenantDashboardController::class, 'applications'])->name('tenant.applications');

    // New: tenant forms (need a verified email).
    Route::middleware('verified')->group(function () {
        Route::post('/tenant/maintenance', [TenantRequestController::class, 'storeMaintenance'])->middleware('throttle:10,1')->name('tenant.maintenance.store');
        Route::post('/tenant/payments', [TenantRequestController::class, 'storePayment'])->middleware('throttle:10,1')->name('tenant.payments.store');
        Route::post('/tenant/notifications/read', [TenantDashboardController::class, 'markNotificationsRead'])->name('tenant.notifications.read');
        // New: "I've paid" on a bill; the landlord is told and confirms it (only the tenant's own bills).
        Route::post('/tenant/bills/{id}/paid', [TenantBillController::class, 'reportPaid'])->whereNumber('id')->middleware('throttle:20,1')->name('tenant.bills.paid');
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
    Route::get('/bills', [LandlordBillController::class, 'index'])->name('bills');   // new: rent and utility bills of my tenants
    Route::get('/subscription', [SubscriptionController::class, 'show'])->name('subscription');   // new: my plan
    Route::get('/reviews', [ReviewController::class, 'landlord'])->name('reviews');   // new: ratings of my rooms and of me
    Route::get('/applicants', [LandlordTenantController::class, 'applicantsPage'])->name('applicants');   // new: everyone who applied to my rooms
    Route::get('/contracts', [LandlordContractController::class, 'index'])->name('contracts');   // new: all my contracts, current and past
    // New: Money (ported from feature/lease-admin-update): tenant payments and my transaction records, only of my rooms.
    Route::get('/finance', [LandlordFinanceController::class, 'payments'])->name('finance');
    Route::get('/transactions', [LandlordFinanceController::class, 'transactions'])->name('transactions');
    Route::middleware('throttle:20,1')->group(function () {
        Route::get('/finance/export.csv', [LandlordFinanceController::class, 'csv'])->defaults('tab', 'payments')->name('finance.export.csv');
        Route::get('/finance/report', [LandlordFinanceController::class, 'report'])->defaults('tab', 'payments')->name('finance.report');
        Route::get('/transactions/export.csv', [LandlordFinanceController::class, 'csv'])->defaults('tab', 'transactions')->name('transactions.export.csv');
        Route::get('/transactions/report', [LandlordFinanceController::class, 'report'])->defaults('tab', 'transactions')->name('transactions.report');
    });
    Route::get('/contract', [LandlordContractController::class, 'template'])->name('contract');   // new: my contract format
    Route::get('/contract/preview', [LandlordContractController::class, 'preview'])->name('contract.preview');
    Route::get('/contracts/{tenancy}/edit', [LandlordContractController::class, 'edit'])->whereNumber('tenancy')->name('contracts.edit');

    Route::middleware('verified')->group(function () {
        Route::post('/subscription/subscribe', [SubscriptionController::class, 'subscribe'])->middleware('throttle:10,1')->name('subscription.subscribe');
        Route::post('/subscription/upgrade', [SubscriptionController::class, 'upgrade'])->middleware('throttle:10,1')->name('subscription.upgrade');
        Route::post('/subscription/downgrade', [SubscriptionController::class, 'downgrade'])->middleware('throttle:10,1')->name('subscription.downgrade');
        Route::post('/subscription/cancel', [SubscriptionController::class, 'cancel'])->middleware('throttle:10,1')->name('subscription.cancel');
        Route::post('/subscription/keep', [SubscriptionController::class, 'keep'])->middleware('throttle:10,1')->name('subscription.keep');
        Route::middleware('throttle:30,1')->group(function () {
            Route::post('/payments/{payment}/verify', [LandlordFinanceController::class, 'verify'])->whereNumber('payment')->name('payments.verify');
            Route::post('/transactions', [LandlordFinanceController::class, 'store'])->name('transactions.store');
            Route::post('/transactions/{transaction}/paid', [LandlordFinanceController::class, 'markPaid'])->where('transaction', '[0-9]{6}-RM[0-9]+')->name('transactions.paid');
        });
        Route::post('/rooms', [LandlordController::class, 'store'])->name('rooms.store');
        Route::post('/maintenance/status', [MaintenanceController::class, 'updateStatus'])->name('maintenance.status');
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
        // New: bills (only for my own tenants; checked in LandlordBillController).
        Route::middleware('throttle:30,1')->group(function () {
            Route::post('/bills', [LandlordBillController::class, 'store'])->name('bills.store');
            Route::post('/bills/{id}/paid', [LandlordBillController::class, 'markPaid'])->whereNumber('id')->name('bills.paid');
            Route::post('/bills/{id}/delete', [LandlordBillController::class, 'destroy'])->whereNumber('id')->name('bills.delete');
        });
    });
});

// Admin: platform work only (Phase A). Verifications of landlords' documents, reports, reported messages, ratings,
// accounts, deletion requests, landlord plans (status only) and the activity log. Admins never see tenants' rent,
// payments, contracts, IDs or repairs. Every form (POST) writes one line in the activity log (audit.admin).
Route::middleware(['role:admin', 'audit.admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', fn () => redirect()->route('admin.dashboard'))->name('home');
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');   // the to-do home
    Route::get('/verifications', [AdminVerificationController::class, 'index'])->name('verifications');
    Route::get('/reports', [AdminReportController::class, 'index'])->name('reports');   // reported listings and landlords
    Route::get('/messages', [AdminMessageReportController::class, 'index'])->name('messages');   // reported messages
    Route::get('/feedback', [AdminFeedbackController::class, 'index'])->name('feedback');   // ratings and feedback
    Route::get('/accounts', [AdminAccountController::class, 'index'])->name('accounts');   // suspend / restore
    Route::get('/deletion-requests', [AdminDeletionController::class, 'index'])->name('deletions');
    Route::get('/subscriptions', [AdminSubscriptionController::class, 'index'])->name('subscriptions');   // landlord plans, no money
    Route::get('/activity', [AdminActivityController::class, 'index'])->name('activity');   // the audit log

    Route::middleware(['verified', 'throttle:60,1'])->group(function () {
        Route::post('/users/{id}/approve', [AdminVerificationController::class, 'approve'])->whereNumber('id')->name('users.approve');
        Route::post('/users/{id}/reject', [AdminVerificationController::class, 'reject'])->whereNumber('id')->name('users.reject');
        Route::post('/reports/{id}/status', [AdminReportController::class, 'status'])->whereNumber('id')->name('reports.status');
        Route::post('/accounts/{id}/suspend', [AdminAccountController::class, 'suspend'])->whereNumber('id')->middleware('throttle:30,1')->name('accounts.suspend');
        Route::post('/accounts/{id}/restore', [AdminAccountController::class, 'restore'])->whereNumber('id')->middleware('throttle:30,1')->name('accounts.restore');
        Route::post('/feedback/{id}/hide', [AdminFeedbackController::class, 'hide'])->whereNumber('id')->name('feedback.hide');
        Route::post('/message-reports/{id}/dismiss', [AdminMessageReportController::class, 'dismiss'])->whereNumber('id')->name('messages.dismiss');
        Route::post('/deletion-requests/{id}/approve', [AdminDeletionController::class, 'approve'])->whereNumber('id')->middleware('throttle:20,1')->name('deletions.approve');
        Route::post('/deletion-requests/{id}/refuse', [AdminDeletionController::class, 'refuse'])->whereNumber('id')->middleware('throttle:20,1')->name('deletions.refuse');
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
// report.php, maintainance.php and tenants.php were the admin's finance, repairs and tenants pages. They were removed
// in Phase A (admins do not see tenants' money, repairs or contracts), so their old addresses go to the admin home.
Route::get('/report.php', fn () => redirect()->route('admin.dashboard', [], 301));
Route::get('/maintainance.php', fn () => redirect()->route('admin.dashboard', [], 301));
Route::get('/tenants.php', fn () => redirect()->route('admin.dashboard', [], 301));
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
