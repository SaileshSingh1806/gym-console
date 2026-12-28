<?php

use App\Http\Controllers\Web\AdminController;
use App\Http\Controllers\Web\AgreementController;
use App\Http\Controllers\Web\AppController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\PayrollController;
use App\Http\Controllers\Web\PublicAgreementController;
use App\Http\Controllers\Web\PublicController;
use App\Http\Controllers\Web\PwaController;
use App\Http\Controllers\Web\StaffAttendanceController;
use App\Http\Controllers\Web\TrainerController;
use App\Http\Controllers\Web\WhatsAppController;
use Illuminate\Support\Facades\Route;

// Public app branding contains no member information; launch validates the signed-in tenant and role.
Route::get('/pwa/gym/{slug}/{role}/manifest', [PwaController::class, 'manifest'])->whereIn('role', ['member', 'trainer'])->middleware('throttle:120,1')->name('pwa.manifest');
Route::get('/pwa/gym/{slug}/{role}/icon/{size}/{purpose}', [PwaController::class, 'icon'])->whereIn('role', ['member', 'trainer'])->whereIn('size', ['180', '192', '512'])->whereIn('purpose', ['any', 'maskable'])->middleware('throttle:120,1')->name('pwa.icon');
Route::get('/pwa/gym/{slug}/{role}/startup/{width}/{height}.png', [PwaController::class, 'startup'])->whereIn('role', ['member', 'trainer'])->whereNumber(['width', 'height'])->middleware('throttle:120,1')->name('pwa.startup');
Route::get('/app/{slug}/{role}/login', [PwaController::class, 'showLogin'])->whereIn('role', ['member', 'trainer'])->name('pwa.login');
Route::post('/app/{slug}/{role}/login', [PwaController::class, 'login'])->whereIn('role', ['member', 'trainer'])->middleware('throttle:6,1')->name('pwa.login.post');
Route::get('/app/{slug}/{role}', [PwaController::class, 'launch'])->whereIn('role', ['member', 'trainer'])->name('pwa.launch');
// Preserve existing installed app launch URLs and old login bookmarks.
Route::get('/app/pwa/{slug}/{role}/login', [PwaController::class, 'redirectLegacyLogin'])->whereIn('role', ['member', 'trainer']);
Route::post('/app/pwa/{slug}/{role}/login', [PwaController::class, 'login'])->whereIn('role', ['member', 'trainer'])->middleware('throttle:6,1');
Route::get('/app/pwa/{slug}/{role}', [PwaController::class, 'redirectLegacyLaunch'])->whereIn('role', ['member', 'trainer']);
Route::post('/app/settings/pwa-branding', [PwaController::class, 'saveBranding'])->middleware(['auth', 'tenant', 'subscription.active'])->name('pwa.branding.save');

// Public Marketing Routes
Route::get('/', [PublicController::class, 'home'])->name('home');
Route::get('/features', [PublicController::class, 'features'])->name('features');
Route::get('/pricing', [PublicController::class, 'pricing'])->name('pricing');
Route::get('/about', [PublicController::class, 'about'])->name('about');
Route::get('/contact', [PublicController::class, 'contact'])->name('contact');
Route::post('/contact', [PublicController::class, 'submitContact'])->middleware('throttle:5,1')->name('contact.submit');
Route::get('/terms', [PublicController::class, 'terms'])->name('terms');
Route::get('/privacy', [PublicController::class, 'privacy'])->name('privacy');
Route::get('/refund-policy', [PublicController::class, 'refundPolicy'])->name('refund-policy');
Route::get('/shipping-policy', [PublicController::class, 'shippingPolicy'])->name('shipping-policy');
Route::get('/sitemap.xml', [PublicController::class, 'sitemap'])->name('sitemap');
Route::get('/storage/{path}', [PublicController::class, 'serveStorageFile'])->where('path', '.*')->name('storage.file');

// Public Tax Invoice / Payment Receipt (Secured with unique hash)
Route::get('/receipt/{id}/{hash}', [AppController::class, 'showPublicInvoice'])->name('app.invoices.public')->whereNumber('id');

// Public Gym Entrance QR Check-in (Scan with Phone Camera)
Route::get('/gym/{slug}/checkin', [PublicController::class, 'gymCheckin'])->name('gym.checkin');
Route::post('/gym/{slug}/checkin', [PublicController::class, 'processGymCheckin'])->name('gym.checkin.process');

// PT Session Member QR Confirmation (Scan with Phone Camera)
Route::get('/pt-session/confirm/{token}', [AppController::class, 'showPtSessionConfirm'])->name('pt-session.confirm');
Route::post('/pt-session/confirm/{token}', [AppController::class, 'submitPtSessionConfirm'])->name('pt-session.confirm.submit')->middleware('throttle:5,1');
Route::post('/pt-session/confirm/{token}/issue', [AppController::class, 'submitPtSessionIssue'])->name('pt-session.confirm.issue');

Route::get('/welcome/{token}', [\App\Http\Controllers\Web\WelcomeKitController::class, 'show'])
    ->where('token', '[a-f0-9]{64}')->middleware('throttle:60,1')->name('welcome.kit');

// Digital Member Agreement & Health Declaration (Mobile-First Signing)
Route::prefix('agreements/{token}')->group(function () {
    Route::get('/', [PublicAgreementController::class, 'show'])->name('public.agreement.show');
    Route::post('/profile/confirm', [PublicAgreementController::class, 'confirmProfile'])->name('public.agreement.profile.confirm');
    Route::post('/health', [PublicAgreementController::class, 'submitHealth'])->name('public.agreement.health.submit');
    Route::post('/sign', [PublicAgreementController::class, 'submitSignature'])->name('public.agreement.sign.submit');
    Route::get('/download', [PublicAgreementController::class, 'download'])->name('public.agreement.download');
    Route::post('/decline', [PublicAgreementController::class, 'decline'])->name('public.agreement.decline');
});

// Authentication & Onboarding Routes
Route::get('/portal/setup/{token}', [AuthController::class, 'showMemberPasswordSetup'])->name('portal.setup');
Route::post('/portal/setup/{token}', [AuthController::class, 'saveMemberPasswordSetup'])->name('portal.setup.save');
Route::post('/portal/request-link', [AuthController::class, 'requestMemberSetupLink'])->name('portal.request-link');

Route::redirect('/member/login', '/login');
Route::redirect('/trainer', '/app/trainer');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('login.post');
    Route::get('/forgot-password', [AuthController::class, 'showOwnerForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendOwnerPasswordResetLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showOwnerResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetOwnerPassword'])->middleware('throttle:5,1')->name('password.update');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.post');
    Route::get('/register/verify-otp', [AuthController::class, 'showVerifyOtp'])->name('register.verify-otp');
    Route::post('/register/verify-otp', [AuthController::class, 'verifyOtp'])->name('register.verify-otp.post');
    Route::post('/register/resend-otp', [AuthController::class, 'resendOtp'])->name('register.resend-otp');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/checkout', [AuthController::class, 'showCheckout'])->name('auth.checkout');
    Route::post('/checkout', [\App\Http\Controllers\SubscriptionPaymentController::class, 'complete'])->name('auth.checkout.process');
    Route::post('/checkout/order', [\App\Http\Controllers\SubscriptionPaymentController::class, 'createOrder'])->middleware('throttle:12,1')->name('auth.checkout.order');
    Route::post('/checkout/auto-detect', [AuthController::class, 'autoDetectPayment'])->name('auth.checkout.auto-detect');
    Route::post('/admin/leave-impersonation', [AdminController::class, 'leaveImpersonation'])->name('admin.leave-impersonation');
    Route::post('/theme-settings/save', [AppController::class, 'saveThemeSettings'])->name('theme.save');
});

// Gym Application Routes (Scoped to Active Tenant & Active Subscription)
Route::prefix('app')->middleware(['auth', 'tenant', 'subscription.active'])->group(function () {
    Route::get('/dashboard', [AppController::class, 'dashboard'])->name('app.dashboard');
    Route::post('/dashboard/revenue-target', [AppController::class, 'saveDashboardRevenueTarget'])->middleware('throttle:10,1')->name('app.dashboard.revenue-target');
    Route::post('/portal/contact-details', [AppController::class, 'updatePortalContact'])
        ->middleware('throttle:10,1')->name('app.portal.contact.update');
    Route::get('/portal', [AppController::class, 'memberPortal'])->name('app.portal');
    Route::prefix('portal/workout-logs')->name('app.portal.workout-logs.')->middleware('throttle:90,1')->group(function () {
        Route::get('/', [\App\Http\Controllers\Web\MemberWorkoutLogController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Web\MemberWorkoutLogController::class, 'store'])->name('store');
        Route::delete('/{id}', [\App\Http\Controllers\Web\MemberWorkoutLogController::class, 'destroy'])->whereNumber('id')->name('destroy');
    });

    Route::prefix('portal/fuel')->name('app.portal.fuel.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Web\FuelBarController::class, 'index'])->name('index');
        Route::get('/orders', [\App\Http\Controllers\Web\FuelBarController::class, 'history'])->name('orders');
        Route::post('/checkout', [\App\Http\Controllers\Web\FuelBarController::class, 'checkout'])->middleware('throttle:6,1')->name('checkout');
        Route::post('/{reference}/cancel', [\App\Http\Controllers\Web\FuelBarController::class, 'cancel'])->middleware('throttle:6,1')->name('cancel');
        Route::post('/{reference}/resume', [\App\Http\Controllers\Web\FuelBarController::class, 'resume'])->middleware('throttle:6,1')->name('resume');
        Route::post('/{reference}/reconcile', [\App\Http\Controllers\Web\FuelBarController::class, 'reconcile'])->middleware('throttle:6,1')->name('reconcile');
        Route::post('/{reference}/verify', [\App\Http\Controllers\Web\FuelBarController::class, 'verify'])->middleware('throttle:10,1')->name('verify');
    });
    Route::prefix('portal/supplements')->name('app.portal.supplements.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Web\SupplementController::class, 'portal'])->name('index');
        Route::post('/order', [\App\Http\Controllers\Web\SupplementController::class, 'portalOrder'])->middleware('throttle:10,1')->name('order');
    });
    Route::prefix('fuel-bar')->name('app.fuel.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Web\FuelBarController::class, 'admin'])->name('index');
        Route::post('/items/{id?}', [\App\Http\Controllers\Web\FuelBarController::class, 'saveItem'])->whereNumber('id')->middleware('throttle:20,1')->name('items.save');
        Route::post('/collection-hours', [\App\Http\Controllers\Web\FuelBarController::class, 'saveSchedule'])->middleware('throttle:10,1')->name('schedule.save');
        Route::post('/payment-account', [\App\Http\Controllers\Web\FuelBarController::class, 'configure'])->middleware('throttle:5,1')->name('configure');
        Route::post('/orders/{id}/status', [\App\Http\Controllers\Web\FuelBarController::class, 'status'])->whereNumber('id')->middleware('throttle:10,1')->name('status');
    });
    Route::prefix('supplements')->name('app.supplements.')->middleware('permission:inventory.view,inventory.edit,inventory.create')->group(function () {
        Route::get('/', [\App\Http\Controllers\Web\SupplementController::class, 'index'])->name('index');
        Route::post('/items/{id?}', [\App\Http\Controllers\Web\SupplementController::class, 'saveItem'])->whereNumber('id')->middleware('throttle:20,1')->name('items.save');
        Route::delete('/items/{id}', [\App\Http\Controllers\Web\SupplementController::class, 'deleteItem'])->whereNumber('id')->middleware('throttle:20,1')->name('items.delete');
        Route::post('/sale', [\App\Http\Controllers\Web\SupplementController::class, 'counterSale'])->middleware('throttle:20,1')->name('sale');
        Route::post('/orders/{id}/status', [\App\Http\Controllers\Web\SupplementController::class, 'updateOrderStatus'])->whereNumber('id')->middleware('throttle:20,1')->name('orders.status');
    });

    Route::middleware('feature:group_classes')->prefix('portal/sessions')->group(function () {
        Route::get('/', [\App\Http\Controllers\Web\MemberSessionController::class, 'index'])->name('app.portal.sessions');
        Route::post('/{id}/book', [\App\Http\Controllers\Web\MemberSessionController::class, 'store'])->whereNumber('id')->middleware('throttle:20,1')->name('app.portal.sessions.store');
        Route::post('/{id}/cancel', [\App\Http\Controllers\Web\MemberSessionController::class, 'cancel'])->whereNumber('id')->middleware('throttle:20,1')->name('app.portal.sessions.cancel');
    });
    Route::post('/portal/scan-checkin', [AppController::class, 'portalScanCheckin'])->name('app.portal.scan-checkin');
    Route::get('/portal/pending-pt-sessions', [AppController::class, 'portalPendingPtSessions'])->name('app.portal.pending-pt-sessions');
    Route::post('/portal/confirm-pt-session', [AppController::class, 'portalConfirmPtSession'])->name('app.portal.confirm-pt-session')->middleware('throttle:5,1');

    Route::get('/trainer/schedule-requests', [\App\Http\Controllers\Web\StaffScheduleRequestController::class,'mine'])->middleware('role:trainer')->name('trainer.schedule-requests.index');
    Route::post('/trainer/schedule-requests', [\App\Http\Controllers\Web\StaffScheduleRequestController::class,'store'])->middleware(['role:trainer','throttle:10,1'])->name('trainer.schedule-requests.store');
    Route::get('/staff/schedule-requests', [\App\Http\Controllers\Web\StaffScheduleRequestController::class,'index'])->name('app.schedule-requests.index');
    Route::post('/staff/schedule-requests/{id}/review', [\App\Http\Controllers\Web\StaffScheduleRequestController::class,'review'])->whereNumber('id')->name('app.schedule-requests.review');
    // Trainer Workspace (Mobile-First)
    Route::get('/trainer', [TrainerController::class, 'workspace'])->middleware('role:trainer,gym_manager')->name('trainer.workspace');
    Route::middleware('role:trainer')->group(function () {
        Route::get('/trainer/payslips', [\App\Http\Controllers\Web\TrainerPayslipController::class, 'index'])->name('trainer.payslips.index');
        Route::get('/trainer/payslips/{id}', [\App\Http\Controllers\Web\TrainerPayslipController::class, 'document'])->whereNumber('id')->name('trainer.payslips.document');
    });
    Route::post('/trainer/profile/update-password', [TrainerController::class, 'updatePassword'])->name('trainer.profile.update-password');
    Route::get('/trainer/measurements/members', [TrainerController::class, 'searchMeasurementMembers'])->middleware(['role:trainer', 'throttle:90,1'])->name('trainer.measurements.members');
    Route::post('/trainer/measurements/{id}', [TrainerController::class, 'storeMeasurement'])->middleware(['role:trainer', 'throttle:30,1'])->whereNumber('id')->name('trainer.measurements.store');
    Route::post('/trainer/members/{id}/measurements', [TrainerController::class, 'storeMeasurement'])->name('trainer.members.store-measurement')->whereNumber('id');
    Route::delete('/trainer/members/{id}/measurements/{measurementId}', [TrainerController::class, 'deleteMeasurement'])->name('trainer.members.delete-measurement')->whereNumber('id');
    Route::post('/trainer/members/{id}/assign-workout', [TrainerController::class, 'assignWorkout'])->name('trainer.members.assign-workout')->whereNumber('id');
    Route::post('/trainer/members/{id}/assign-diet', [TrainerController::class, 'assignDiet'])->name('trainer.members.assign-diet')->whereNumber('id');
    Route::delete('/trainer/members/{id}/workout-plan', [TrainerController::class, 'removeWorkoutPlan'])->name('trainer.members.remove-workout')->whereNumber('id');
    Route::delete('/trainer/members/{id}/diet-plan', [TrainerController::class, 'removeDietPlan'])->name('trainer.members.remove-diet')->whereNumber('id');
    Route::post('/trainer/plans/clone', [TrainerController::class, 'clonePlan'])->name('trainer.plans.clone');
    Route::post('/trainer/plans/save-template', [TrainerController::class, 'saveAsTemplate'])->middleware('role:trainer,gym_manager')->name('trainer.plans.save-template');
    Route::post('/trainer/sessions/schedule', [TrainerController::class, 'scheduleSession'])->name('trainer.sessions.schedule');
    Route::delete('/trainer/sessions/{id}/cancel-scheduled', [TrainerController::class, 'cancelScheduledSession'])->name('trainer.sessions.cancel-scheduled')->whereNumber('id');

    // 1. Members Management
    Route::middleware(['feature:members_management'])->group(function () {
        Route::get('/members', [AppController::class, 'members'])->name('app.members.index')->middleware('permission:members.view');
        Route::get('/members/export', [AppController::class, 'exportMembers'])->name('app.members.export')->middleware(['role:gym_owner', 'permission:members.view']);
        Route::get('/members/import', [AppController::class, 'importMembers'])->name('app.members.import')->middleware(['role:gym_owner', 'permission:members.create']);
        Route::get('/members/import/sample', [AppController::class, 'downloadSampleImportCsv'])->name('app.members.import.sample')->middleware(['role:gym_owner', 'permission:members.create']);
        Route::post('/members/import/preview', [AppController::class, 'previewImportMembers'])->name('app.members.import.preview')->middleware(['role:gym_owner', 'permission:members.create']);
        Route::post('/members/import/confirm', [AppController::class, 'confirmImportMembers'])->name('app.members.import.confirm')->middleware(['role:gym_owner', 'permission:members.create']);
        Route::get('/members/create', [AppController::class, 'createMember'])->name('app.members.create')->middleware('permission:members.create');
        Route::get('/members/lookup-phone', [AppController::class, 'lookupMemberPhone'])->name('app.members.lookup-phone')->middleware('permission:members.create,members.view');
        Route::post('/members/registration-preview', [\App\Http\Controllers\Web\DeskController::class,'preview'])->name('app.members.preview')->middleware(['permission:members.create','throttle:120,1']);
        Route::get('/members/inactive-visits', [\App\Http\Controllers\Web\DeskController::class,'inactive'])->name('app.members.inactive')->middleware('permission:members.view');
        Route::post('/members/{id}/welcome-kit', [\App\Http\Controllers\Web\WelcomeKitController::class, 'share'])
            ->whereNumber('id')->middleware(['permission:members.view','permission:agreements.send,members.edit','permission:payments.view','throttle:30,1'])->name('welcome.share');
        Route::post('/settings/welcome-kit', [\App\Http\Controllers\Web\WelcomeKitController::class, 'save'])
            ->middleware('role:gym_owner')->name('welcome.save');
        Route::get('/members/{id}', [AppController::class, 'showMember'])->name('app.members.show')->whereNumber('id')->middleware('permission:members.view');
        Route::get('/members/{id}/edit', [AppController::class, 'editMember'])->name('app.members.edit')->whereNumber('id')->middleware('permission:members.edit');
        Route::post('/members', [AppController::class, 'storeMember'])->name('app.members.store')->middleware('permission:members.create');
        Route::post('/members/{id}', [AppController::class, 'updateMember'])->name('app.members.update')->whereNumber('id')->middleware('permission:members.edit');
        Route::delete('/members/{id}', [AppController::class, 'deleteMember'])->name('app.members.delete')->whereNumber('id')->middleware('permission:members.delete');
        Route::post('/members/{id}/collect-fee', [AppController::class, 'collectMemberFee'])->name('app.members.collect-fee')->middleware('permission:payments.record');
        Route::post('/members/{id}/freeze', [AppController::class, 'toggleFreezeMember'])->name('app.members.freeze')->middleware('permission:members.freeze');
        Route::post('/members/{id}/add-subscription', [AppController::class, 'addMemberSubscription'])->name('app.members.add-subscription')->middleware('permission:memberships.create,memberships.edit,plans.create,plans.edit,members.create,members.edit');
        Route::post('/members/{id}/upgrade-package', [AppController::class, 'upgradeMemberPackage'])->name('app.members.upgrade-package')->whereNumber('id')->middleware('permission:memberships.edit');
        Route::post('/members/{id}/convert-pt-package', [AppController::class, 'convertPtPackage'])->name('app.members.convert-pt-package')->whereNumber('id')->middleware(['permission:pt.create', 'permission:payments.record']);
        Route::post('/members/{id}/cancel-membership', [AppController::class, 'cancelMembership'])->name('app.members.cancel-membership')->middleware('permission:memberships.edit,members.edit,members.delete');
        Route::post('/members/{id}/add-pt-package', [AppController::class, 'addPtPackage'])->name('app.members.add-pt-package')->middleware('permission:pt.create');
        Route::post('/members/{id}/enroll-class', [AppController::class, 'enrollMemberInClass'])->name('app.members.enroll-class')->middleware('permission:classes.book');
        Route::post('/members/{id}/generate-portal-link', [AppController::class, 'generateMemberPortalLink'])->name('app.members.generate-portal-link')->middleware('permission:members.edit,members.view');
        Route::post('/members/{id}/update-password', [AppController::class, 'updateMemberPassword'])->name('app.members.update-password')->middleware('permission:members.edit');
        Route::post('/members/{id}/biometric-access', [AppController::class, 'toggleMemberBiometricAccess'])->name('app.members.biometric-access')->whereNumber('id')->middleware('permission:members.edit');
        Route::post('/members/{id}/reset-portal-password', [AppController::class, 'resetMemberPortalPassword'])->whereNumber('id')->middleware(['permission:members.edit','throttle:6,1'])->name('app.members.reset-portal-password');

        // Digital Member Agreements & Health Declarations
        Route::get('/agreements', [AgreementController::class, 'index'])->name('app.agreements.index')->middleware('permission:agreements.view,members.view');
        Route::get('/agreements/settings', [AgreementController::class, 'settings'])->name('app.agreements.settings')->middleware('permission:agreements.manage');
        Route::post('/agreements/settings', [AgreementController::class, 'saveSettings'])->name('app.agreements.settings.save')->middleware('permission:agreements.manage');
        Route::post('/agreements/generate/{memberId}', [AgreementController::class, 'generateForMember'])->name('app.agreements.generate')->middleware('permission:agreements.send,members.edit');
        Route::post('/agreements/send/{agreementId}', [AgreementController::class, 'sendLink'])->name('app.agreements.send')->middleware('permission:agreements.send,members.edit');
        Route::post('/agreements/bulk-generate', [AgreementController::class, 'bulkGenerate'])->name('app.agreements.bulk-generate')->middleware('permission:agreements.send,members.edit');
        Route::post('/agreements/{id}/medical-review', [AgreementController::class, 'medicalReview'])->name('app.agreements.medical-review')->middleware('permission:agreements.manage');
        Route::get('/agreements/{id}/pdf', [AgreementController::class, 'downloadPdf'])->name('app.agreements.pdf')->middleware('permission:agreements.view,members.view');
        Route::get('/agreements/{id}/audit', [AgreementController::class, 'viewAudit'])->name('app.agreements.audit')->middleware('permission:agreements.view,members.view');
    });

    // Member Measurements (Available to Trainers, Staff, and Members)
    Route::middleware(['feature:members_management', 'permission:members.measurements,members.edit,members.view'])->post('/members/{id}/measurements', [AppController::class, 'storeMemberMeasurement'])->name('app.members.store-measurement');

    // 2. Memberships & Billing
    Route::middleware(['feature:memberships_billing'])->group(function () {
        Route::get('/memberships', [AppController::class, 'memberships'])->name('app.memberships.index')->middleware('permission:memberships.view,plans.view,plans.create,plans.edit,memberships.create,memberships.edit');
        Route::post('/membership-plans', [AppController::class, 'storeMembershipPlan'])->name('app.membership-plans.store')->middleware('permission:plans.create,memberships.create');
        Route::post('/membership-plans/{id}', [AppController::class, 'updateMembershipPlan'])->name('app.membership-plans.update')->middleware('permission:plans.edit,memberships.edit');
        Route::post('/membership-plans/{id}/toggle-status', [AppController::class, 'toggleMembershipPlanStatus'])->name('app.membership-plans.toggle-status')->middleware('permission:plans.edit,memberships.edit');
        Route::delete('/membership-plans/{id}', [AppController::class, 'deleteMembershipPlan'])->name('app.membership-plans.delete')->middleware('permission:plans.delete,memberships.delete');
    });

    // 3. Payments & POS
    Route::middleware(['feature:payments_pos'])->group(function () {
        Route::get('/payments', [AppController::class, 'payments'])->name('app.payments.index')->middleware('permission:payments.view');
        Route::post('/payments', [AppController::class, 'storePayment'])->name('app.payments.store')->middleware('permission:payments.record');
        Route::post('/payments/{id}/reverse', [AppController::class, 'reversePayment'])->name('app.payments.reverse')->middleware('permission:payments.refund');
        Route::delete('/payments/{id}', [AppController::class, 'deletePayment'])->name('app.payments.delete')->middleware('permission:payments.refund');
        Route::post('/payments/{id}/update-method', [AppController::class, 'updatePaymentMethod'])->name('app.payments.update-method')->middleware('permission:payments.edit_method');
        Route::post('/payments/{id}/send-email', [AppController::class, 'sendPaymentReceipt'])->name('app.payments.send-email')->middleware('permission:payments.view,payments.record');
    });
    // Staff are gated by payments.* permissions (feature-mapped); members must always reach their own receipts.
    Route::get('/invoices/{id}', [AppController::class, 'showInvoice'])->name('app.invoices.show')->whereNumber('id');

    // 4. Attendance
    Route::middleware('feature:attendance_checkin')->group(function () {
        Route::get('/attendance', [AppController::class, 'attendance'])->name('app.attendance.index')->middleware('permission:attendance.view');
        Route::get('/attendance/standee', [AppController::class, 'attendanceStandee'])->name('app.attendance.standee')->middleware('permission:attendance.view');
        Route::post('/attendance', [AppController::class, 'storeCheckin'])->name('app.attendance.store')->middleware('permission:attendance.checkin');
        Route::post('/attendance/qr-scan', [AppController::class, 'attendanceQrScan'])->name('app.attendance.qr-scan')->middleware('permission:attendance.checkin');
        Route::post('/attendance/{id}/checkout', [AppController::class, 'checkoutAttendance'])->name('app.attendance.checkout')->whereNumber('id')->middleware('permission:attendance.checkin');
    });

    // 5. Personal Training & PT Plans & Sessions
    Route::middleware('feature:personal_training')->group(function () {
        Route::get('/personal-training', [AppController::class, 'personalTraining'])->name('app.pt.index')->middleware('permission:pt.view');
        Route::post('/pt-plans', [AppController::class, 'storePtPlan'])->name('app.pt-plans.store')->middleware('permission:pt.plans.manage');
        Route::post('/pt-plans/{id}', [AppController::class, 'updatePtPlan'])->name('app.pt-plans.update')->middleware('permission:pt.plans.manage');
        Route::post('/pt-plans/{id}/toggle', [AppController::class, 'togglePtPlan'])->name('app.pt-plans.toggle')->middleware('permission:pt.plans.manage');
        Route::delete('/pt-plans/{id}', [AppController::class, 'deletePtPlan'])->name('app.pt-plans.delete')->middleware('permission:pt.plans.manage');
        Route::post('/pt-packages', [AppController::class, 'assignPtPackage'])->name('app.pt-packages.store')->middleware('permission:pt.create');
        Route::get('/pt-packages/{id}/invoice', [AppController::class, 'showPtPackageInvoice'])->name('app.pt-packages.invoice')->whereNumber('id');
        Route::post('/pt-packages/{id}/collect-payment', [AppController::class, 'collectPtPackagePayment'])->name('app.pt-packages.collect-payment')->whereNumber('id')->middleware('permission:pt.edit,payments.record');
        Route::post('/pt-packages/{id}/change-package', [AppController::class, 'changePtPackage'])->name('app.pt-packages.change-package')->whereNumber('id')->middleware('permission:pt.edit,pt.create');
        Route::post('/pt-packages/{id}/log-session', [AppController::class, 'logPtSession'])->name('app.pt-packages.log-session')->middleware('permission:pt.sessions_manage');
        Route::post('/pt-packages/{id}/bulk-log-sessions', [AppController::class, 'bulkLogPtSessions'])->name('app.pt-packages.bulk-log-sessions')->whereNumber('id')->middleware('role:gym_owner');
        Route::post('/pt-packages/{id}/cancel', [AppController::class, 'cancelPtPackage'])->name('app.pt-packages.cancel')->middleware('permission:pt.delete');
        Route::post('/pt-sessions', [AppController::class, 'storePtSession'])->name('app.pt-sessions.store')->middleware('permission:pt.sessions_manage');
        Route::post('/pt-sessions/log-with-qr', [AppController::class, 'logPtSessionWithQr'])->name('app.pt-sessions.log-with-qr')->middleware('permission:pt.sessions_manage');
        Route::get('/pt-sessions/{id}/qr-status', [AppController::class, 'getPtSessionQrStatus'])->name('app.pt-sessions.qr-status')->whereNumber('id')->middleware('permission:pt.sessions_manage');
        Route::post('/pt-sessions/{id}/refresh-qr', [AppController::class, 'refreshPtSessionQr'])->name('app.pt-sessions.refresh-qr')->whereNumber('id')->middleware('permission:pt.sessions_manage');
        Route::post('/pt-sessions/{id}/cancel-pending', [AppController::class, 'cancelPendingPtSession'])->name('app.pt-sessions.cancel-pending')->whereNumber('id')->middleware('permission:pt.sessions_manage');
        Route::post('/pt-sessions/{id}/complete', [AppController::class, 'completePtSession'])->name('app.pt-sessions.complete')->middleware('permission:pt.sessions_manage');
        Route::post('/pt-sessions/{id}/status', [AppController::class, 'updatePtSessionStatus'])->name('app.pt-sessions.status')->middleware('permission:pt.sessions_manage');
    });

    // 6. Trainers
    Route::middleware(['feature:trainers_management'])->group(function () {
        Route::get('/trainers', [AppController::class, 'trainers'])->name('app.trainers.index')->middleware('permission:trainers.view');
        Route::post('/trainers', [AppController::class, 'storeTrainer'])->name('app.trainers.store')->middleware('permission:trainers.create');
        Route::post('/trainers/{id}', [AppController::class, 'updateTrainer'])->name('app.trainers.update')->middleware('permission:trainers.edit');
        Route::post('/trainers/{id}/biometric-access', [AppController::class, 'toggleTrainerBiometricAccess'])->name('app.trainers.biometric-access')->whereNumber('id')->middleware('permission:trainers.edit');
        Route::delete('/trainers/{id}', [AppController::class, 'deleteTrainer'])->name('app.trainers.delete')->middleware('permission:trainers.delete');
        Route::post('/trainers/{id}/assign-members', [AppController::class, 'assignTrainerMembers'])->name('app.trainers.assign-members')->middleware('permission:trainers.assign,trainers.edit');
    });

    // 7. Group Classes
    Route::middleware('feature:group_classes')->group(function () {
        Route::get('/classes', [AppController::class, 'classes'])->name('app.classes.index')->middleware('permission:classes.view');
        Route::post('/classes', [AppController::class, 'storeClass'])->name('app.classes.store')->middleware('permission:classes.create');
        Route::post('/classes/day-off', [AppController::class, 'toggleSessionDayOff'])->name('app.classes.day-off')->middleware('permission:classes.edit');
        Route::post('/classes/{id}', [AppController::class, 'updateClass'])->name('app.classes.update')->whereNumber('id')->middleware('permission:classes.edit');
        Route::delete('/classes/{id}', [AppController::class, 'deleteClass'])->name('app.classes.delete')->whereNumber('id')->middleware('permission:classes.delete');
        Route::post('/classes/schedules/{id}/book', [AppController::class, 'bookClassSchedule'])->name('app.classes.book')->middleware('permission:classes.book');
        Route::post('/classes/bookings/{id}/status', [AppController::class, 'updateClassBookingStatus'])->name('app.classes.booking-status')->middleware('permission:classes.book,classes.edit');
        Route::delete('/classes/bookings/{id}', [AppController::class, 'deleteClassBooking'])->name('app.classes.booking.delete')->middleware('permission:classes.book,classes.delete');
        Route::post('/classes/bookings/{id}/delete', [AppController::class, 'deleteClassBooking'])->name('app.classes.booking.delete.post')->middleware('permission:classes.book,classes.delete');
    });

    // 8. Workouts
    Route::middleware('feature:workout_plans')->group(function () {
        Route::get('/workouts', [AppController::class, 'workouts'])->name('app.workouts.index')->middleware('permission:workouts.view');
        Route::post('/workouts', [AppController::class, 'storeWorkout'])->name('app.workouts.store')->middleware('permission:workouts.create,workouts.edit');
        Route::delete('/workouts/{id}', [AppController::class, 'deleteWorkout'])->name('app.workouts.delete')->middleware('permission:workouts.delete');
    });

    // 9. Diets & Nutrition
    Route::middleware('feature:diet_nutrition')->prefix('custom-diets')->name('custom-diets.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Web\CustomDietPlanController::class,'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\Web\CustomDietPlanController::class,'create'])->name('create');
        Route::get('/branding-logo', [\App\Http\Controllers\Web\CustomDietPlanController::class,'brandingLogo'])->name('branding-logo');
        Route::get('/upload', [\App\Http\Controllers\Web\CustomDietPlanController::class,'upload'])->name('upload');
        Route::post('/upload', [\App\Http\Controllers\Web\CustomDietPlanController::class,'storeUpload'])->middleware('throttle:10,1')->name('upload.store');
        Route::get('/{id}/pdf', [\App\Http\Controllers\Web\CustomDietPlanController::class,'pdf'])->whereNumber('id')->name('pdf');
        Route::post('/{id}/publish-upload', [\App\Http\Controllers\Web\CustomDietPlanController::class,'publishUpload'])->whereNumber('id')->name('upload.publish');
        Route::get('/mine', [\App\Http\Controllers\Web\CustomDietPlanController::class,'mine'])->name('mine');
        Route::post('/', [\App\Http\Controllers\Web\CustomDietPlanController::class,'store'])->name('store');
        Route::get('/{id}/edit', [\App\Http\Controllers\Web\CustomDietPlanController::class,'edit'])->whereNumber('id')->name('edit');
        Route::put('/{id}', [\App\Http\Controllers\Web\CustomDietPlanController::class,'update'])->whereNumber('id')->name('update');
        Route::post('/{id}/duplicate', [\App\Http\Controllers\Web\CustomDietPlanController::class,'duplicate'])->whereNumber('id')->name('duplicate');
        Route::delete('/{id}', [\App\Http\Controllers\Web\CustomDietPlanController::class,'destroy'])->whereNumber('id')->name('destroy');
        Route::get('/{id}/document', [\App\Http\Controllers\Web\CustomDietPlanController::class,'document'])->whereNumber('id')->name('document');
    });

    Route::middleware('feature:diet_nutrition')->group(function () {
        Route::get('/diets', [AppController::class, 'diets'])->name('app.diets.index')->middleware('permission:diets.view');
        Route::post('/diets', [AppController::class, 'storeDiet'])->name('app.diets.store')->middleware('permission:diets.create');
        Route::post('/diets/generate-ai', [AppController::class, 'generateAiDiet'])->name('app.diets.generate-ai')->middleware('permission:diets.create');
        Route::post('/diets/seed-starter', [AppController::class, 'seedStarterDiets'])->name('app.diets.seed')->middleware('permission:diets.create');
        Route::post('/diets/{id}', [AppController::class, 'updateDiet'])->name('app.diets.update')->whereNumber('id')->middleware('permission:diets.edit');
        Route::delete('/diets/{id}', [AppController::class, 'deleteDiet'])->name('app.diets.delete')->whereNumber('id')->middleware('permission:diets.delete');
    });

    // 10. Services & Bookings
    Route::middleware('feature:gym_services')->group(function () {
        Route::get('/services', [AppController::class, 'services'])->name('app.services.index')->middleware('permission:services.view');
        Route::post('/services', [AppController::class, 'storeService'])->name('app.services.store')->middleware('permission:services.create');
        Route::post('/services/{id}', [AppController::class, 'updateService'])->name('app.services.update')->whereNumber('id')->middleware('permission:services.edit');
        Route::post('/services/{id}/toggle-visibility', [AppController::class, 'toggleServiceVisibility'])->name('app.services.toggle-visibility')->whereNumber('id')->middleware('permission:services.edit');
        Route::delete('/services/{id}', [AppController::class, 'deleteService'])->name('app.services.delete')->whereNumber('id')->middleware('permission:services.delete');
        Route::post('/services/bookings', [AppController::class, 'storeServiceBooking'])->name('app.services.bookings.store')->middleware('permission:services.book');
        Route::post('/services/bookings/{id}/deduct', [AppController::class, 'deductServiceSession'])->name('app.services.bookings.deduct')->whereNumber('id')->middleware('permission:services.book');
        Route::post('/services/bookings/{id}/status', [AppController::class, 'updateBookingStatus'])->name('app.services.bookings.status')->whereNumber('id')->middleware('permission:services.book');
        Route::delete('/services/bookings/{id}', [AppController::class, 'deleteServiceBooking'])->name('app.services.bookings.delete')->whereNumber('id')->middleware('permission:services.book,services.delete');
    });

    // 11. CRM & Leads Suite
    Route::middleware(['feature:crm_leads'])->group(function () {
        Route::controller(\App\Http\Controllers\Web\JourneyController::class)->prefix('crm/journey')->group(function () {
            Route::get('/', 'index')->name('crm.insights')->middleware('permission:crm.leads.view,crm.view');
            Route::get('/duplicate', 'duplicate')->name('crm.duplicate')->middleware('permission:crm.leads.view,crm.view');
            Route::get('/members', 'members')->name('crm.referrers')->middleware('permission:crm.leads.create,crm.leads.edit');
            Route::post('/settings', 'settings')->name('crm.settings')->middleware('role:gym_owner');
            Route::get('/{id}', 'history')->name('crm.history')->whereNumber('id')->middleware('permission:crm.leads.view,crm.view');
            Route::post('/{id}', 'contact')->name('crm.contact')->whereNumber('id')->middleware('permission:crm.leads.edit');
        });
        Route::get('/crm', [AppController::class, 'crmDashboard'])->name('app.crm.index')->middleware('permission:crm.view');
        Route::get('/crm/dashboard', [AppController::class, 'crmDashboard'])->name('app.crm.dashboard')->middleware('permission:crm.view');
        Route::get('/crm/leads', [AppController::class, 'leads'])->name('app.crm.leads')->middleware('permission:crm.leads.view,crm.view');
        Route::get('/crm/leads/create', [AppController::class, 'createLead'])->name('app.crm.leads.create')->middleware('permission:crm.leads.create');
        Route::get('/crm/leads/{id}/edit', [AppController::class, 'editLead'])->name('app.crm.leads.edit')->whereNumber('id')->middleware('permission:crm.leads.edit');
        Route::get('/leads', [AppController::class, 'leads'])->name('app.leads.index')->middleware('permission:crm.leads.view,crm.view');
        Route::get('/leads/create', [AppController::class, 'createLead'])->name('app.leads.create')->middleware('permission:crm.leads.create');
        Route::get('/leads/{id}/edit', [AppController::class, 'editLead'])->name('app.leads.edit')->whereNumber('id')->middleware('permission:crm.leads.edit');
        Route::post('/leads', [AppController::class, 'storeLead'])->name('app.leads.store')->middleware('permission:crm.leads.create');
        Route::post('/leads/{id}', [AppController::class, 'updateLead'])->name('app.leads.update')->whereNumber('id')->middleware('permission:crm.leads.edit');
        Route::post('/leads/{id}/stage', [AppController::class, 'updateLeadStage'])->name('app.leads.stage')->whereNumber('id')->middleware('permission:crm.leads.edit');
        Route::delete('/leads/{id}', [AppController::class, 'deleteLead'])->name('app.leads.delete')->whereNumber('id')->middleware('permission:crm.leads.delete');

        Route::get('/crm/trials', [AppController::class, 'crmTrials'])->name('app.crm.trials')->middleware('permission:crm.trials,crm.view');
        Route::get('/trials', [AppController::class, 'crmTrials'])->name('app.trials.index')->middleware('permission:crm.trials,crm.view');
        Route::post('/crm/trials', [AppController::class, 'storeTrial'])->name('app.crm.trials.store')->middleware('permission:crm.trials');
        Route::post('/crm/trials/{id}/status', [AppController::class, 'updateTrialStatus'])->name('app.crm.trials.status')->whereNumber('id')->middleware('permission:crm.trials');
        Route::delete('/crm/trials/{id}', [AppController::class, 'deleteTrial'])->name('app.crm.trials.delete')->whereNumber('id')->middleware('permission:crm.trials');

        Route::get('/crm/enquiries', [AppController::class, 'crmEnquiries'])->name('app.crm.enquiries')->middleware('permission:crm.leads.view,crm.view');
        Route::post('/crm/enquiries', [AppController::class, 'storeEnquiry'])->name('app.crm.enquiries.store')->middleware('permission:crm.leads.create');
        Route::get('/enquiries', [AppController::class, 'crmEnquiries'])->name('app.enquiries.index')->middleware('permission:crm.leads.view,crm.view');
        Route::post('/enquiries', [AppController::class, 'storeEnquiry'])->name('app.enquiries.store')->middleware('permission:crm.leads.create');
        Route::get('/crm/conversions', [AppController::class, 'crmConversions'])->name('app.crm.conversions')->middleware('permission:crm.reports,crm.view');
        Route::get('/crm/reports', [AppController::class, 'crmReports'])->name('app.crm.reports')->middleware('permission:crm.reports,crm.view');
        Route::post('/crm/targets', [AppController::class, 'saveStaffTarget'])->name('app.crm.targets.save')->middleware('permission:crm.reports,crm.view');
    });

    // WhatsApp Marketing, Bulk Messaging & Cloud API Automation
    Route::middleware(['feature:whatsapp_marketing'])->prefix('whatsapp')->name('app.whatsapp.')->group(function () {
        Route::get('/dashboard', [WhatsAppController::class, 'dashboard'])->name('dashboard')->middleware('permission:whatsapp.view');

        // Contacts
        Route::get('/contacts', [WhatsAppController::class, 'contacts'])->name('contacts.index')->middleware('permission:whatsapp.contacts');
        Route::post('/contacts', [WhatsAppController::class, 'storeContact'])->name('contacts.store')->middleware('permission:whatsapp.contacts');
        Route::post('/contacts/{id}', [WhatsAppController::class, 'updateContact'])->name('contacts.update')->whereNumber('id')->middleware('permission:whatsapp.contacts');
        Route::delete('/contacts/{id}', [WhatsAppController::class, 'deleteContact'])->name('contacts.delete')->whereNumber('id')->middleware('permission:whatsapp.contacts');
        Route::post('/contacts/{id}/consent', [WhatsAppController::class, 'updateConsent'])->name('contacts.consent')->whereNumber('id')->middleware('permission:whatsapp.contacts');
        Route::post('/contacts/sync-members', [WhatsAppController::class, 'syncMembers'])->name('contacts.sync-members')->middleware('permission:whatsapp.contacts');
        Route::post('/contacts/sync-leads', [WhatsAppController::class, 'syncLeads'])->name('contacts.sync-leads')->middleware('permission:whatsapp.contacts');
        Route::get('/contacts/export', [WhatsAppController::class, 'exportContacts'])->name('contacts.export')->middleware('permission:whatsapp.contacts');

        // Import Contacts
        Route::get('/contacts/import', [WhatsAppController::class, 'importContacts'])->name('contacts.import')->middleware('permission:whatsapp.contacts');
        Route::post('/contacts/import/preview', [WhatsAppController::class, 'processImportPreview'])->name('contacts.import.preview')->middleware('permission:whatsapp.contacts');
        Route::post('/contacts/import/confirm', [WhatsAppController::class, 'confirmImport'])->name('contacts.import.confirm')->middleware('permission:whatsapp.contacts');

        // Message Templates
        Route::get('/templates', [WhatsAppController::class, 'templates'])->name('templates.index')->middleware('permission:whatsapp.templates');
        Route::post('/templates/sync', [WhatsAppController::class, 'syncTemplates'])->name('templates.sync')->middleware('permission:whatsapp.templates');
        Route::post('/templates', [WhatsAppController::class, 'createTemplate'])->name('templates.store')->middleware('permission:whatsapp.templates');

        // Bulk Campaigns
        Route::get('/campaigns', [WhatsAppController::class, 'campaigns'])->name('campaigns.index')->middleware('permission:whatsapp.campaigns');
        Route::post('/campaigns', [WhatsAppController::class, 'storeCampaign'])->name('campaigns.store')->middleware('permission:whatsapp.campaigns');
        Route::post('/campaigns/estimate', [WhatsAppController::class, 'estimateAudience'])->name('campaigns.estimate')->middleware('permission:whatsapp.campaigns');
        Route::post('/campaigns/test-message', [WhatsAppController::class, 'sendTestMessage'])->name('campaigns.test-message')->middleware('permission:whatsapp.campaigns');
        Route::post('/campaigns/{id}/pause', [WhatsAppController::class, 'pauseCampaign'])->name('campaigns.pause')->whereNumber('id')->middleware('permission:whatsapp.campaigns');
        Route::post('/campaigns/{id}/resume', [WhatsAppController::class, 'resumeCampaign'])->name('campaigns.resume')->whereNumber('id')->middleware('permission:whatsapp.campaigns');
        Route::post('/campaigns/{id}/cancel', [WhatsAppController::class, 'cancelCampaign'])->name('campaigns.cancel')->whereNumber('id')->middleware('permission:whatsapp.campaigns');
        Route::get('/campaigns/{id}/history', [WhatsAppController::class, 'campaignHistory'])->name('campaigns.history')->whereNumber('id')->middleware('permission:whatsapp.campaigns');

        // WhatsApp Inbox (2-column live chat)
        Route::get('/inbox', [WhatsAppController::class, 'inbox'])->name('inbox')->middleware('permission:whatsapp.inbox');
        Route::post('/inbox/{id}/reply-text', [WhatsAppController::class, 'sendInboxTextMessage'])->name('inbox.reply-text')->whereNumber('id')->middleware('permission:whatsapp.inbox');
        Route::post('/inbox/{id}/reply-template', [WhatsAppController::class, 'sendInboxTemplateMessage'])->name('inbox.reply-template')->whereNumber('id')->middleware('permission:whatsapp.inbox');
        Route::post('/inbox/{id}/toggle-optout', [WhatsAppController::class, 'toggleInboxOptOut'])->name('inbox.toggle-optout')->whereNumber('id')->middleware('permission:whatsapp.inbox');

        // Automations
        Route::get('/automations', [WhatsAppController::class, 'automations'])->name('automations.index')->middleware('permission:whatsapp.settings');
        Route::post('/automations/{id}/toggle', [WhatsAppController::class, 'toggleAutomation'])->name('automations.toggle')->whereNumber('id')->middleware('permission:whatsapp.settings');
        Route::post('/automations/{id}', [WhatsAppController::class, 'updateAutomation'])->name('automations.update')->whereNumber('id')->middleware('permission:whatsapp.settings');
        Route::post('/automations/{id}/run-now', [WhatsAppController::class, 'triggerAutomationRunNow'])->name('automations.run-now')->whereNumber('id')->middleware('permission:whatsapp.settings');

        // Settings & API Configuration
        Route::get('/settings', [WhatsAppController::class, 'settings'])->name('settings')->middleware('permission:whatsapp.settings');
        Route::post('/settings', [WhatsAppController::class, 'updateSettings'])->name('settings.update')->middleware('permission:whatsapp.settings');
        Route::post('/settings/test-connection', [WhatsAppController::class, 'testConnection'])->name('settings.test-connection')->middleware('permission:whatsapp.settings');
    });

    // 12. Report & Finance
    Route::middleware(['feature:reports_finance'])->group(function () {
        Route::get('/finance/member-report', [AppController::class, 'expenseReport'])->name('app.finance.member-report')->middleware('permission:reports.member_report');
        Route::get('/finance/member-report/pdf', [AppController::class, 'memberReportPdf'])->name('app.finance.member-report.pdf')->middleware('permission:reports.member_report');
        Route::get('/finance/expense-report', [AppController::class, 'expenseReport'])->name('app.finance.expense-report')->middleware('permission:reports.member_report,expenses.view');
        Route::get('/finance/expense-report/pdf', [AppController::class, 'memberReportPdf'])->name('app.finance.expense-report.pdf')->middleware('permission:reports.member_report,expenses.view');
        Route::get('/reports', [AppController::class, 'expenseReport'])->name('app.reports.index')->middleware('permission:reports.member_report,expenses.view');
        Route::get('/expenses', [AppController::class, 'expenses'])->name('app.expenses.index')->middleware('permission:expenses.view');
        Route::post('/expenses/import', [AppController::class, 'importExpenses'])->name('app.expenses.import')->middleware('permission:expenses.create')->middleware('throttle:5,1');
        Route::post('/expenses', [AppController::class, 'storeExpense'])->name('app.expenses.store')->middleware('permission:expenses.create');
        Route::put('/expenses/{id}', [AppController::class, 'updateExpense'])->name('app.expenses.update')->whereNumber('id')->middleware('permission:expenses.edit,expenses.create');
        Route::delete('/expenses/{id}', [AppController::class, 'deleteExpense'])->name('app.expenses.delete')->whereNumber('id')->middleware('permission:expenses.delete');
        Route::post('/expenses/categories', [AppController::class, 'storeExpenseCategory'])->name('app.expenses.categories.store')->middleware('permission:expenses.categories,expenses.create');

        Route::middleware('permission:reports.balance_sheet')->group(function () {
            Route::match(['get','post'],'/finance/cash-closing', [\App\Http\Controllers\Web\DeskController::class,'closing'])->name('app.finance.closing')->middleware('role:gym_owner');
            Route::get('/finance/report', [\App\Http\Controllers\Web\FinanceRegisterController::class, 'index'])->name('app.finance.register');
            Route::post('/finance/record-refund', [\App\Http\Controllers\Web\FinanceRegisterController::class, 'record'])
                ->middleware(['permission:payments.refund','throttle:20,1'])->name('app.finance.record-refund');
        });
        Route::get('/finance/balance-sheet', [AppController::class, 'balanceSheet'])->name('app.finance.balance-sheet')->middleware('permission:reports.balance_sheet');
        Route::get('/finance/balance-sheet/pdf', [AppController::class, 'balanceSheetPdf'])->name('app.finance.balance-sheet.pdf')->middleware('permission:reports.balance_sheet');
        Route::get('/balance-sheet', [AppController::class, 'balanceSheet'])->name('app.balance-sheet.index')->middleware('permission:reports.balance_sheet');

        // Staff Salary & Monthly Payroll Management
        Route::prefix('payroll')->name('app.payroll.')->group(function () {
            Route::get('/', [PayrollController::class, 'index'])->name('index');
            Route::post('/store', [PayrollController::class, 'store'])->name('store');
            Route::get('/ifsc', [PayrollController::class, 'lookupIfsc'])->middleware('throttle:30,1')->name('ifsc');
            Route::post('/bulk-generate', [PayrollController::class, 'bulkGenerate'])->name('bulk-generate');
            Route::post('/{id}/mark-paid', [PayrollController::class, 'markPaid'])->name('mark-paid');
            Route::get('/{id}/document', [PayrollController::class, 'document'])->name('document');
            Route::delete('/{id}', [PayrollController::class, 'destroy'])->name('destroy');
        });
    });

    // 13 & 14. Inventory & Equipment Maintenance
    Route::middleware(['feature:inventory_stock,equipment_maintenance'])->group(function () {
        Route::get('/inventory', [AppController::class, 'inventory'])->name('app.inventory.index')->middleware('permission:inventory.view,equipment.maintenance');
    });

    Route::middleware(['feature:inventory_stock'])->group(function () {
        Route::post('/inventory/items', [AppController::class, 'storeInventoryItem'])->name('app.inventory.items.store')->middleware('permission:inventory.create');
        Route::post('/inventory/items/{id}', [AppController::class, 'updateInventoryItem'])->name('app.inventory.items.update')->whereNumber('id')->middleware('permission:inventory.edit');
        Route::post('/inventory/items/{id}/adjust', [AppController::class, 'adjustInventoryStock'])->name('app.inventory.items.adjust')->whereNumber('id')->middleware('permission:inventory.edit');
        Route::delete('/inventory/items/{id}', [AppController::class, 'deleteInventoryItem'])->name('app.inventory.items.delete')->whereNumber('id')->middleware('permission:inventory.delete');
    });

    Route::middleware(['feature:equipment_maintenance'])->group(function () {
        Route::post('/inventory/equipment', [AppController::class, 'storeEquipment'])->name('app.inventory.equipment.store')->middleware('permission:equipment.maintenance');
        Route::post('/inventory/equipment/{id}', [AppController::class, 'updateEquipment'])->name('app.inventory.equipment.update')->whereNumber('id')->middleware('permission:equipment.maintenance');
        Route::post('/inventory/equipment/{id}/maintenance', [AppController::class, 'recordEquipmentMaintenance'])->name('app.inventory.equipment.maintenance.store')->whereNumber('id')->middleware('permission:equipment.maintenance');
        Route::delete('/inventory/equipment/{id}', [AppController::class, 'deleteEquipment'])->name('app.inventory.equipment.delete')->whereNumber('id')->middleware('permission:equipment.maintenance');
    });

    // 15. Biometric & IoT Devices
    Route::middleware(['feature:hikvision_iot'])->group(function () {
        Route::get('/devices', [AppController::class, 'devices'])->name('app.devices.index')->middleware('permission:devices.view');
        Route::post('/devices', [AppController::class, 'storeDevice'])->name('app.devices.store')->middleware('permission:devices.manage');
        Route::post('/devices/{id}/test', [AppController::class, 'testDevice'])->name('app.devices.test')->whereNumber('id')->middleware('permission:devices.manage');
        Route::post('/devices/{id}/sync', [AppController::class, 'syncDevice'])->name('app.devices.sync')->whereNumber('id')->middleware('permission:devices.manage');
        Route::post('/devices/logs/{logId}/link-member', [AppController::class, 'linkDeviceLogMember'])->name('app.devices.logs.link')->whereNumber('logId')->middleware('permission:devices.manage');
        Route::delete('/devices/{id}', [AppController::class, 'deleteDevice'])->name('app.devices.delete')->whereNumber('id')->middleware('permission:devices.manage');
    });

    // 16. Staff Management
    Route::middleware(['feature:staff_roles'])->group(function () {
        Route::get('/staff', [AppController::class, 'staff'])->name('app.staff.index')->middleware('permission:staff.view');
        Route::post('/staff', [AppController::class, 'storeStaff'])->name('app.staff.store')->middleware('permission:staff.create');
        Route::post('/staff/{id}', [AppController::class, 'updateStaff'])->name('app.staff.update')->middleware('permission:staff.edit');
        Route::delete('/staff/{id}', [AppController::class, 'deleteStaff'])->name('app.staff.delete')->middleware('permission:staff.delete');
        Route::post('/staff/{id}/toggle-status', [AppController::class, 'toggleStaffStatus'])->name('app.staff.toggle-status')->middleware('permission:staff.edit');
        Route::post('/staff/{id}/biometric-access', [AppController::class, 'toggleStaffBiometricAccess'])->name('app.staff.biometric-access')->whereNumber('id')->middleware('permission:staff.edit');
        Route::post('/staff/{id}/reset-password', [AppController::class, 'resetStaffPassword'])->name('app.staff.reset-password')->middleware('permission:staff.edit');
    });

    // Staff & Trainer Multi-Shift Attendance (Z305 / Bridge)
    Route::middleware(['role:super_admin,gym_owner,gym_manager,receptionist,staff'])->group(function () {
        Route::get('/staff-attendance', [StaffAttendanceController::class, 'index'])->name('app.staff-attendance.index');
        Route::post('/staff-attendance/map', [StaffAttendanceController::class, 'mapMachineId'])->name('app.staff-attendance.map');
        Route::post('/staff-attendance/manual', [StaffAttendanceController::class, 'storeManualPunch'])->name('app.staff-attendance.manual');
        Route::post('/staff-attendance/import', [StaffAttendanceController::class, 'importCsv'])->name('app.staff-attendance.import');
        Route::post('/staff-attendance/night-shift', [StaffAttendanceController::class, 'toggleNightShift'])->name('app.staff-attendance.night-shift');
        Route::post('/staff-attendance/shift-hours', [StaffAttendanceController::class, 'updateShiftHours'])->name('app.staff-attendance.shift-hours');
    });

    Route::get('/staff-attendance/monthly', [StaffAttendanceController::class, 'monthly'])
        ->middleware('role:super_admin,gym_owner')->name('app.staff-attendance.monthly');

    // 17. Roles & Permissions Management (Owner Only)
    Route::middleware(['feature:staff_roles', 'role:super_admin,gym_owner'])->group(function () {
        Route::get('/roles', [AppController::class, 'roles'])->name('app.roles.index');
        Route::post('/roles', [AppController::class, 'storeRole'])->name('app.roles.store');
        Route::post('/roles/matrix', [AppController::class, 'updatePermissionMatrix'])->name('app.roles.matrix.update');
        Route::post('/roles/{id}', [AppController::class, 'updateRole'])->name('app.roles.update')->whereNumber('id');
        Route::delete('/roles/{id}', [AppController::class, 'deleteRole'])->name('app.roles.delete')->whereNumber('id');
    });

    // SaaS Subscription (Always available to view plan / upgrade)
    Route::get('/subscription', [AppController::class, 'subscription'])->name('app.subscription.index');
    Route::post('/subscription/upgrade', [\App\Http\Controllers\SubscriptionPaymentController::class, 'complete'])->name('app.subscription.upgrade');
    Route::post('/subscription/verify-payment', [\App\Http\Controllers\SubscriptionPaymentController::class, 'verifyPayment'])->name('app.subscription.verify-payment');
    Route::post('/coupon/validate', [AppController::class, 'validateCoupon'])->name('app.coupon.validate');

    // Help & Support Tickets (Platform Support)
    Route::get('/support', [AppController::class, 'supportTickets'])->name('app.support.index');
    Route::post('/support', [AppController::class, 'storeSupportTicket'])->name('app.support.store');
    Route::get('/support/{id}', [AppController::class, 'showSupportTicket'])->name('app.support.show')->whereNumber('id');
    Route::post('/support/{id}/reply', [AppController::class, 'replySupportTicket'])->name('app.support.reply')->whereNumber('id');
    Route::post('/support/{id}/close', [AppController::class, 'closeSupportTicket'])->name('app.support.close')->whereNumber('id');

    // Gym Member Feedback & Suggestions Desk (Member to Gym Owner)
    Route::get('/feedback', [AppController::class, 'memberFeedback'])->name('app.feedback.index');
    Route::post('/feedback', [AppController::class, 'storeMemberFeedback'])->middleware('throttle:10,1')->name('app.feedback.store');
    Route::post('/feedback/{id}/status', [AppController::class, 'updateMemberFeedbackStatus'])->middleware('role:gym_manager,staff')->name('app.feedback.status')->whereNumber('id');
    Route::delete('/feedback/{id}', [AppController::class, 'deleteMemberFeedback'])->middleware('role:gym_manager,staff')->name('app.feedback.delete')->whereNumber('id');

    Route::controller(\App\Http\Controllers\Web\MemberAlertController::class)->group(function () {
        Route::get('/portal/alerts','index')->middleware('role:member')->name('member.alerts');
        Route::post('/portal/alerts','save')->middleware(['role:member','throttle:30,1'])->name('member.alerts.save');
        Route::get('/member-announcements','manage')->middleware('role:gym_owner')->name('gym.alerts');
        Route::post('/member-announcements','publish')->middleware(['role:gym_owner','throttle:20,1'])->name('gym.alerts.publish');
        Route::post('/member-announcements/{id}/retry','retry')->whereNumber('id')->middleware(['role:gym_owner','throttle:20,1'])->name('gym.alerts.retry');
    });

    // In-App Notification Center
    Route::get('/notifications/feed', [AppController::class, 'notificationFeed'])->name('app.notifications.feed');
    Route::post('/notifications/mark-read', [AppController::class, 'markNotificationRead'])->name('app.notifications.mark-read');
    Route::post('/notifications/mark-all-read', [AppController::class, 'markAllNotificationsRead'])->name('app.notifications.mark-all-read');

    // Self Profile & Security
    Route::post('/profile/change-password', [AppController::class, 'changeOwnPassword'])->name('app.profile.change-password');

    // Settings (Owner Only)
    Route::middleware('role:super_admin,gym_owner')->group(function () {
        Route::get('/settings', [AppController::class, 'settings'])->name('app.settings.index');
        Route::post('/settings', [AppController::class, 'updateSettings'])->name('app.settings.update');
        Route::post('/settings/email/test', [AppController::class, 'sendGymTestEmail'])->name('app.settings.email.test');
    });

    // Branches (Owner Only)
    Route::middleware('role:super_admin,gym_owner')->group(function () {
        Route::get('/branches', [AppController::class, 'branches'])->name('app.branches.index');
        Route::post('/branches', [AppController::class, 'storeBranch'])->name('app.branches.store');
        Route::post('/branches/{id}', [AppController::class, 'updateBranch'])->name('app.branches.update')->whereNumber('id');
        Route::delete('/branches/{id}', [AppController::class, 'deleteBranch'])->name('app.branches.delete')->whereNumber('id');
    });
    Route::post('/branches/{id}/switch', [AppController::class, 'switchBranch'])->name('app.branches.switch')->whereNumber('id');
});

// SaaS Super Admin Routes (Fully Editable Platform Administration)
Route::prefix('admin')->middleware(['auth', 'role:super_admin'])->group(function () {
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('admin.dashboard');

    // Support Tickets (Super Admin Helpdesk)
    Route::get('/tickets', [AdminController::class, 'supportTickets'])->name('admin.tickets.index');
    Route::get('/tickets/{id}', [AdminController::class, 'showSupportTicket'])->name('admin.tickets.show')->whereNumber('id');
    Route::post('/tickets/{id}/reply', [AdminController::class, 'replySupportTicket'])->name('admin.tickets.reply')->whereNumber('id');
    Route::post('/tickets/{id}/status', [AdminController::class, 'updateTicketStatus'])->name('admin.tickets.status')->whereNumber('id');
    Route::delete('/tickets/{id}', [AdminController::class, 'deleteSupportTicket'])->name('admin.tickets.delete')->whereNumber('id');

    // Gyms
    Route::get('/gyms', [AdminController::class, 'gyms'])->name('admin.gyms');
    Route::post('/gyms', [AdminController::class, 'storeGym'])->name('admin.gyms.store');
    Route::post('/gyms/{id}', [AdminController::class, 'updateGym'])->name('admin.gyms.update');
    Route::delete('/gyms/{id}', [AdminController::class, 'deleteGym'])->name('admin.gyms.delete');
    Route::post('/gyms/{id}/impersonate', [AdminController::class, 'impersonateGym'])->name('admin.gyms.impersonate');

    // SaaS Plans & Features
    Route::get('/plans', [AdminController::class, 'plans'])->name('admin.plans');
    Route::post('/plans', [AdminController::class, 'storePlan'])->name('admin.plans.store');
    Route::post('/plans/{id}', [AdminController::class, 'updatePlan'])->name('admin.plans.update');
    Route::delete('/plans/{id}', [AdminController::class, 'deletePlan'])->name('admin.plans.delete');
    Route::post('/features', [AdminController::class, 'storeFeature'])->name('admin.features.store');

    // Promo Coupons & Discounts
    Route::get('/coupons', [AdminController::class, 'coupons'])->name('admin.coupons');
    Route::post('/coupons', [AdminController::class, 'storeCoupon'])->name('admin.coupons.store');
    Route::post('/coupons/{id}', [AdminController::class, 'updateCoupon'])->name('admin.coupons.update');
    Route::delete('/coupons/{id}', [AdminController::class, 'deleteCoupon'])->name('admin.coupons.delete');
    Route::post('/coupons/{id}/toggle', [AdminController::class, 'toggleCouponStatus'])->name('admin.coupons.toggle');

    // Subscriptions & Manual Payments
    Route::get('/subscriptions', [AdminController::class, 'subscriptions'])->name('admin.subscriptions');
    Route::post('/subscriptions/manual-payment', [AdminController::class, 'recordManualPayment'])->name('admin.subscriptions.manual-payment');
    Route::post('/subscriptions/{id}', [AdminController::class, 'updateSubscription'])->name('admin.subscriptions.update')->whereNumber('id');

    // Users
    Route::get('/users', [AdminController::class, 'users'])->name('admin.users');
    Route::post('/users', [AdminController::class, 'storeUser'])->name('admin.users.store');
    Route::post('/users/{id}', [AdminController::class, 'updateUser'])->name('admin.users.update');
    Route::delete('/users/{id}', [AdminController::class, 'deleteUser'])->name('admin.users.delete');

    // Activity Logs
    Route::get('/logs', [AdminController::class, 'logs'])->name('admin.logs');
    Route::post('/logs/clear', [AdminController::class, 'clearLogs'])->name('admin.logs.clear');

    // Global Platform Settings (General, Logo/Favicon, Email/SMTP, Razorpay Payment, Site SEO, AI Gemini)
    Route::get('/settings', [AdminController::class, 'settings'])->name('admin.settings');
    Route::post('/settings/general', [AdminController::class, 'updateGeneralSettings'])->name('admin.settings.general');
    Route::post('/settings/email', [AdminController::class, 'updateEmailSettings'])->name('admin.settings.email');
    Route::post('/settings/email/test', [AdminController::class, 'sendTestEmail'])->name('admin.settings.email.test');
    Route::post('/settings/payment', [AdminController::class, 'updatePaymentSettings'])->name('admin.settings.payment');
    Route::post('/settings/seo', [AdminController::class, 'updateSeoSettings'])->name('admin.settings.seo');
    Route::post('/settings/ai', [AdminController::class, 'updateAiSettings'])->name('admin.settings.ai');
    Route::post('/settings/gemini/test', [AdminController::class, 'testAdminGeminiConnection'])->name('admin.settings.gemini.test');
    Route::post('/settings/password', [AdminController::class, 'updatePassword'])->name('admin.settings.password');
});

Route::get('/scripts/hikvision-mac-sync.sh', function () {
    $path = base_path('public/scripts/hikvision-mac-sync.sh');
    abort_unless(is_file($path), 404);
    if (ob_get_level() > 0) {
        @ob_clean();
    }

    return response(str_replace("\r\n", "\n", (string) file_get_contents($path)), 200, [
        'Content-Type' => 'text/x-shellscript; charset=utf-8',
    ]);
})->name('scripts.hikvision-mac-sync');
