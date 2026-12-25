<?php

use App\Http\Controllers\Api\GeoLocationController;
use App\Http\Controllers\Auth\ClinicLoginController;
use App\Http\Controllers\Auth\ClinicPasswordResetController;
use App\Http\Controllers\Auth\ClinicPasswordSetupController;
use App\Http\Controllers\Auth\CompanyInvitationController;
use App\Http\Controllers\Auth\CompanyLoginController;
use App\Http\Controllers\Auth\CompanyTwoFactorChallengeController;
use App\Http\Controllers\Clinic\ActivityLogController;
use App\Http\Controllers\Clinic\Admin\AccessHistoryController as ClinicAdminAccessHistoryController;
use App\Http\Controllers\Clinic\Admin\BranchAccessController;
use App\Http\Controllers\Clinic\Admin\BranchController as ClinicAdminBranchController;
use App\Http\Controllers\Clinic\Admin\BranchLayoutController as ClinicAdminBranchLayoutController;
use App\Http\Controllers\Clinic\Admin\BranchPaymentController;
use App\Http\Controllers\Clinic\Admin\BranchPriceController;
use App\Http\Controllers\Clinic\Admin\CatalogPageController as ClinicAdminCatalogPageController;
use App\Http\Controllers\Clinic\Admin\ClinicDataController;
use App\Http\Controllers\Clinic\Admin\ClinicProfileController as ClinicAdminProfileController;
use App\Http\Controllers\Clinic\Admin\ConsentTypeController;
use App\Http\Controllers\Clinic\Admin\CustomAccessController as ClinicAdminCustomAccessController;
use App\Http\Controllers\Clinic\Admin\DepartmentController as ClinicAdminDepartmentController;
use App\Http\Controllers\Clinic\Admin\EmployeeController as ClinicAdminEmployeeController;
use App\Http\Controllers\Clinic\Admin\EmployeeInvitationController as ClinicAdminEmployeeInvitationController;
use App\Http\Controllers\Clinic\Admin\FeeController;
use App\Http\Controllers\Clinic\Admin\HolidayController;
use App\Http\Controllers\Clinic\Admin\LoginAccessController;
use App\Http\Controllers\Clinic\Admin\PackageController as ClinicAdminPackageController;
use App\Http\Controllers\Clinic\Admin\PricingController as ClinicAdminPricingController;
use App\Http\Controllers\Clinic\Admin\ProcedureCatalogController as ClinicAdminProcedureCatalogController;
use App\Http\Controllers\Clinic\Admin\RolePermissionController as ClinicAdminRolePermissionController;
use App\Http\Controllers\Clinic\Admin\RoomController as ClinicAdminRoomController;
use App\Http\Controllers\Clinic\Admin\SecurityActivityController;
use App\Http\Controllers\Clinic\Admin\SettingsController as ClinicAdminSettingsController;
use App\Http\Controllers\Clinic\Admin\SpecialtyController as ClinicAdminSpecialtyController;
use App\Http\Controllers\Clinic\Admin\StaffDocumentController;
use App\Http\Controllers\Clinic\Admin\StaffProfileController;
use App\Http\Controllers\Clinic\Admin\TeamOverviewController;
use App\Http\Controllers\Clinic\Admin\TreatmentCatalogController as ClinicAdminTreatmentCatalogController;
use App\Http\Controllers\Clinic\AppointmentController as ClinicAppointmentController;
use App\Http\Controllers\Clinic\AppointmentEditController;
use App\Http\Controllers\Clinic\AppointmentHistoryController;
use App\Http\Controllers\Clinic\AppointmentReminderController;
use App\Http\Controllers\Clinic\AppointmentSettingsController;
use App\Http\Controllers\Clinic\AppointmentWaitlistController;
use App\Http\Controllers\Clinic\AttendanceController as ClinicAttendanceController;
use App\Http\Controllers\Clinic\BillingRegisterController;
use App\Http\Controllers\Clinic\BranchSwitchController;
use App\Http\Controllers\Clinic\CheckoutController;
use App\Http\Controllers\Clinic\ClinicDashboardController;
use App\Http\Controllers\Clinic\ClinicNotificationsController;
use App\Http\Controllers\Clinic\ClinicSearchController;
use App\Http\Controllers\Clinic\ClinicSupportController;
use App\Http\Controllers\Clinic\ConsultationController;
use App\Http\Controllers\Clinic\ConsultationTreatmentController;
use App\Http\Controllers\Clinic\DashboardPreferencesController;
use App\Http\Controllers\Clinic\DayClosingController;
use App\Http\Controllers\Clinic\DeletionRequestController;
use App\Http\Controllers\Clinic\Admin\DepartmentWorkSettingsController;
use App\Http\Controllers\Clinic\DepartmentWorkController;
use App\Http\Controllers\Clinic\DentalController;
use App\Http\Controllers\Clinic\DentalSpecialtyController;
use App\Http\Controllers\Clinic\DiscountRequestController;
use App\Http\Controllers\Clinic\DocumentLibraryController;
use App\Http\Controllers\Clinic\ExpenseController;
use App\Http\Controllers\Clinic\FollowUpBoardController;
use App\Http\Controllers\Clinic\ImagingController;
use App\Http\Controllers\Clinic\InsuranceClaimController;
use App\Http\Controllers\Clinic\InventoryController;
use App\Http\Controllers\Clinic\InvestigationController;
use App\Http\Controllers\Clinic\LabController as ClinicLabController;
use App\Http\Controllers\Clinic\LeaveController as ClinicLeaveController;
use App\Http\Controllers\Clinic\MessageCentreController;
use App\Http\Controllers\Clinic\MyProfileController as ClinicMyProfileController;
use App\Http\Controllers\Clinic\OnboardingController as ClinicOnboardingController;
use App\Http\Controllers\Clinic\OutstandingController;
use App\Http\Controllers\Clinic\OwnerInvitationController as ClinicOwnerInvitationController;
use App\Http\Controllers\Clinic\OwnerModeController;
use App\Http\Controllers\Clinic\Patient360Controller;
use App\Http\Controllers\Clinic\Patient360SectionController;
use App\Http\Controllers\Clinic\PatientAdvanceController;
use App\Http\Controllers\Clinic\PatientClinicalEntryController;
use App\Http\Controllers\Clinic\PatientConsentController;
use App\Http\Controllers\Clinic\PatientController as ClinicPatientController;
use App\Http\Controllers\Clinic\PatientCoverageController;
use App\Http\Controllers\Clinic\PatientDirectoryController;
use App\Http\Controllers\Clinic\PatientFamilyController;
use App\Http\Controllers\Clinic\PatientFollowUpController;
use App\Http\Controllers\Clinic\PatientMessageShareController;
use App\Http\Controllers\Clinic\PatientPackageController;
use App\Http\Controllers\Clinic\PatientSafetyController;
use App\Http\Controllers\Clinic\PatientTreatmentController;
use App\Http\Controllers\Clinic\PayrollController as ClinicPayrollController;
use App\Http\Controllers\Clinic\PhysioController;
use App\Http\Controllers\Clinic\PrescriptionController;
use App\Http\Controllers\Clinic\ReceptionController;
use App\Http\Controllers\Clinic\ReportController as ClinicReportController;
use App\Http\Controllers\Clinic\SubscriptionPageController;
use App\Http\Controllers\Clinic\TaskController as ClinicTaskController;
use App\Http\Controllers\Clinic\TreatmentBoardController;
use App\Http\Controllers\Clinic\TreatmentCareController;
use App\Http\Controllers\Clinic\TreatmentChargeController;
use App\Http\Controllers\Clinic\TreatmentPlanListController;
use App\Http\Controllers\Clinic\VisitController as ClinicVisitController;
use App\Http\Controllers\Clinic\WhatsAppController;
use App\Http\Controllers\Company\Admin\AddonController;
use App\Http\Controllers\Company\Admin\PackageController;
use App\Http\Controllers\Company\Administration\SettingsController as CompanyAdministrationSettingsController;
use App\Http\Controllers\Company\Calendar\CalendarController;
use App\Http\Controllers\Company\CompanyDashboardController;
use App\Http\Controllers\Company\CompanySearchController;
use App\Http\Controllers\Company\Crm\CrmDashboardController;
use App\Http\Controllers\Company\Crm\CrmDocumentController;
use App\Http\Controllers\Company\Crm\CrmSettingsController;
use App\Http\Controllers\Company\Crm\CrmTaskController;
use App\Http\Controllers\Company\Crm\DealContactController;
use App\Http\Controllers\Company\Crm\DealController;
use App\Http\Controllers\Company\Crm\DealProvisioningController;
use App\Http\Controllers\Company\Crm\DemoController;
use App\Http\Controllers\Company\Crm\LeadActivityController;
use App\Http\Controllers\Company\Crm\LeadController;
use App\Http\Controllers\Company\Crm\LeadEmailController;
use App\Http\Controllers\Company\Crm\LeadImportController;
use App\Http\Controllers\Company\Crm\LeadMergeController;
use App\Http\Controllers\Company\Crm\QuotationController;
use App\Http\Controllers\Company\Crm\SalesOperationsController;
use App\Http\Controllers\Company\Crm\SalesTargetController;
use App\Http\Controllers\Company\Crm\TaskController;
use App\Http\Controllers\Company\Crm\TeamController;
use App\Http\Controllers\Company\Crm\TrialController;
use App\Http\Controllers\Company\CustomerSuccess\AccountActivityController as CustomerSuccessActivityController;
use App\Http\Controllers\Company\CustomerSuccess\AccountController as CustomerSuccessAccountController;
use App\Http\Controllers\Company\CustomerSuccess\AccountStructureController;
use App\Http\Controllers\Company\CustomerSuccess\OverviewController as CustomerSuccessOverviewController;
use App\Http\Controllers\Company\CustomerSuccess\RenewalController as CustomerSuccessRenewalController;
use App\Http\Controllers\Company\CustomerSuccess\SetupController as CustomerSuccessSetupController;
use App\Http\Controllers\Company\CustomerSuccess\SubscriptionActionController;
use App\Http\Controllers\Company\CustomerSuccess\SubscriptionOrderController;
use App\Http\Controllers\Company\Finance\FinanceController;
use App\Http\Controllers\Company\Finance\GstReportController;
use App\Http\Controllers\Company\Finance\VendorController;
use App\Http\Controllers\Company\Integrations\ClinicWhatsAppController;
use App\Http\Controllers\Company\Integrations\IntegrationsController;
use App\Http\Controllers\Company\Lifecycle\ProvisioningController;
use App\Http\Controllers\Company\Lifecycle\SubscriptionController as LifecycleSubscriptionController;
use App\Http\Controllers\Company\Marketing\MarketingAnalyticsController;
use App\Http\Controllers\Company\Marketing\MarketingAudienceController;
use App\Http\Controllers\Company\Marketing\MarketingAutomationController;
use App\Http\Controllers\Company\Marketing\MarketingAutomationExecutionController;
use App\Http\Controllers\Company\Marketing\MarketingCampaignController;
use App\Http\Controllers\Company\Marketing\MarketingCannedReplyController;
use App\Http\Controllers\Company\Marketing\MarketingContactController;
use App\Http\Controllers\Company\Marketing\MarketingContactImportController;
use App\Http\Controllers\Company\Marketing\MarketingInstagramAccountController;
use App\Http\Controllers\Company\Marketing\MarketingInstagramPostController;
use App\Http\Controllers\Company\Marketing\MarketingLeadSourceController;
use App\Http\Controllers\Company\Marketing\MarketingMessageLogController;
use App\Http\Controllers\Company\Marketing\MarketingOverviewController;
use App\Http\Controllers\Company\Marketing\MarketingSettingsController;
use App\Http\Controllers\Company\Marketing\MarketingSuppressionController;
use App\Http\Controllers\Company\Marketing\MarketingWhatsAppAccountController;
use App\Http\Controllers\Company\Marketing\MarketingWhatsAppConversationController;
use App\Http\Controllers\Company\Marketing\MarketingWhatsAppTemplateController;
use App\Http\Controllers\Company\Marketing\MarketingWhatsAppWebhookController;
use App\Http\Controllers\Company\Operations\AuditController;
use App\Http\Controllers\Company\Operations\NotificationOpsController;
use App\Http\Controllers\Company\Operations\ReportController;
use App\Http\Controllers\Company\Operations\SupportController;
use App\Http\Controllers\Company\Operations\SupportLibraryController;
use App\Http\Controllers\Company\People\AnnouncementController;
use App\Http\Controllers\Company\People\AssetController;
use App\Http\Controllers\Company\People\AttendanceController;
use App\Http\Controllers\Company\People\ChecklistController;
use App\Http\Controllers\Company\People\CompensationComponentController;
use App\Http\Controllers\Company\People\CompensationController;
use App\Http\Controllers\Company\People\EmployeeController;
use App\Http\Controllers\Company\People\EmployeeDocumentController;
use App\Http\Controllers\Company\People\HiringController;
use App\Http\Controllers\Company\People\IncentiveController;
use App\Http\Controllers\Company\People\LeaveController;
use App\Http\Controllers\Company\People\LeaveTypeController;
use App\Http\Controllers\Company\People\MySpaceController;
use App\Http\Controllers\Company\People\PayrollController;
use App\Http\Controllers\Company\People\PerformanceController;
use App\Http\Controllers\Company\People\RoleController;
use App\Http\Controllers\Company\People\StructureController;
use App\Http\Controllers\Company\People\WorkingCalendarController;
use App\Http\Controllers\Company\People\WorkItemController;
use App\Http\Controllers\Company\Security\SecurityController;
use App\Http\Controllers\Company\Security\TwoFactorController;
use App\Http\Controllers\Company\Workflow\WorkflowController;
use App\Http\Controllers\Dev\DesignLabController;
use App\Http\Controllers\NotificationViewController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Public\LeadIntakeController;
use App\Http\Controllers\Public\OnlineBookingController;
use App\Http\Controllers\Public\PaymentRequestController;
use App\Http\Controllers\Public\QueueScreenController;
use App\Http\Controllers\QuotationShareController;
use App\Http\Controllers\Webhooks\ClinicWhatsAppWebhookController;
use App\Http\Controllers\Webhooks\LeadCaptureController;
use App\Http\Controllers\Webhooks\PaymentGatewayWebhookController;
use App\Http\Middleware\RecordDailyCheckIn;
use App\Http\Middleware\SendToOwnHome;
use App\Models\OnboardingProgress;
use App\Models\Organization;
use App\Shared\Notification\Controllers\NotificationController;
use App\Shared\Notification\Controllers\NotificationPreferenceController;
use App\Shared\Search\Controllers\GlobalSearchController;
use App\Support\ClinicAccess\ClinicAccess;
use App\Support\ClinicWorkspaces;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/* The site root is not a page of its own: the framework's welcome page said nothing about this product. */
Route::get('/', function () {
    return redirect()->route('company.login');
});

/*
 * Public lead intake.
 *
 * The only unauthenticated door into the pipeline besides the WhatsApp webhook.
 * Throttled per IP because an open POST that writes rows is exactly what gets
 * found and abused; six a minute is far above any real person filling in a form
 * and far below anything worth a bot's time.
 */
Route::get('enquiry', [LeadIntakeController::class, 'show'])->name('public.enquiry');
Route::post('enquiry', [LeadIntakeController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('public.enquiry.store');

// Public Webhook Endpoints (unauthenticated for WhatsApp Cloud API)
Route::get('webhooks/whatsapp', [MarketingWhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
Route::post('webhooks/whatsapp', [MarketingWhatsAppWebhookController::class, 'handle'])->name('webhooks.whatsapp.handle');
// Clinic patient WhatsApp numbers (OralCares common and clinic-owned): a separate business context.
/* What the client opens from the link in their email or WhatsApp: signed, expiring, no login. */
Route::get('q/{quotation}', [QuotationShareController::class, 'show'])
    ->middleware(['signed', 'throttle:60,1'])
    ->name('quotations.shared');

/* Money paid through a payment link. Authenticated by the provider's signature, not a session. */
Route::post('webhooks/payments/razorpay', [PaymentGatewayWebhookController::class, 'razorpay'])
    ->middleware('throttle:300,1')
    ->name('webhooks.payments.razorpay');

/* A website form or lead ad posting a lead in. Authenticated by the secret token in the address, not a session. */
Route::post('webhooks/lead-capture/{token}', [LeadCaptureController::class, 'store'])
    ->middleware('throttle:60,1')
    ->name('webhooks.lead-capture');

/* The same address, for a marketplace or ad platform that posts in its own format. */
Route::post('webhooks/lead-capture/{token}/{channel}', [LeadCaptureController::class, 'store'])
    ->whereIn('channel', ['indiamart', 'justdial', 'meta', 'email'])
    ->middleware('throttle:120,1')
    ->name('webhooks.lead-capture.channel');

Route::get('webhooks/clinic-whatsapp', [ClinicWhatsAppWebhookController::class, 'verify'])->name('webhooks.clinic-whatsapp.verify');
Route::post('webhooks/clinic-whatsapp', [ClinicWhatsAppWebhookController::class, 'handle'])->middleware('throttle:600,1')->name('webhooks.clinic-whatsapp.handle');

/*
 * A patient booking from the clinic's own link, when the clinic has switched
 * online booking on. Each has its own rate limit, so looking through days
 * does not use up the few bookings a visitor may send.
 */
/* Where a patient pays one bill by UPI, from the link the clinic sent: signed, expiring, no login. */
Route::get('pay/{bill}', [PaymentRequestController::class, 'show'])->whereNumber('bill')->middleware(['signed', 'throttle:60,1,pay-page'])->name('public.pay');
Route::post('pay/{bill}/paid', [PaymentRequestController::class, 'paid'])->whereNumber('bill')->middleware(['signed', 'throttle:6,1,pay-claim'])->name('public.pay.paid');
Route::get('book/{slug}', [OnlineBookingController::class, 'show'])->middleware('throttle:60,1,booking-page')->name('public.booking');
Route::post('book/{slug}', [OnlineBookingController::class, 'store'])->middleware('throttle:6,1,booking-send')->name('public.booking.store');

/* The waiting-room TV of a branch: no login, only through the signed link the desk copies. */
Route::get('waiting-room/{branch}', [QueueScreenController::class, 'show'])->whereNumber('branch')->middleware(['signed:relative', 'throttle:120,1,queue-screen'])->name('public.queue-screen');

// Development Tools
if (app()->environment('local')) {
    Route::get('/design-lab', [DesignLabController::class, 'index'])->name('design-lab');
}

// Parse the base domain (e.g., 'localhost' or 'oralcares.in')
$baseDomain = parse_url(config('app.url'), PHP_URL_HOST);

/*
 * Where an invited employee chooses their password. Outside the company portal
 * because they cannot sign in until they have done it; the single-use token is
 * the credential, and attempts are rate limited.
 */
Route::middleware('throttle:20,1')->group(function () {
    Route::get('/employee/accept-invitation/{token}', [CompanyInvitationController::class, 'show'])->name('employee.invitation.show');
    Route::post('/employee/accept-invitation/{token}', [CompanyInvitationController::class, 'accept'])->name('employee.invitation.accept');
});

// ==========================================
// PORTAL ROUTES DEFINITIONS
// ==========================================

$companyRoutes = function () {
    Route::get('/', function () {
        return redirect()->route('company.login');
    });
    Route::get('/login', [CompanyLoginController::class, 'create'])->name('company.login');
    Route::post('/login', [CompanyLoginController::class, 'store'])->middleware('throttle:company-login');
    Route::get('/two-factor-challenge', [CompanyTwoFactorChallengeController::class, 'create'])->name('company.two-factor.challenge');
    Route::post('/two-factor-challenge', [CompanyTwoFactorChallengeController::class, 'store'])
        ->middleware('throttle:company-2fa')
        ->name('company.two-factor.verify');
    Route::post('/logout', [CompanyLoginController::class, 'destroy'])->name('company.logout');

    /*
     * Password recovery and email verification live on Breeze's own routes —
     * `/forgot-password`, `/reset-password/{token}`, `/verify-email` — which
     * have working controllers behind them and now render the Company's own
     * Inertia pages.
     *
     * Ten routes used to sit here. Each rendered a form that posted to a POST
     * route nobody had registered, so every submission was a 405: the Company
     * login page's "forgot password" link led to a dead end, and magic links,
     * one-time codes, PINs, two-factor and user invitations were advertised on
     * public URLs while none of them existed. The pages they rendered are kept
     * in the design system; nothing routes to them until there is a backend.
     */
    Route::get('/session-timeout', function () {
        return Inertia::render('Auth/SessionTimeout');
    })->name('company.session-timeout');
    Route::get('/session-expired', function () {
        return Inertia::render('Auth/SessionExpired');
    })->name('company.session-expired');
    Route::get('/unauthorized', function () {
        return Inertia::render('Auth/Unauthorized');
    })->name('company.unauthorized');
    Route::get('/error/403', function () {
        return Inertia::render('Auth/Error403');
    })->name('company.error.403');
    Route::get('/error/404', function () {
        return Inertia::render('Auth/Error404');
    })->name('company.error.404');
    Route::get('/error/500', function () {
        return Inertia::render('Auth/Error500');
    })->name('company.error.500');
    Route::get('/maintenance', function () {
        return Inertia::render('Auth/Maintenance');
    })->name('company.maintenance');
    Route::get('/offline', function () {
        return Inertia::render('Auth/Offline');
    })->name('company.offline');
    Route::get('/browser-unsupported', function () {
        return Inertia::render('Auth/BrowserUnsupported');
    })->name('company.browser-unsupported');

    Route::middleware(['company_portal', RecordDailyCheckIn::class])->group(function () {
        Route::get('/dashboard', [CompanyDashboardController::class, 'index'])
            ->middleware([SendToOwnHome::class, 'can:view executive dashboard'])
            ->name('company.dashboard');

        /*
         * The Super Admin Command Center. A sibling of the Dashboard, not a replacement: the Dashboard is every
         * role's home and stays at its address, this is the one page for whoever runs the company and the system.
         */
        Route::prefix('command-center')->middleware('can:company.command-center')->name('company.command-center.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Company\CommandCenterController::class, 'index'])->name('index');
            Route::post('/refresh', [\App\Http\Controllers\Company\CommandCenterController::class, 'refresh'])->middleware('throttle:12,1')->name('refresh');
            Route::middleware('throttle:30,1')->group(function () {
                Route::post('/alerts/acknowledge', [\App\Http\Controllers\Company\CommandCenterController::class, 'acknowledge'])->name('alerts.acknowledge');
                Route::post('/alerts/assign', [\App\Http\Controllers\Company\CommandCenterController::class, 'assign'])->name('alerts.assign');
                Route::post('/alerts/resolve', [\App\Http\Controllers\Company\CommandCenterController::class, 'resolve'])->name('alerts.resolve');
                Route::post('/alerts/reopen', [\App\Http\Controllers\Company\CommandCenterController::class, 'reopen'])->name('alerts.reopen');
            });
        });

        /*
         * The role homes with no dashboard of their own elsewhere (Phase 4). Read-only; each block inside is built only
         * when the viewer holds that block's own permission.
         */
        Route::prefix('home')->name('company.home.')->group(function () {
            Route::get('people', [\App\Http\Controllers\Company\RoleHomeController::class, 'hr'])->name('hr');
            Route::get('support', [\App\Http\Controllers\Company\RoleHomeController::class, 'support'])->name('support');
            Route::get('operations', [\App\Http\Controllers\Company\RoleHomeController::class, 'operations'])->name('operations');
            Route::get('administration', [\App\Http\Controllers\Company\RoleHomeController::class, 'admin'])->name('admin');
        });

        /*
         * Everything with a date, on one calendar. Open to anyone in the company
         * portal: each source is narrowed to what that person may already read.
         */
        Route::get('/calendar', [CalendarController::class, 'index'])
            ->name('company.calendar');

        // People (HR) Module
        /*
         * Packages define what may be sold, which is configuration rather than
         * a selling surface — it belongs beside People, and its navigation
         * already sat under Admin while the code sat under CRM.
         */
        Route::prefix('admin')->name('company.admin.')->group(function () {
            Route::get('packages', [PackageController::class, 'index'])->middleware('can:crm.packages.view')->name('packages.index');
            Route::post('packages', [PackageController::class, 'store'])->middleware('can:crm.packages.manage')->name('packages.store');
            Route::put('packages/{package}', [PackageController::class, 'update'])->middleware('can:crm.packages.manage')->name('packages.update');
            Route::delete('packages/{package}', [PackageController::class, 'destroy'])->middleware('can:crm.packages.manage')->name('packages.destroy');

            Route::post('addons', [AddonController::class, 'store'])->middleware('can:crm.packages.manage')->name('addons.store');
            Route::put('addons/{addon}', [AddonController::class, 'update'])->middleware('can:crm.packages.manage')->name('addons.update');
            Route::delete('addons/{addon}', [AddonController::class, 'destroy'])->middleware('can:crm.packages.manage')->name('addons.destroy');
        });
        /*
         * A person's own page. No `can:` gate: every query is narrowed to the
         * signed-in person's employee record.
         */
        Route::prefix('me')->name('company.me.')->group(function () {
            Route::get('/', [MySpaceController::class, 'index'])->name('index');
            Route::post('/claims', [MySpaceController::class, 'storeClaim'])->middleware('throttle:20,1')->name('claims.store');
            Route::post('/leave', [MySpaceController::class, 'storeLeave'])->middleware('throttle:20,1')->name('leave.store');
            Route::post('/documents', [MySpaceController::class, 'storeDocument'])->middleware('throttle:20,1')->name('documents.store');
            Route::get('/payslips/{entry}', [MySpaceController::class, 'payslip'])->name('payslips.show');
            Route::get('/payslips/{entry}/pdf', [MySpaceController::class, 'payslipPdf'])->name('payslips.pdf');
        });
        Route::prefix('work')->name('company.work.')->group(function () {
            Route::get('/', [WorkItemController::class, 'index'])->name('index');
            Route::post('/', [WorkItemController::class, 'store'])->name('store');
            Route::put('/{item}', [WorkItemController::class, 'update'])->name('update');
            Route::post('/{item}/toggle', [WorkItemController::class, 'toggle'])->name('toggle');
            Route::delete('/{item}', [WorkItemController::class, 'destroy'])->name('destroy');
        });
        Route::prefix('performance')->name('company.performance.')->group(function () {
            Route::get('/', [PerformanceController::class, 'index'])->name('index');
            Route::post('/goals', [PerformanceController::class, 'storeGoal'])->name('goals.store');
            Route::put('/goals/{goal}', [PerformanceController::class, 'updateGoal'])->name('goals.update');
            Route::post('/goals/{goal}/progress', [PerformanceController::class, 'progress'])->name('goals.progress');
            Route::delete('/goals/{goal}', [PerformanceController::class, 'destroyGoal'])->name('goals.destroy');
            Route::post('/reviews', [PerformanceController::class, 'storeReview'])->name('reviews.store');
            Route::post('/reviews/{review}/share', [PerformanceController::class, 'shareReview'])->name('reviews.share');
        });

        Route::get('expense-receipts/{expense}', [MySpaceController::class, 'receipt'])->name('company.expense-receipts.show');

        Route::prefix('people')->name('company.people.')->group(function () {
            Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
            Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
            Route::put('/announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
            Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');

            Route::get('/assets', [AssetController::class, 'index'])->middleware('can:view-employees')->name('assets.index');
            Route::post('/assets', [AssetController::class, 'store'])->name('assets.store');
            Route::put('/assets/{asset}', [AssetController::class, 'update'])->name('assets.update');
            Route::post('/assets/{asset}/assign', [AssetController::class, 'assign'])->name('assets.assign');
            Route::post('/assets/{asset}/status', [AssetController::class, 'status'])->name('assets.status');

            Route::get('/hiring', [HiringController::class, 'index'])->name('hiring.index');
            Route::post('/hiring', [HiringController::class, 'storeOpening'])->name('hiring.openings.store');
            Route::post('/hiring/{opening}/status', [HiringController::class, 'openingStatus'])->name('hiring.openings.status');
            Route::post('/hiring/{opening}/candidates', [HiringController::class, 'storeCandidate'])->name('hiring.candidates.store');
            Route::put('/candidates/{candidate}', [HiringController::class, 'updateCandidate'])->name('hiring.candidates.update');

            Route::post('/employees/{employee}/documents', [EmployeeDocumentController::class, 'store'])->name('employees.documents.store');
            Route::get('/documents/{document}', [EmployeeDocumentController::class, 'download'])->name('documents.download');
            Route::delete('/documents/{document}', [EmployeeDocumentController::class, 'destroy'])->name('documents.destroy');
            Route::post('/employees/{employee}/checklist/start', [ChecklistController::class, 'start'])->name('employees.checklist.start');
            Route::post('/employees/{employee}/checklist', [ChecklistController::class, 'store'])->name('employees.checklist.store');
            Route::post('/checklist/{item}/toggle', [ChecklistController::class, 'toggle'])->name('checklist.toggle');

            Route::get('/employees', [EmployeeController::class, 'index'])
                ->middleware('can:view-employees')
                ->name('employees.index');
            Route::get('/employees/create', [EmployeeController::class, 'create'])
                ->middleware('can:manage-employees')
                ->name('employees.create');
            Route::get('/employees/{employee}', [EmployeeController::class, 'show'])
                ->middleware('can:view-employees')
                ->whereNumber('employee')
                ->name('employees.show');
            Route::get('/employees/{employee}/edit', [EmployeeController::class, 'edit'])
                ->middleware('can:manage-employees')
                ->name('employees.edit');
            Route::post('/employees/{employee}/invite', [EmployeeController::class, 'invite'])
                ->middleware(['can:manage-employees', 'throttle:10,1'])
                ->name('employees.invite');
            Route::post('/employees', [EmployeeController::class, 'store'])
                ->middleware('can:manage-employees')
                ->name('employees.store');
            Route::put('/employees/{employee}', [EmployeeController::class, 'update'])
                ->middleware('can:manage-employees')
                ->name('employees.update');
            /*
             * The HQ org chart. Nine departments and nine teams have existed
             * with no surface; `company_employees` files people against both.
             * Authorised by CompanyDepartmentPolicy / CompanyTeamPolicy, which
             * name `employees.view`, `departments.manage` and `teams.manage`.
             */
            /*
             * Payroll runs. Reading takes `view-payroll`, changing anything
             * takes `manage-payroll`, and approval takes `approve-payroll` —
             * the separation the old finance route lacked, where a read
             * permission authorised writing a payment.
             */
            Route::get('/payroll', [PayrollController::class, 'index'])->name('payroll.index');
            Route::post('/payroll', [PayrollController::class, 'store'])->name('payroll.store');
            Route::get('/payroll/{period}', [PayrollController::class, 'show'])->name('payroll.show');
            Route::post('/payroll/{period}/calculate', [PayrollController::class, 'calculate'])->name('payroll.calculate');
            Route::post('/payroll/{period}/transition', [PayrollController::class, 'transition'])->name('payroll.transition');
            Route::get('/payroll/{period}/payslip/{entry}', [PayrollController::class, 'payslip'])->name('payroll.payslip');
            Route::get('/payroll/{period}/payslip/{entry}/pdf', [PayrollController::class, 'payslipPdf'])->name('payroll.payslip.pdf');
            Route::post('/salary-components', [CompensationComponentController::class, 'store'])->name('salary-components.store');
            Route::patch('/salary-components/{component}', [CompensationComponentController::class, 'update'])->name('salary-components.update');

            /* Compensation belongs to the person, so it hangs off the employee. */
            Route::get('/employees/{employee}/compensation', [CompensationController::class, 'index'])->name('employees.compensation.index');
            Route::post('/employees/{employee}/compensation', [CompensationController::class, 'store'])->name('employees.compensation.store');

            /* A separate award ledger. Not payroll, and deliberately not merged. */
            Route::get('/incentives', [IncentiveController::class, 'index'])->name('incentives.index');
            Route::post('/incentives', [IncentiveController::class, 'store'])->name('incentives.store');

            /*
             * HQ attendance and leave.
             *
             * The index and detail routes carry no `can:` gate on purpose: a
             * person is entitled to their own attendance and their own leave
             * without holding a company-wide read permission, and the
             * controllers narrow every query through `PeopleScope`. Everything
             * that *writes* is gated — either by middleware here, or inside the
             * controller where which permission applies depends on the act
             * (deciding on leave takes a real reporting line or `approve-leave`,
             * and never both being ignored).
             */
            Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
            Route::post('/attendance/clock', [AttendanceController::class, 'clock'])->name('attendance.clock');
            Route::post('/attendance', [AttendanceController::class, 'store'])
                ->middleware('can:manage-attendance')
                ->name('attendance.store');
            Route::post('/attendance/{record}/correct', [AttendanceController::class, 'correct'])
                ->middleware('can:manage-attendance')
                ->name('attendance.correct');
            Route::get('/attendance/employees/{employee}', [AttendanceController::class, 'show'])->name('attendance.show');

            Route::get('/leave', [LeaveController::class, 'index'])->name('leave.index');
            Route::get('/leave/balances', [LeaveController::class, 'balances'])->name('leave.balances');
            Route::post('/leave', [LeaveController::class, 'store'])
                ->middleware('can:manage-leave')
                ->name('leave.store');
            Route::post('/leave/{leave}/decide', [LeaveController::class, 'decide'])->name('leave.decide');
            Route::post('/leave/{leave}/cancel', [LeaveController::class, 'cancel'])->name('leave.cancel');

            Route::get('/leave-types', [LeaveTypeController::class, 'index'])
                ->middleware('can:view-leave')
                ->name('leave-types.index');
            Route::post('/leave-types', [LeaveTypeController::class, 'store'])
                ->middleware('can:manage-leave')
                ->name('leave-types.store');
            Route::post('/leave-types/usual', [LeaveTypeController::class, 'storeUsual'])->name('leave-types.usual');
            Route::put('/leave-types/{leaveType}', [LeaveTypeController::class, 'update'])
                ->middleware('can:manage-leave')
                ->name('leave-types.update');
            Route::post('/leave-balances/entries', [LeaveTypeController::class, 'recordBalanceEntry'])
                ->middleware('can:manage-leave')
                ->name('leave-balances.entries.store');

            Route::get('/working-calendar', [WorkingCalendarController::class, 'index'])
                ->middleware('can:view-attendance')
                ->name('working-calendar.index');
            Route::put('/working-calendar/pattern', [WorkingCalendarController::class, 'updatePattern'])
                ->middleware('can:manage-attendance')
                ->name('working-calendar.pattern.update');
            Route::put('/working-calendar/office-hours', [WorkingCalendarController::class, 'updateOfficeHours'])
                ->middleware('can:manage-attendance')
                ->name('working-calendar.office-hours.update');
            Route::post('/working-calendar/holidays', [WorkingCalendarController::class, 'storeHoliday'])
                ->middleware('can:manage-attendance')
                ->name('working-calendar.holidays.store');
            Route::delete('/working-calendar/holidays/{holiday}', [WorkingCalendarController::class, 'destroyHoliday'])
                ->middleware('can:manage-attendance')
                ->name('working-calendar.holidays.destroy');
            Route::get('/structure', [StructureController::class, 'index'])->name('structure.index');
            Route::post('/structure/departments', [StructureController::class, 'storeDepartment'])->name('structure.departments.store');
            Route::put('/structure/departments/{department}', [StructureController::class, 'updateDepartment'])->name('structure.departments.update');
            Route::post('/structure/departments/{department}/teams', [StructureController::class, 'storeTeam'])->name('structure.teams.store');
            Route::put('/structure/departments/{department}/teams/{team}', [StructureController::class, 'updateTeam'])->name('structure.teams.update');

            /*
             * Roles are read-only: `spatie_roles` has no column marking a system
             * role, so there is no safe rule for who may edit one. Assignment is
             * writable and runs inside the role's Spatie team scope.
             */
            Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
            Route::get('/roles/{role}', [RoleController::class, 'show'])->name('roles.show');
            Route::post('/roles/{role}/assign', [RoleController::class, 'assign'])->name('roles.assign');
            Route::post('/roles/{role}/revoke', [RoleController::class, 'revoke'])->name('roles.revoke');
            Route::put('/roles/{role}/permissions', [RoleController::class, 'updatePermissions'])->middleware('throttle:30,1')->name('roles.permissions.update');
            Route::post('/roles/{role}/permissions/reset', [RoleController::class, 'resetPermissions'])->middleware('throttle:30,1')->name('roles.permissions.reset');
            Route::post('/employees/{employee}/transition', [EmployeeController::class, 'transitionStatus'])
                ->middleware('can:manage-employees')
                ->name('employees.transition');
        });

        // Finance Module
        Route::prefix('finance')->name('company.finance.')->group(function () {
            /*
             * The module's front page. Gated on `view-finance`, the permission
             * that means "may see the company's books at all" — the per-surface
             * permissions below narrow it from there.
             */
            Route::get('/', [FinanceController::class, 'overview'])
                ->middleware('can:view-finance')
                ->name('overview');
            Route::get('/vendors', [VendorController::class, 'index'])->middleware('can:view-expenses')->name('vendors.index');
            Route::post('/vendors', [VendorController::class, 'store'])->middleware('can:manage-expenses')->name('vendors.store');
            Route::put('/vendors/{vendor}', [VendorController::class, 'update'])->middleware('can:manage-expenses')->name('vendors.update');
            Route::post('/recurring', [VendorController::class, 'storeRecurring'])->middleware('can:manage-expenses')->name('recurring.store');
            Route::put('/recurring/{recurring}', [VendorController::class, 'updateRecurring'])->middleware('can:manage-expenses')->name('recurring.update');
            Route::post('/recurring/{recurring}/toggle', [VendorController::class, 'toggleRecurring'])->middleware('can:manage-expenses')->name('recurring.toggle');
            Route::get('/gst', [GstReportController::class, 'index'])->middleware('can:view-invoices')->name('gst.index');
            Route::get('/gst/export', [GstReportController::class, 'export'])->middleware('can:view-invoices')->name('gst.export');

            Route::get('/revenue', [FinanceController::class, 'revenue'])
                ->middleware('can:view-revenue')
                ->name('revenue.index');
            Route::get('/invoices', [FinanceController::class, 'invoices'])
                ->middleware('can:view-invoices')
                ->name('invoices.index');
            /*
             * Handing money back, and correcting an invoice, are not reading
             * one. Both take `manage-refunds`, which no read permission implies,
             * and both are limited server-side to what was paid or what is left.
             */
            Route::post('/invoices/{invoice}/refunds', [FinanceController::class, 'refund'])
                ->middleware(['can:manage-refunds', 'throttle:20,1'])
                ->name('invoices.refund');
            Route::post('/invoices/{invoice}/credit-notes', [FinanceController::class, 'creditNote'])
                ->middleware(['can:manage-refunds', 'throttle:20,1'])
                ->name('invoices.credit-note');
            Route::get('/invoices/{invoice}/pdf', [FinanceController::class, 'invoicePdf'])
                ->middleware('can:view-invoices')
                ->name('invoices.pdf');
            Route::get('/invoices/{invoice}/credit-notes/{payment}', [FinanceController::class, 'creditNoteDocument'])
                ->middleware('can:view-invoices')
                ->scopeBindings()
                ->name('invoices.credit-note.show');
            Route::get('/invoices/{invoice}/credit-notes/{payment}/pdf', [FinanceController::class, 'creditNotePdf'])
                ->middleware('can:view-invoices')
                ->scopeBindings()
                ->name('invoices.credit-note.pdf');
            Route::get('/payments', [FinanceController::class, 'payments'])
                ->middleware('can:view-payments')
                ->name('payments.index');
            /* Money received against any bill: a sale, a renewal, an upgrade or an add-on. */
            Route::post('/payments/{payment}/void', [FinanceController::class, 'voidPayment'])
                ->middleware(['can:manage-refunds', 'throttle:20,1'])
                ->name('payments.void');
            Route::post('/payments/{quotation}', [FinanceController::class, 'receivePayment'])
                ->middleware('can:view-payments')
                ->name('payments.store');
            Route::get('/expenses', [FinanceController::class, 'expensesIndex'])
                ->middleware('can:view-expenses')
                ->name('expenses.index');
            /*
             * Writing an expense is not reading one.
             *
             * This POST was gated on `can:view-expenses` and the row it wrote
             * was saved `approved` in the same request, so anybody who could
             * read the ledger could enter and self-approve any amount.
             * Submitting now takes `manage-expenses`; the approval step takes
             * `approve-expenses` and is authorized inside the controller,
             * because which one applies depends on the target state.
             */
            Route::post('/expenses', [FinanceController::class, 'expensesStore'])
                ->middleware('can:manage-expenses')
                ->name('expenses.store');
            Route::post('/expenses/{expense}/transition', [FinanceController::class, 'expensesTransition'])
                ->middleware('can:view-expenses')
                ->name('expenses.transition');
            /*
             * `GET /company/finance/payroll` — the legacy payroll register —
             * is gone.
             *
             * It was the last reader of the eighteen `company_payrolls` rows
             * that predate periods, compensation and approval, and that
             * People's own payroll code describes as "shown, counted and never
             * touched". Its menu entry had already been removed for that
             * reason, which left a live, gated route that nothing linked to: a
             * second door onto dead data, still reachable by URL and still
             * bookmarkable.
             *
             * Payroll is `company.people.payroll.*` and nowhere else. The
             * `company_payrolls` table and `FinanceController::payrollIndex()`
             * are untouched — removing the route is a navigation change, and
             * deleting the rows would not be.
             */
        });

        /*
         * Security and access review.
         *
         * Read-only. Roles are changed where they already are, in People; this
         * reports what access exists and where a Company route is not enforcing
         * any. Gated on the permission that already means "may see what happened
         * here" rather than a new one.
         */
        Route::get('/security', [SecurityController::class, 'index'])
            ->middleware('can:view-audit-logs')
            ->name('company.security.index');

        /*
         * Ending a company user's session. The one write on this page, so it
         * takes the permission that already governs who holds company access
         * rather than the read-only audit permission above.
         */
        /*
         * The signed-in user's own authenticator app. Any company user may set
         * it up; the middleware holds enforced users here until they have.
         */
        Route::prefix('/account/two-factor')->name('company.two-factor.')->group(function () {
            Route::get('/', [TwoFactorController::class, 'show'])->name('show');
            Route::post('/start', [TwoFactorController::class, 'start'])->middleware('throttle:10,1')->name('start');
            Route::post('/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:company-2fa')->name('confirm');
            Route::post('/recovery-codes', [TwoFactorController::class, 'regenerate'])->middleware('throttle:5,1')->name('regenerate');
            Route::post('/disable', [TwoFactorController::class, 'disable'])->middleware('throttle:5,1')->name('disable');
        });

        Route::post('/security/sessions/{session}/revoke', [SecurityController::class, 'revokeSession'])
            ->middleware(['can:roles.manage', 'throttle:20,1'])
            ->where('session', '[a-f0-9]{12}')
            ->name('company.security.sessions.revoke');

        /*
         * Integrations — what this company is connected to, and whether it is
         * still working.
         *
         * Read-only. Numbers are connected and disconnected in Marketing
         * settings, which owns that flow; nothing here retries or re-sends.
         * `view-integrations` already existed and gated nothing, because until
         * now there was no integrations route at all.
         */
        Route::get('/integrations', [IntegrationsController::class, 'index'])
            ->middleware('can:view-integrations')
            ->name('company.integrations.index');

        // Clinic WhatsApp: the common number and each clinic's own number, configured by OralCares.
        Route::prefix('clinic-whatsapp')->name('company.clinic-whatsapp.')->group(function () {
            Route::get('/', [ClinicWhatsAppController::class, 'index'])->name('index');
            Route::get('/clinics', [ClinicWhatsAppController::class, 'clinics'])->name('clinics');
            Route::post('/connections', [ClinicWhatsAppController::class, 'store'])->name('connections.store');
            Route::put('/connections/{connection}', [ClinicWhatsAppController::class, 'update'])->name('connections.update');
            Route::post('/connections/{connection}/activate', [ClinicWhatsAppController::class, 'activate'])->name('connections.activate');
            Route::post('/connections/{connection}/disable', [ClinicWhatsAppController::class, 'disable'])->name('connections.disable');
            Route::post('/connections/{connection}/check', [ClinicWhatsAppController::class, 'check'])->middleware('throttle:10,1')->name('connections.check');
            Route::post('/connections/{connection}/templates', [ClinicWhatsAppController::class, 'template'])->name('connections.templates.store');
            Route::post('/connections/{connection}/templates/defaults', [ClinicWhatsAppController::class, 'seedTemplates'])->name('connections.templates.defaults');
        });

        /*
         * Workflow administration — what the workflow engine has been
         * configured to do, across tenants.
         *
         * Read-only. The engine is clinic-scoped by schema: a definition belongs
         * to a clinic, a run to a clinical encounter, and a history entry names
         * a clinic employee as its performer. HQ oversees it; whether HQ may
         * author a tenant's workflow is a business decision, so no write route
         * exists. `view-platform` was already seeded and gated nothing.
         */
        Route::get('/workflows', [WorkflowController::class, 'index'])
            ->middleware('can:view-platform')
            ->name('company.workflows.index');

        /*
         * Centralized Settings — the one canonical configuration hub for
         * Company/HQ, replacing the per-module Settings links that used to
         * each point somewhere different (a module overview, `/profile`, even
         * Security).
         *
         * It renders no privileged data of its own: every section is either a
         * structural placeholder or a card that deep-links to the existing,
         * already-gated route for that concern (Marketing Settings, Roles &
         * Permissions, Leave Types, ...). Authorization for that content still
         * happens on arrival, exactly as it did before this page existed, so
         * this route itself needs nothing beyond the company-portal auth the
         * whole group already requires.
         */
        Route::get('/administration/settings', [CompanyAdministrationSettingsController::class, 'index'])
            ->name('company.administration.settings.index');

        /* The company profile: the seller on every quotation and invoice. Only a settings manager may change it. */
        Route::put('/administration/settings/company', [CompanyAdministrationSettingsController::class, 'updateCompany'])
            ->middleware('can:company.settings.manage')
            ->name('company.administration.settings.company');

        /*
         * Legacy redirects (301) for backwards compatibility.
         * Exactly ONE legacy route per old URL, preserving legacy named routes.
         *
         * Each keeps the permission its destination asks for. A redirect with
         * no middleware answers 301 to somebody the target would refuse, which
         * turns a clean 403 into a bounce into a 403 somewhere else — the same
         * mistake the CRM block below already carries a comment about.
         */
        Route::get('subscriptions', function () {
            return redirect()->to('/company/customer-success/subscriptions', 301);
        })->middleware('can:view-subscriptions')->name('company.subscriptions.index');
        Route::get('subscriptions/{subscription}', function (string $subscription) {
            return redirect()->to("/company/customer-success/subscriptions/{$subscription}", 301);
        })->middleware('can:view-subscriptions')->name('company.subscriptions.show');
        Route::get('usage', function () {
            return redirect()->to('/company/customer-success/usage', 301);
        })->middleware('can:view-usage')->name('company.usage.index');
        Route::get('lifecycle', function () {
            return redirect()->to('/company/customer-success/lifecycle', 301);
        })->middleware('can:view-provisioning')->name('company.lifecycle.index');
        Route::get('lifecycle/{organization}', function (string $organization) {
            return redirect()->to("/company/customer-success/accounts/{$organization}?tab=lifecycle", 301);
        })->middleware('can:view-provisioning')->name('company.lifecycle.show');

        /*
         * Customer Operations — support, reporting, audit and notification ops.
         *
         * Every read is gated; every write takes the matching manage
         * permission. Audit and notification ops carry no write route at all:
         * a history that can be revised is not a history, and delivery
         * outcomes are a record of what happened.
         */
        Route::prefix('support')->name('company.support.')->group(function () {
            Route::get('/', [SupportController::class, 'index'])
                ->middleware('can:view-support')
                ->name('index');
            Route::post('/', [SupportController::class, 'store'])
                ->middleware('can:manage-support')
                ->name('store');
            Route::post('/sla', [SupportController::class, 'updateSla'])
                ->middleware('can:manage-support')
                ->name('sla.update');
            Route::get('/library', [SupportLibraryController::class, 'index'])->middleware('can:view-support')->name('library.index');
            Route::post('/library', [SupportLibraryController::class, 'store'])->middleware('can:manage-support')->name('library.store');
            Route::put('/library/{reply}', [SupportLibraryController::class, 'update'])->middleware('can:manage-support')->name('library.update');
            Route::delete('/library/{reply}', [SupportLibraryController::class, 'destroy'])->middleware('can:manage-support')->name('library.destroy');

            Route::get('/{ticket}', [SupportController::class, 'show'])
                ->middleware('can:view-support')
                ->name('show');
            Route::post('/{ticket}/comment', [SupportController::class, 'comment'])
                ->middleware('can:manage-support')
                ->name('comment');
            Route::post('/{ticket}/update', [SupportController::class, 'update'])
                ->middleware('can:manage-support')
                ->name('update');
        });

        Route::get('/reports', [ReportController::class, 'index'])
            ->middleware('can:view-reports')
            ->name('company.reports.index');
        Route::get('/reports/export', [ReportController::class, 'export'])
            ->middleware('can:view-reports')
            ->name('company.reports.export');

        Route::get('/audit', [AuditController::class, 'index'])
            ->middleware('can:view-audit-logs')
            ->name('company.audit.index');

        Route::get('/notifications-ops', [NotificationOpsController::class, 'index'])
            ->middleware('can:view-notifications')
            ->name('company.notifications.ops');

        // Record search for the header palette. Each group inside is gated by its own module permission.
        Route::get('/search', CompanySearchController::class)
            ->middleware(['can:company.search', 'throttle:api-global-search'])
            ->name('company.search');

        // Marketing Module (M-1 Contacts Foundation)
        /*
         * Marketing, gated at the group.
         *
         * Every route in here enforced nothing: no `can:` middleware and no
         * authorization call in any action, so any authenticated company user
         * could launch a campaign, delete contacts, connect or delete a
         * WhatsApp account, and throw the emergency broadcast freeze. Forty-four
         * of them wrote data.
         *
         * `view-marketing` already existed for exactly this and was gated on by
         * nothing. Gating the group is the smallest correct fix; the settings
         * and killswitch routes below narrow further onto the two permissions
         * that were seeded for them and likewise never used.
         */
        Route::prefix('marketing')->name('company.marketing.')->middleware('can:view-marketing')->group(function () {
            // Import Batches — list and detail (must be before resource routes)
            Route::get('contacts/import', [MarketingContactImportController::class, 'index'])->name('contacts.import.index');
            Route::get('contacts/import/template', [MarketingContactImportController::class, 'template'])->name('contacts.import.template');
            Route::post('contacts/import/preview', [MarketingContactImportController::class, 'preview'])->middleware('can:manage-marketing-contacts')
                ->name('contacts.import.preview');
            Route::post('contacts/import/process', [MarketingContactImportController::class, 'process'])->middleware('can:manage-marketing-contacts')
                ->name('contacts.import.process');
            Route::get('contacts/import/status/{import}', [MarketingContactImportController::class, 'status'])->name('contacts.import.status');
            Route::get('contacts/import/{import}', [MarketingContactImportController::class, 'show'])->name('contacts.import.show');
            Route::get('contacts/export', [MarketingContactController::class, 'export'])->middleware('can:manage-marketing-contacts')
                ->name('contacts.export');
            Route::get('contacts/{id}/merge-candidates', [MarketingContactController::class, 'mergeCandidates'])->whereNumber('id')
                ->name('contacts.merge-candidates');
            Route::post('contacts/{id}/merge', [MarketingContactController::class, 'merge'])->whereNumber('id')->middleware('can:manage-marketing-contacts')
                ->name('contacts.merge');
            Route::post('contacts/bulk-tag', [MarketingContactController::class, 'bulkTag'])->middleware('can:manage-marketing-contacts')
                ->name('contacts.bulk-tag');
            // Scoped to what the controller implements — a bare resource()
            // also registers create/edit, which 500 on the missing methods.
            // Contacts are created and edited through a modal on the index.
            Route::resource('contacts', MarketingContactController::class)
                ->only(['index', 'store', 'show', 'update', 'destroy'])
                ->middlewareFor(['store', 'update', 'destroy'], 'can:manage-marketing-contacts');

            // Audiences Management
            Route::post('audiences/preview-count', [MarketingAudienceController::class, 'previewCount'])->name('audiences.preview-count');
            Route::post('audiences/{audience}/duplicate', [MarketingAudienceController::class, 'duplicate'])->middleware('can:manage-marketing-contacts')->name('audiences.duplicate');
            Route::resource('audiences', MarketingAudienceController::class)
                ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'can:manage-marketing-contacts');

            // WhatsApp Account Management
            Route::get('whatsapp', [MarketingWhatsAppAccountController::class, 'index'])->name('whatsapp.index');
            Route::post('whatsapp', [MarketingWhatsAppAccountController::class, 'store'])->middleware('can:manage-marketing-settings')->name('whatsapp.store');
            Route::delete('whatsapp/{id}', [MarketingWhatsAppAccountController::class, 'destroy'])->middleware('can:manage-marketing-settings')->name('whatsapp.destroy');
            Route::post('whatsapp/{id}/test', [MarketingWhatsAppAccountController::class, 'testConnection'])->middleware('can:manage-marketing-settings')->name('whatsapp.test');

            // WhatsApp Conversations Workspace
            Route::get('conversations/search-leads', [MarketingWhatsAppConversationController::class, 'searchLeads'])->name('conversations.search-leads');
            Route::get('messages', [MarketingMessageLogController::class, 'index'])->name('messages.index');
            Route::get('conversations', [MarketingWhatsAppConversationController::class, 'index'])->name('conversations.index');
            Route::get('conversations-recent', [MarketingWhatsAppConversationController::class, 'recent'])->name('conversations.recent');
            Route::get('conversations/{id}/messages', [MarketingWhatsAppConversationController::class, 'messages'])->name('conversations.messages');
            Route::post('conversations/{id}/reply', [MarketingWhatsAppConversationController::class, 'reply'])->name('conversations.reply');
            Route::post('conversations/{id}/read', [MarketingWhatsAppConversationController::class, 'markRead'])->name('conversations.read');
            Route::post('conversations/{id}/create-lead', [MarketingWhatsAppConversationController::class, 'createLead'])->name('conversations.create-lead');
            Route::post('conversations/{id}/link-lead', [MarketingWhatsAppConversationController::class, 'linkLead'])->name('conversations.link-lead');
            Route::post('conversations/{id}/status/{status}', [MarketingWhatsAppConversationController::class, 'setStatus'])->name('conversations.status');
            Route::get('conversations/{id}/messages/{messageId}/media', [MarketingWhatsAppConversationController::class, 'media'])->whereNumber(['id', 'messageId'])->name('conversations.media');
            Route::get('conversations/{id}/notes', [MarketingWhatsAppConversationController::class, 'notes'])->name('conversations.notes');
            Route::post('conversations/{id}/notes', [MarketingWhatsAppConversationController::class, 'addNote'])->name('conversations.notes.store');
            Route::get('canned-replies', [MarketingCannedReplyController::class, 'index'])->name('canned-replies.index');
            Route::post('canned-replies', [MarketingCannedReplyController::class, 'store'])->name('canned-replies.store');
            Route::put('canned-replies/{id}', [MarketingCannedReplyController::class, 'update'])->whereNumber('id')->name('canned-replies.update');
            Route::delete('canned-replies/{id}', [MarketingCannedReplyController::class, 'destroy'])->whereNumber('id')->name('canned-replies.destroy');
            Route::post('canned-replies/{id}/used', [MarketingCannedReplyController::class, 'used'])->whereNumber('id')->name('canned-replies.used');

            /* Where leads come from: tracked WhatsApp links and the address a form or ad posts to. */
            Route::get('lead-sources', [MarketingLeadSourceController::class, 'index'])->name('lead-sources.index');
            Route::post('lead-sources', [MarketingLeadSourceController::class, 'store'])->middleware('can:manage-marketing-settings')->name('lead-sources.store');
            Route::put('lead-sources/{id}', [MarketingLeadSourceController::class, 'update'])->whereNumber('id')->middleware('can:manage-marketing-settings')->name('lead-sources.update');
            Route::delete('lead-sources/{id}', [MarketingLeadSourceController::class, 'destroy'])->whereNumber('id')->middleware('can:manage-marketing-settings')->name('lead-sources.destroy');
            Route::post('lead-sources/capture-token', [MarketingLeadSourceController::class, 'regenerateToken'])->middleware('can:manage-marketing-settings')->name('lead-sources.capture-token');
            Route::post('conversations/{id}/assign', [MarketingWhatsAppConversationController::class, 'assign'])->name('conversations.assign');

            // Templates Management
            Route::get('templates', [MarketingWhatsAppTemplateController::class, 'index'])->name('templates.index');
            Route::post('templates', [MarketingWhatsAppTemplateController::class, 'store'])->middleware('can:manage-marketing-templates')->name('templates.store');
            Route::post('templates/requirements/{key}', [MarketingWhatsAppTemplateController::class, 'storeRequirement'])->middleware('can:manage-marketing-templates')->name('templates.requirements.store');
            Route::delete('templates/{template}', [MarketingWhatsAppTemplateController::class, 'destroy'])->middleware('can:manage-marketing-templates')->name('templates.destroy');
            Route::post('templates/sync', [MarketingWhatsAppTemplateController::class, 'sync'])->middleware('can:manage-marketing-templates')->name('templates.sync');

            // Instagram Content Automation (AI draft -> human approval -> auto-publish)
            Route::get('instagram/settings', [MarketingInstagramAccountController::class, 'index'])->name('instagram.settings');
            Route::post('instagram/settings', [MarketingInstagramAccountController::class, 'store'])->middleware('can:manage-marketing-settings')->name('instagram.settings.store');
            Route::delete('instagram/settings/{id}', [MarketingInstagramAccountController::class, 'destroy'])->middleware('can:manage-marketing-settings')->name('instagram.settings.destroy');
            Route::post('instagram/settings/{id}/test', [MarketingInstagramAccountController::class, 'testConnection'])->middleware('can:manage-marketing-settings')->name('instagram.settings.test');
            Route::post('instagram/settings/ai', [MarketingInstagramAccountController::class, 'saveAiSettings'])->middleware('can:manage-marketing-settings')->name('instagram.settings.ai');
            Route::post('instagram/settings/automation', [MarketingInstagramAccountController::class, 'saveAutomationSettings'])->middleware('can:manage-marketing-settings')->name('instagram.settings.automation');
            Route::post('instagram/settings/logo', [MarketingInstagramAccountController::class, 'uploadLogo'])->middleware('can:manage-marketing-settings')->name('instagram.settings.logo');

            Route::get('instagram', [MarketingInstagramPostController::class, 'index'])->name('instagram.index');
            Route::post('instagram/generate', [MarketingInstagramPostController::class, 'generate'])->middleware('can:send-marketing-campaigns')->name('instagram.generate');
            Route::put('instagram/{id}', [MarketingInstagramPostController::class, 'update'])->middleware('can:send-marketing-campaigns')->name('instagram.update');
            Route::post('instagram/{id}/approve', [MarketingInstagramPostController::class, 'approve'])->middleware('can:send-marketing-campaigns')->name('instagram.approve');
            Route::post('instagram/{id}/retry', [MarketingInstagramPostController::class, 'retry'])->middleware('can:send-marketing-campaigns')->name('instagram.retry');
            Route::post('instagram/{id}/reject', [MarketingInstagramPostController::class, 'reject'])->middleware('can:send-marketing-campaigns')->name('instagram.reject');
            Route::delete('instagram/{id}', [MarketingInstagramPostController::class, 'destroy'])->middleware('can:send-marketing-campaigns')->name('instagram.destroy');

            // Campaigns Management
            Route::get('campaigns', [MarketingCampaignController::class, 'index'])->name('campaigns.index');
            Route::get('campaigns/create', [MarketingCampaignController::class, 'create'])->name('campaigns.create');
            Route::post('campaigns', [MarketingCampaignController::class, 'store'])->middleware('can:send-marketing-campaigns')
                ->name('campaigns.store');
            Route::get('campaigns/{campaign}', [MarketingCampaignController::class, 'show'])->name('campaigns.show');
            Route::get('campaigns/{campaign}/export', [MarketingCampaignController::class, 'export'])->name('campaigns.export');
            Route::post('campaigns/{campaign}/launch', [MarketingCampaignController::class, 'launch'])->middleware('can:send-marketing-campaigns')
                ->name('campaigns.launch');
            Route::post('campaigns/{campaign}/pause', [MarketingCampaignController::class, 'pause'])->middleware('can:send-marketing-campaigns')
                ->name('campaigns.pause');
            Route::post('campaigns/{campaign}/cancel', [MarketingCampaignController::class, 'cancel'])->middleware('can:send-marketing-campaigns')
                ->name('campaigns.cancel');
            Route::post('campaigns/{campaign}/retry-failed', [MarketingCampaignController::class, 'retryFailed'])->middleware('can:send-marketing-campaigns')
                ->name('campaigns.retry-failed');
            Route::post('campaigns/{campaign}/duplicate', [MarketingCampaignController::class, 'duplicate'])->middleware('can:send-marketing-campaigns')
                ->name('campaigns.duplicate');

            // Automations Management
            Route::get('automations', [MarketingAutomationController::class, 'index'])->name('automations.index');
            Route::get('automations/create', [MarketingAutomationController::class, 'create'])->name('automations.create');
            Route::post('automations', [MarketingAutomationController::class, 'store'])->middleware('can:send-marketing-campaigns')->name('automations.store');
            Route::post('automations/recipes/{key}', [MarketingAutomationController::class, 'installRecipe'])->middleware('throttle:20,1')->middleware('can:send-marketing-campaigns')->name('automations.recipes.install');
            Route::get('automations/{id}', [MarketingAutomationController::class, 'show'])->name('automations.show');
            Route::get('automations/{id}/edit', [MarketingAutomationController::class, 'edit'])->name('automations.edit');
            Route::put('automations/{id}', [MarketingAutomationController::class, 'update'])->middleware('can:send-marketing-campaigns')->name('automations.update');
            Route::post('automations/{id}/activate', [MarketingAutomationController::class, 'activate'])->middleware('can:send-marketing-campaigns')->name('automations.activate');
            Route::post('automations/{id}/pause', [MarketingAutomationController::class, 'pause'])->middleware('can:send-marketing-campaigns')->name('automations.pause');
            Route::post('automations/{id}/resume', [MarketingAutomationController::class, 'resume'])->middleware('can:send-marketing-campaigns')->name('automations.resume');
            Route::post('automations/{id}/archive', [MarketingAutomationController::class, 'archive'])->middleware('can:send-marketing-campaigns')->name('automations.archive');
            Route::post('automations/{id}/duplicate', [MarketingAutomationController::class, 'duplicate'])->middleware('can:send-marketing-campaigns')->name('automations.duplicate');

            // Execution History
            // Every run across every automation — what the Execution Logs nav entry means.
            Route::get('executions', [MarketingAutomationExecutionController::class, 'index'])->name('executions.index');
            Route::get('automations/{id}/executions', [MarketingAutomationExecutionController::class, 'index'])->name('automations.executions.index');
            Route::get('automations/executions/{executionId}', [MarketingAutomationExecutionController::class, 'show'])->name('automations.executions.show');

            // Analytics & Attribution Foundation
            Route::get('analytics', [MarketingAnalyticsController::class, 'index'])->name('analytics.index');
            Route::get('analytics/campaigns/{id}', [MarketingAnalyticsController::class, 'campaign'])->name('analytics.campaign');
            Route::get('analytics/audiences/{id}', [MarketingAnalyticsController::class, 'audience'])->name('analytics.audience');
            Route::get('analytics/journey/{contact}', [MarketingAnalyticsController::class, 'journey'])->name('analytics.journey');
            Route::get('analytics/export', [MarketingAnalyticsController::class, 'export'])->name('analytics.export');

            // Suppression & Compliance Center Foundation
            Route::get('suppression', [MarketingSuppressionController::class, 'index'])->name('suppression.index');
            Route::get('suppression/{contact}', [MarketingSuppressionController::class, 'show'])->name('suppression.show');
            Route::post('suppression/{contact}/suppress', [MarketingSuppressionController::class, 'suppress'])->middleware('can:manage-marketing-compliance')
                ->name('suppression.suppress');
            Route::post('suppression/{contact}/unsuppress', [MarketingSuppressionController::class, 'unsuppress'])->middleware('can:manage-marketing-compliance')
                ->name('suppression.unsuppress');
            Route::post('suppression/{contact}/opt-out', [MarketingSuppressionController::class, 'optOut'])->middleware('can:manage-marketing-compliance')
                ->name('suppression.opt-out');

            // Settings & Governance Controls Foundation
            Route::get('settings', [MarketingSettingsController::class, 'index'])->name('settings.index');
            Route::put('settings', [MarketingSettingsController::class, 'update'])->middleware('can:manage-marketing-settings')->name('settings.update');
            Route::post('settings/emergency-freeze', [MarketingSettingsController::class, 'toggleEmergencyFreeze'])->middleware('can:emergency-marketing-killswitch')->name('settings.emergency-freeze');

            // Marketing Overview Dashboard
            Route::get('overview', [MarketingOverviewController::class, 'index'])->name('overview');

            // The bare module URL is what people type; send it to the overview rather than a 404.
            Route::redirect('/', '/company/marketing/overview');
        });

        // Enterprise CRM (Phase E-2)
        //
        // Every route in this group carries a `can:` guard scoped to the
        // narrowest applicable permission. These names resolve through
        // App\Support\CrmPermissions, which also accepts the legacy dot/snake
        // permission conventions still present on some seeded roles. Master
        // admins bypass via the Gate::before hook in AppServiceProvider.
        Route::prefix('crm')->name('company.crm.')->group(function () {
            Route::get('/', [CrmDashboardController::class, 'index'])->middleware('can:crm.dashboard.view')->name('dashboard');
            Route::get('overview', [CrmDashboardController::class, 'index'])->middleware('can:crm.dashboard.view')->name('overview');

            /* How the sales side behaves, kept inside CRM: quiet-deal days, discounts, trials, what runs by itself. */
            Route::get('settings', [CrmSettingsController::class, 'index'])->middleware('can:crm.dashboard.view')->name('settings.index');
            Route::put('settings', [CrmSettingsController::class, 'update'])->middleware('can:company.crm.settings.manage')->name('settings.update');
            Route::get('my-workspace', [LeadController::class, 'myWorkspace'])->middleware('can:viewAny,App\Models\Lead')->name('my-workspace');
            // Phase 4: Accounts moved to Customer Success; legacy routes preserve authorization and redirect
            Route::redirect('organizations', '/company/customer-success/accounts')
                ->middleware('can:viewAny,App\Models\Organization')
                ->name('organizations.index');
            Route::get('organizations/{organization}', fn (Organization $organization) => redirect("/company/customer-success/accounts/{$organization->id}"))
                ->middleware('can:view,organization')
                ->name('organizations.show');
            Route::put('organizations/{organization}', [CustomerSuccessAccountController::class, 'update'])
                ->middleware('can:update,organization')
                ->name('organizations.update');

            /*
             * The standalone contacts directory is gone.
             *
             * It was a second people system: its own list, its own modal and
             * its own write endpoints, none of which the deal ever used. Deal
             * contacts are managed on the Deal Profile through
             * `leads/{lead}/contacts/*`, which stamps the organisation, keeps
             * the WhatsApp number and enforces one primary per deal — three
             * things the directory's endpoints did not do. The `contacts`
             * table and the Contact model are untouched; only the duplicate
             * surface over them has been removed.
             */

            // Sales Teams & Assignment Configuration
            Route::get('targets', [SalesTargetController::class, 'index'])->middleware('can:crm.targets.view')->name('targets.index');
            Route::post('targets', [SalesTargetController::class, 'store'])->name('targets.store');
            Route::post('targets/copy', [SalesTargetController::class, 'copy'])->name('targets.copy');
            Route::post('targets/{userId}/paid', [SalesTargetController::class, 'paid'])->whereNumber('userId')->name('targets.paid');
            Route::get('teams', [TeamController::class, 'index'])->middleware('can:crm.teams.view')->name('teams.index');
            Route::get('teams/{team}', [TeamController::class, 'show'])->middleware('can:crm.teams.view')->name('teams.show');
            Route::post('teams', [TeamController::class, 'store'])->middleware('can:crm.teams.manage')->name('teams.store');
            Route::put('teams/{team}', [TeamController::class, 'update'])->middleware('can:crm.teams.manage')->name('teams.update');
            Route::post('teams/{team}/members', [TeamController::class, 'addMember'])->middleware('can:crm.teams.manage')->name('teams.members.store');
            Route::delete('teams/{team}/members/{user}', [TeamController::class, 'removeMember'])->middleware('can:crm.teams.manage')->name('teams.members.destroy');
            Route::post('teams/{team}/toggle-active', [TeamController::class, 'toggleActive'])->middleware('can:crm.teams.manage')->name('teams.toggle-active');
            Route::delete('teams/{team}', [TeamController::class, 'destroy'])->middleware('can:crm.teams.manage')->name('teams.destroy');

            // Packages (trial + subscription plan catalog)

            // Deals — the one destination over the `leads` table.
            //
            // Leads and Sales Pipeline were two pages over the same rows with
            // two filter engines. Both legacy URLs now redirect here rather
            // than breaking bookmarks, and the board is a view of this page
            // rather than a separate product.
            Route::get('deals', [DealController::class, 'index'])
                ->middleware('can:viewAny,App\Models\Lead')
                ->name('deals.index');

            // The legacy URLs keep their authorization. A bare
            // Route::redirect carries no middleware, which would have
            // turned a 403 into a redirect for a user with no CRM access.
            Route::redirect('pipeline', '/company/crm/deals')
                ->middleware('can:viewAny,App\Models\Lead')
                ->name('pipeline');

            Route::redirect('leads/pipeline', '/company/crm/deals')
                ->middleware('can:viewAny,App\Models\Lead')
                ->name('leads.pipeline');
            Route::post('leads/batch-reassign', [LeadController::class, 'batchReassign'])->middleware('can:create,App\Models\Lead')->name('leads.batch-reassign');
            /*
             * Bulk stage moves honour the same per-deal requirements the detail
             * page does — a deal missing a quotation is skipped, not forced —
             * and "mark lost" is this route with a status and a reason rather
             * than an endpoint of its own.
             */
            Route::post('leads/batch-stage', [LeadController::class, 'batchStage'])->middleware('can:create,App\Models\Lead')->name('leads.batch-stage');
            Route::post('leads/batch-task', [LeadController::class, 'batchTask'])->middleware('can:create,App\Models\Lead')->name('leads.batch-task');

            /*
             * A person's own named cuts of the Deals list. Personal by
             * definition, so destroy is scoped to the owner rather than to a
             * policy — there is nobody else a saved view could belong to.
             */
            /*
             * Asked while the create form is being filled in, so a possible
             * duplicate is a warning rather than something you discover after
             * making one. Read-only; a match is not an error.
             */
            Route::get('deals/check-duplicate', [DealController::class, 'checkDuplicate'])->name('deals.check-duplicate');

            Route::post('deals/views', [DealController::class, 'storeSavedView'])->name('deals.views.store');
            Route::delete('deals/views/{savedView}', [DealController::class, 'destroySavedView'])->name('deals.views.destroy');
            Route::get('leads/{lead}/merge-candidates', [LeadMergeController::class, 'candidates'])->name('leads.merge-candidates');
            Route::post('leads/{lead}/merge', [LeadMergeController::class, 'store'])->name('leads.merge');
            Route::post('leads/{lead}/assign', [LeadController::class, 'assign'])->name('leads.assign');
            Route::post('leads/{lead}/convert', [LeadController::class, 'convert'])->name('leads.convert');
            Route::post('leads/{lead}/transition', [LeadController::class, 'transitionStage'])->name('leads.transition');
            /* The one way out of Lost, and it asks why. */
            Route::post('leads/{lead}/reopen', [LeadController::class, 'reopen'])->name('leads.reopen');
            Route::post('leads/{lead}/communications', [LeadController::class, 'logCommunication'])->name('leads.communications');
            Route::post('leads/{lead}/whatsapp', [LeadController::class, 'sendWhatsApp'])->name('leads.whatsapp');
            /* Start clinic setup again for a deal whose earlier setup was cancelled. Always a new run, always explicit. */
            Route::post('leads/{lead}/provisioning/replace', [DealProvisioningController::class, 'replace'])
                ->middleware(['can:cs.accounts.manage', 'throttle:10,1'])
                ->name('leads.provisioning.replace');
            Route::post('leads/{lead}/email', [LeadEmailController::class, 'store'])->name('leads.email.store');
            Route::post('leads/{lead}/email/{thread}/retry', [LeadEmailController::class, 'retry'])->name('leads.email.retry');
            Route::post('leads/{lead}/call-disposition', [LeadController::class, 'dispositionCall'])->name('leads.call-disposition');
            Route::post('leads/{lead}/followup/complete', [LeadController::class, 'completeFollowup'])->name('leads.followup.complete');

            // Lead Nested Activities, Tasks, Documents
            Route::post('leads/{lead}/activities', [LeadActivityController::class, 'store'])->name('leads.activities.store');
            Route::put('leads/{lead}/package', [LeadController::class, 'changePackage'])->name('leads.package');
            Route::post('leads/{lead}/tasks', [CrmTaskController::class, 'store'])->name('leads.tasks.store');
            Route::post('leads/{lead}/tasks/{task}/complete', [CrmTaskController::class, 'complete'])->name('leads.tasks.complete');
            Route::delete('leads/{lead}/tasks/{task}', [CrmTaskController::class, 'destroy'])->name('leads.tasks.destroy');
            Route::post('leads/{lead}/documents', [CrmDocumentController::class, 'store'])->name('leads.documents.store');
            Route::get('leads/{lead}/documents/{document}/download', [CrmDocumentController::class, 'download'])->name('leads.documents.download');
            Route::delete('leads/{lead}/documents/{document}', [CrmDocumentController::class, 'destroy'])->name('leads.documents.destroy');

            Route::get('leads/export', [LeadController::class, 'export'])->middleware('can:viewAny,App\Models\Lead')->name('leads.export');

            // Bulk lead creation from a CSV file — reached from a modal on Deals, not a page of its own.
            Route::post('leads/import/preview', [LeadImportController::class, 'preview'])->name('leads.import.preview');
            Route::post('leads/import/process', [LeadImportController::class, 'process'])->name('leads.import.process');
            Route::get('leads/import/{import}/status', [LeadImportController::class, 'status'])->name('leads.import.status');
            /*
             * The full reference record, edited as one form.
             *
             * This replaces `leads/{lead}/inspect`, a byte-identical clone of
             * `show` that nothing linked to and no test covered.
             */
            Route::get('leads/{lead}/profile', [LeadController::class, 'profile'])->name('leads.profile');

            // The old Leads directory is now the Deals "All" view. The URL is
            // kept as a redirect rather than removed — bookmarks and any link
            // outside this repository should still land somewhere useful.
            Route::redirect('leads', '/company/crm/deals')
                ->middleware('can:viewAny,App\Models\Lead')
                ->name('leads.index');

            // Deal Detail keeps its /leads/{lead} URL: Phase 2 rebuilt that
            // page in place, and changing the canonical record URL would break
            // every link on the timeline, in notifications and in email.
            /*
             * `edit` is gone with `Leads/Edit.tsx` — an unlinked third edit
             * surface. Reference data is edited on `leads/{lead}/profile`.
             */
            Route::resource('leads', LeadController::class)
                ->except(['index', 'edit']);

            /*
             * Tasks are written from My Work and from a deal; there is no
             * tasks page.
             *
             * The index was a third list of the same rows — My Work already
             * carries your open tasks, everyone else's open tasks for an
             * admin, and the create/edit modal these endpoints serve. The URL
             * redirects rather than 404s, because a task notification may
             * still point at it.
             */
            Route::redirect('tasks', '/company/crm/my-workspace')
                ->middleware('can:viewAny,App\Models\Task')
                ->name('tasks.index');
            Route::resource('tasks', TaskController::class)->only(['store', 'update', 'destroy']);
            Route::post('tasks/{task}/complete', [TaskController::class, 'complete'])->name('tasks.complete');

            /*
             * `POST crm/activities` is gone with ActivityController.
             *
             * It wrote to the same `activities` table as
             * `leads/{lead}/activities` with a different authorization model
             * and a `user_id ?? 1` fallback, and nothing in the product ever
             * called it. Organisation and contact timelines are written by the
             * services that own those records.
             */

            // Demos
            Route::post('demos/{demo}/confirm', [DemoController::class, 'confirm'])->name('demos.confirm');
            Route::post('demos/{demo}/reschedule', [DemoController::class, 'reschedule'])->name('demos.reschedule');
            Route::post('demos/{demo}/complete', [DemoController::class, 'complete'])->name('demos.complete');
            Route::post('demos/{demo}/no-show', [DemoController::class, 'noShow'])->name('demos.no-show');
            Route::post('demos/{demo}/cancel', [DemoController::class, 'cancel'])->name('demos.cancel');
            Route::post('leads/{lead}/schedule-demo', [DemoController::class, 'store'])->name('leads.schedule-demo');

            /*
             * The demos index is gone; the demo page is not.
             *
             * A demo is contextual — it belongs to a deal and to a day — so it
             * is worked from the deal's Evaluation zone and from My Work's
             * Demos tab, both of which now carry all four actions including
             * the reschedule this page alone used to offer. `demos/{demo}`
             * survives as the one view of a demo that can be sent to whoever
             * is presenting it, linked from the deal.
             */
            Route::redirect('demos', '/company/crm/my-workspace')
                ->middleware('can:viewAny,App\Models\Demo')
                ->name('demos.index');
            Route::resource('demos', DemoController::class)->only(['show', 'store', 'update', 'destroy']);

            // Quotations
            Route::post('quotations/{quotation}/revise', [QuotationController::class, 'revise'])->name('quotations.revise');
            Route::post('quotations/{quotation}/send', [QuotationController::class, 'send'])->name('quotations.send');
            Route::put('quotations/{quotation}/discount', [QuotationController::class, 'discount'])->name('quotations.discount');
            Route::post('quotations/{quotation}/payments', [QuotationController::class, 'storePayment'])->name('quotations.payments.store');
            Route::get('leads/{lead}/plan-options', [QuotationController::class, 'planOptions'])->name('quotations.plan-options');
            Route::get('quotations/deal-options', [QuotationController::class, 'dealOptions'])->name('quotations.deal-options');
            Route::post('quotations/{quotation}/resend', [QuotationController::class, 'resend'])->middleware('throttle:10,1')->name('quotations.resend');
            Route::post('quotations/{quotation}/payment-link', [QuotationController::class, 'paymentLink'])->middleware('throttle:20,1')->name('quotations.payment-link');
            Route::post('quotations/{quotation}/approve', [QuotationController::class, 'approve'])->name('quotations.approve');
            Route::post('quotations/{quotation}/reject', [QuotationController::class, 'reject'])->name('quotations.reject');
            Route::get('quotations/{quotation}/printable', [QuotationController::class, 'printable'])->name('quotations.printable');
            Route::get('quotations/{quotation}/pdf', [QuotationController::class, 'pdf'])->name('quotations.pdf');
            Route::post('leads/{lead}/create-quotation', [QuotationController::class, 'store'])->name('leads.create-quotation');

            // Proforma invoice, tax invoice and payment receipts
            Route::post('quotations/{quotation}/proforma', [QuotationController::class, 'issueProforma'])->name('quotations.proforma.issue');
            Route::get('quotations/{quotation}/proforma', [QuotationController::class, 'proforma'])->name('quotations.proforma');
            Route::get('quotations/{quotation}/proforma/pdf', [QuotationController::class, 'proformaPdf'])->name('quotations.proforma.pdf');
            Route::get('quotations/{quotation}/tax-invoice', [QuotationController::class, 'taxInvoice'])->name('quotations.tax-invoice');
            Route::get('quotations/{quotation}/tax-invoice/pdf', [QuotationController::class, 'taxInvoicePdf'])->name('quotations.tax-invoice.pdf');
            Route::get('quotations/{quotation}/payments/{payment}/receipt', [QuotationController::class, 'receipt'])->name('quotations.payments.receipt');
            Route::get('quotations/{quotation}/payments/{payment}/receipt/pdf', [QuotationController::class, 'receiptPdf'])->name('quotations.payments.receipt.pdf');

            /*
             * The commercial steps, taken from the deal itself.
             *
             * Agreements could previously only be created from the documents
             * module, and payments only against an invoice — a document type
             * this lifecycle never produces. Both conditions on closing a deal
             * were therefore unreachable from the page that closes deals.
             */

            /*
             * The people on a deal. Deal-scoped rather than routed through the
             * global contacts endpoints, which authorize against the contact,
             * never stamp the organisation a contact row requires, drop the
             * WhatsApp number on update, and let two contacts on one deal both
             * claim to be primary.
             */
            Route::post('leads/{lead}/contacts', [DealContactController::class, 'store'])->name('leads.contacts.store');
            Route::put('leads/{lead}/contacts/{contact}', [DealContactController::class, 'update'])->name('leads.contacts.update');
            Route::post('leads/{lead}/contacts/{contact}/promote', [DealContactController::class, 'promote'])->name('leads.contacts.promote');
            Route::delete('leads/{lead}/contacts/{contact}', [DealContactController::class, 'destroy'])->name('leads.contacts.destroy');
            Route::resource('quotations', QuotationController::class)->only(['index', 'store', 'show', 'update', 'destroy']);

            // Trials
            /*
             * No manual activate. A trial is live when its environment exists,
             * so the actions here are the ones that build it, retry it, or hand
             * it over again.
             */
            Route::post('trials/{trial}/retry', [TrialController::class, 'retry'])->name('trials.retry');
            Route::post('trials/{trial}/resend-handover', [TrialController::class, 'resendHandover'])->name('trials.resend-handover');
            Route::post('trials/{trial}/setup-link', [TrialController::class, 'setupLink'])->name('trials.setup-link');
            Route::post('trials/{trial}/cancel', [TrialController::class, 'cancel'])->name('trials.cancel');
            Route::post('trials/{trial}/checklist', [TrialController::class, 'checklist'])->name('trials.checklist');
            Route::post('trials/{trial}/extend', [TrialController::class, 'extend'])->name('trials.extend');
            /*
             * The governed path: a rep without approval authority asks here
             * and waits; a manager (or a rep who already holds the approval
             * permission) asking here gets `extend` applied in the same
             * request. `extend` above stays reachable for anyone still
             * calling it directly with `trials.provision`.
             */
            Route::post('trials/{trial}/extension-requests', [TrialController::class, 'requestExtension'])->name('trials.extension-requests.store');
            Route::post('trials/{trial}/extension-requests/{extensionRequest}/approve', [TrialController::class, 'approveExtension'])->name('trials.extension-requests.approve');
            Route::post('trials/{trial}/extension-requests/{extensionRequest}/reject', [TrialController::class, 'rejectExtension'])->name('trials.extension-requests.reject');
            /*
             * Losing an evaluation is its own outcome, not a cancellation.
             * `cancel` is us stopping a trial; this is the customer deciding
             * against us, and it carries the reason and the competitor that
             * make a loss worth anything later.
             */
            Route::post('trials/{trial}/mark-lost', [TrialController::class, 'markLost'])->name('trials.mark-lost');
            // Measure the tenant now, rather than reading last night's snapshot.
            Route::post('trials/{trial}/sync-usage', [TrialController::class, 'syncUsage'])->name('trials.sync-usage');
            Route::post('trials/{trial}/complete', [TrialController::class, 'complete'])->name('trials.complete');
            Route::post('leads/{lead}/create-trial', [TrialController::class, 'storeForLead'])->name('leads.create-trial');
            Route::resource('trials', TrialController::class)->only(['index', 'show', 'store', 'update', 'destroy']);

            // Onboarding — merged into Account 360; legacy routes redirect or forward
            /*
             * The onboarding write actions moved to Customer Success with the
             * rest of the surface; Account 360 posts to
             * `company.customer-success.accounts.onboarding.*`. Only the
             * redirects below remain, so an old link still lands somewhere real.
             */
            Route::redirect('onboarding', '/company/customer-success/accounts')
                ->middleware('can:crm.onboarding.view')
                ->name('onboarding.index');
            Route::get('onboarding/{onboarding}', fn (OnboardingProgress $onboarding) => redirect("/company/customer-success/accounts/{$onboarding->organization_id}?tab=onboarding"))
                ->middleware('can:crm.onboarding.view')
                ->name('onboarding.show');

            /*
             * Loss triage, which is now the Deals "Lost" view.
             *
             * The workspace this replaced listed the same `leads` rows the
             * Deals list holds, under a second set of counts that regularly
             * disagreed with it. The two verbs it carried are kept exactly as
             * they were and are now called from the row they act on, so the
             * reason is recorded in the same place the loss is read.
             */
            Route::redirect('operations', '/company/crm/deals?view=lost')
                ->middleware('can:crm.operations.view')
                ->name('operations.index');
            Route::post('leads/{lead}/triage', [SalesOperationsController::class, 'triage'])->name('leads.triage');
            Route::post('leads/{lead}/winback', [SalesOperationsController::class, 'scheduleWinBack'])->name('leads.winback');

            // Subscriptions & Renewals — merged into Account 360 and Renewals Queue
            Route::redirect('subscriptions', '/company/customer-success/accounts')
                ->middleware('can:crm.subscriptions.view')
                ->name('subscriptions.index');
            Route::redirect('renewals', '/company/customer-success/renewals')
                ->middleware('can:crm.renewals.view')
                ->name('renewals.index');

            // Commercial Documents
            // PaymentController::store existed and was authorized but was never
            // routed, so the "record payment" action on an invoice 404'd.
        });

        // Customer Success (Phase 4)
        Route::prefix('customer-success')->name('company.customer-success.')->group(function () {
            /*
             * The module's own front door.
             *
             * Customer Success opened on the account list sorted by name, which
             * at a hundred and twenty thousand accounts is not a starting point.
             * Same permission as the list it summarises — it shows counts of
             * rows the reader could already see.
             */
            Route::get('/', [CustomerSuccessOverviewController::class, 'index'])
                ->middleware('can:cs.overview.view')
                ->name('overview');

            /*
             * The people who have bought something. The same list as below,
             * opening on them rather than on every record.
             */
            Route::get('customers', [CustomerSuccessAccountController::class, 'index'])
                ->middleware('can:viewAny,App\Models\Organization')
                ->name('customers.index');

            /* Customers sold to and not yet working. */
            Route::get('setup', [CustomerSuccessSetupController::class, 'index'])
                ->middleware('can:cs.overview.view')
                ->name('setup.index');

            // Accounts Workspace (Index & Filter)
            Route::get('accounts', [CustomerSuccessAccountController::class, 'index'])
                ->middleware('can:viewAny,App\Models\Organization')
                ->name('accounts.index');

            /*
             * The current worklist, taken off the screen.
             *
             * Reading, so it takes the read permission — an export exposes
             * exactly the rows the list already showed this reader, through the
             * same scoped builder.
             *
             * Declared before `accounts/{organization}`, or the detail route's
             * wildcard would swallow `/accounts/export` and try to resolve an
             * account called "export".
             */
            Route::get('accounts/export', [CustomerSuccessAccountController::class, 'export'])
                ->middleware('can:viewAny,App\Models\Organization')
                ->name('accounts.export');

            /*
             * Reassigning or re-risking a selection. The same two writes Account
             * 360 already offers, so it takes the same write authority.
             */
            Route::post('accounts/bulk', [CustomerSuccessAccountController::class, 'bulkUpdate'])
                ->middleware('can:cs.accounts.manage')
                ->name('accounts.bulk');

            // Account 360 Detail
            Route::get('accounts/{organization}', [CustomerSuccessAccountController::class, 'show'])
                ->middleware('can:view,organization')
                ->name('accounts.show');

            // Update Account Health / Metadata
            Route::put('accounts/{organization}', [CustomerSuccessAccountController::class, 'update'])
                ->middleware('can:update,organization')
                ->name('accounts.update');

            /* The history of looking after a customer: contact made, and what is next. */
            Route::post('accounts/{organization}/contact', [CustomerSuccessActivityController::class, 'storeContact'])
                ->middleware(['can:view,organization', 'throttle:60,1'])
                ->name('accounts.contact');

            Route::post('accounts/{organization}/follow-ups', [CustomerSuccessActivityController::class, 'storeFollowUp'])
                ->middleware(['can:view,organization', 'throttle:60,1'])
                ->name('accounts.follow-ups.store');

            Route::post('accounts/{organization}/follow-ups/{task}/complete', [CustomerSuccessActivityController::class, 'completeFollowUp'])
                ->middleware('can:view,organization')
                ->name('accounts.follow-ups.complete');

            // Onboarding actions on customer account
            /*
             * The customer's structure, managed where the customer lives.
             *
             * Clinics and branches were previously only creatable from a Blade
             * console that did not know which account a clinic belonged to —
             * which is why three clinics carry no organisation. These hang off
             * the account and authorise against it, so that cannot recur.
             */
            Route::post('accounts/{organization}/clinics', [AccountStructureController::class, 'storeClinic'])
                ->middleware('can:update,organization')
                ->name('accounts.clinics.store');

            Route::put('accounts/{organization}/clinics/{clinic}', [AccountStructureController::class, 'updateClinic'])
                ->middleware('can:update,organization')
                ->name('accounts.clinics.update');

            Route::post('accounts/{organization}/clinics/{clinic}/branches', [AccountStructureController::class, 'storeBranch'])
                ->middleware('can:update,organization')
                ->name('accounts.clinics.branches.store');

            Route::put('accounts/{organization}/clinics/{clinic}/branches/{branch}', [AccountStructureController::class, 'updateBranch'])
                ->middleware('can:update,organization')
                ->name('accounts.clinics.branches.update');
            Route::post('accounts/{organization}/onboarding/complete-step', [CustomerSuccessAccountController::class, 'completeOnboardingStep'])
                ->middleware('can:update,organization')
                ->name('accounts.onboarding.complete-step');

            Route::post('accounts/{organization}/onboarding/resend-invite', [CustomerSuccessAccountController::class, 'resendOnboardingInvite'])
                ->middleware(['can:update,organization', 'throttle:5,10'])
                ->name('accounts.onboarding.resend-invite');

            Route::post('accounts/{organization}/onboarding/mark-go-live', [CustomerSuccessAccountController::class, 'markGoLive'])
                ->middleware('can:update,organization')
                ->name('accounts.onboarding.mark-go-live');

            // Cross-Account Renewals Queue
            Route::get('renewals', [CustomerSuccessRenewalController::class, 'index'])
                ->middleware('can:cs.renewals.view')
                ->name('renewals.index');

            // Subscriptions Workspace (Canonical Phase 7)
            Route::get('subscriptions', [LifecycleSubscriptionController::class, 'index'])
                ->middleware('can:view-subscriptions')
                ->name('subscriptions.index');

            Route::get('subscriptions/{subscription}', [LifecycleSubscriptionController::class, 'show'])
                ->middleware('can:view-subscriptions')
                ->name('subscriptions.show');

            /*
             * Changing a contract, from the module that owns the customer.
             *
             * Customer Success could read a subscription and could not touch
             * one: every upgrade, seat change, renewal and cancellation was
             * routed into the CRM as a *deal* — the pipeline built for winning
             * strangers — or done by hand in the database.
             *
             * All of them take `cs.contracts.manage`: the authority to manage the account
             * (`manage-organizations`) and to run renewals (`view-renewals`), and each re-checks that the
             * contract belongs to an account this reader may reach.
             */
            Route::post('subscriptions/{subscription}/change-plan', [SubscriptionActionController::class, 'changePlan'])
                ->middleware('can:cs.contracts.manage')
                ->name('subscriptions.change-plan');

            Route::post('subscriptions/{subscription}/value', [SubscriptionActionController::class, 'recordValue'])
                ->middleware('can:cs.contracts.manage')
                ->name('subscriptions.value');

            Route::post('subscriptions/{subscription}/entitlements', [SubscriptionActionController::class, 'adjustEntitlements'])
                ->middleware('can:cs.contracts.manage')
                ->name('subscriptions.entitlements');

            Route::post('subscriptions/{subscription}/renew', [SubscriptionActionController::class, 'renew'])
                ->middleware('can:cs.contracts.manage')
                ->name('subscriptions.renew');

            /*
             * Renewals, plan changes and add-ons: billed first, applied when
             * paid. The screens use these; the direct writes above stay for
             * corrections.
             */
            Route::post('subscriptions/{subscription}/orders', [SubscriptionOrderController::class, 'store'])
                ->middleware('can:cs.contracts.manage')
                ->name('subscriptions.orders.store');

            Route::post('subscriptions/bill-renewals', [SubscriptionOrderController::class, 'billRenewals'])
                ->middleware('can:cs.contracts.manage')
                ->name('subscriptions.bill-renewals');

            Route::post('orders/{order}/payments', [SubscriptionOrderController::class, 'pay'])
                ->middleware('can:cs.contracts.manage')
                ->name('orders.payments.store');

            Route::delete('orders/{order}', [SubscriptionOrderController::class, 'destroy'])
                ->middleware('can:cs.contracts.manage')
                ->name('orders.destroy');

            /* Add-ons on a contract. The add-on binds scoped, so another contract's add-on id is a 404. */
            Route::post('subscriptions/{subscription}/addons', [SubscriptionActionController::class, 'addAddon'])
                ->middleware('can:cs.contracts.manage')
                ->name('subscriptions.addons.store');

            Route::delete('subscriptions/{subscription}/addons/{addon}', [SubscriptionActionController::class, 'removeAddon'])
                ->middleware('can:cs.contracts.manage')
                ->scopeBindings()
                ->name('subscriptions.addons.destroy');

            /*
             * Bulk renew takes its ids in the body rather than the URL, so it
             * sits before nothing and binds nothing — the scope re-resolves
             * every posted id against the reader's own book.
             */
            Route::post('subscriptions/bulk-renew', [SubscriptionActionController::class, 'bulkRenew'])
                ->middleware('can:cs.contracts.manage')
                ->name('subscriptions.bulk-renew');

            Route::post('subscriptions/{subscription}/cancel', [SubscriptionActionController::class, 'cancel'])
                ->middleware('can:cs.contracts.manage')
                ->name('subscriptions.cancel');

            // Usage Capacity & Expansion Worklist (Canonical Phase 8)
            Route::get('usage', [LifecycleSubscriptionController::class, 'usage'])
                ->middleware('can:view-usage')
                ->name('usage.index');

            // Provisioning / Lifecycle Workspace (Canonical)
            Route::get('lifecycle', [ProvisioningController::class, 'index'])
                ->middleware('can:view-provisioning')
                ->name('lifecycle.index');
        });
        /*
         * The master console has been retired. Its clinic pages moved into
         * Customer Success Account 360, where a clinic sits under the account
         * that owns it, and its dashboard rendered `Company/Dashboard` with
         * props that page never declared — a 200 with nothing on it. Both login
         * controllers already send a master admin to `company.dashboard`.
         */
    });
};

$clinicRoutes = function () {
    Route::get('/', function () {
        return redirect()->route('clinic.login');
    });
    Route::get('/login', [ClinicLoginController::class, 'create'])->name('clinic.login');
    Route::post('/login', [ClinicLoginController::class, 'store'])->middleware('throttle:clinic-login');
    Route::post('/logout', [ClinicLoginController::class, 'destroy'])->name('clinic.logout');

    // Reached via a signed link before the invitee has any session — must
    // stay outside the authenticated group below. Rate-limited like sign-in:
    // it checks an existing account's password.
    Route::match(['get', 'post'], '/invitations/accept/{token}', [ClinicAdminEmployeeInvitationController::class, 'accept'])
        ->middleware('throttle:clinic-login')
        ->name('clinic.invitation.accept');

    // The clinic owner's invitation, sent by provisioning after Deal Won.
    Route::match(['get', 'post'], '/owner-invitations/accept/{token}', [ClinicOwnerInvitationController::class, 'accept'])
        ->middleware('throttle:clinic-login')
        ->name('clinic.owner-invitation.accept');

    // One-time password links: the primary owner's first password (setup)
    // and "Forgot your password?" (reset). The {token} is the random secret
    // itself, checked by ClinicPasswordTokenService; it carries no user data.
    Route::get('/password/setup/{token}', [ClinicPasswordSetupController::class, 'create'])
        ->where('token', '[A-Za-z0-9]+')
        ->name('clinic.password.setup');
    Route::post('/password/setup/{token}', [ClinicPasswordSetupController::class, 'store'])
        ->where('token', '[A-Za-z0-9]+')
        ->middleware('throttle:clinic-password')
        ->name('clinic.password.store');
    Route::get('/password/forgot', [ClinicPasswordResetController::class, 'create'])
        ->name('clinic.password.request');
    Route::post('/password/forgot', [ClinicPasswordResetController::class, 'store'])
        ->middleware('throttle:clinic-password')
        ->name('clinic.password.email');
    Route::get('/password/code', [ClinicPasswordResetController::class, 'code'])
        ->name('clinic.password.code');
    Route::post('/password/code', [ClinicPasswordResetController::class, 'verify'])
        ->middleware('throttle:clinic-password')
        ->name('clinic.password.verify');
    Route::post('/password/code/resend', [ClinicPasswordResetController::class, 'resend'])
        ->middleware('throttle:clinic-password')
        ->name('clinic.password.resend');
    Route::get('/password/reset/{token}', [ClinicPasswordResetController::class, 'edit'])
        ->where('token', '[A-Za-z0-9]+')
        ->name('clinic.password.reset');
    Route::post('/password/reset/{token}', [ClinicPasswordResetController::class, 'update'])
        ->where('token', '[A-Za-z0-9]+')
        ->middleware('throttle:clinic-password')
        ->name('clinic.password.update');

    Route::middleware(['clinic_portal', 'clinic_context', 'onboarding_completed', 'subscription_window'])->group(function () {
        Route::get('/dashboard', [ClinicDashboardController::class, 'index'])->name('clinic.dashboard');
        Route::put('/dashboard/target', [ClinicDashboardController::class, 'updateTarget'])->name('clinic.dashboard.target');
        // Each member's Dashboard preferences (from the profile menu), and the owner's default layouts.
        Route::get('/preferences/dashboard', [DashboardPreferencesController::class, 'edit'])->name('clinic.preferences.dashboard');
        Route::put('/preferences/dashboard', [DashboardPreferencesController::class, 'update'])->middleware('throttle:60,1')->name('clinic.preferences.dashboard.update');
        Route::get('/dashboard/defaults', [DashboardPreferencesController::class, 'defaults'])->name('clinic.dashboard.defaults');
        Route::put('/dashboard/defaults', [DashboardPreferencesController::class, 'updateDefaults'])->middleware('throttle:60,1')->name('clinic.dashboard.defaults.update');
        Route::get('/dashboard/patients', [ClinicDashboardController::class, 'patients'])->middleware('throttle:clinic-patient-lookup')->name('clinic.dashboard.patients');
        // Where a signed-in user lands: the Appointment Calendar, or their role's home without it.
        Route::get('/dashboard-redirect', function (ClinicAccess $access) {
            return redirect()->to(ClinicWorkspaces::landing($access));
        })->name('dashboard');

        // The branch switcher's search: bounded pages of the member's own
        // accessible branches, for clinics with too many to share on a page.
        Route::get('/branches', [BranchSwitchController::class, 'index'])
            ->middleware('throttle:60,1')
            ->name('clinic.branches.index');
        Route::post('/branches/switch', [BranchSwitchController::class, 'switch'])->name('clinic.branches.switch');

        // Owner Mode: the owner's privileged workspace, entered with a
        // password check (see App\Services\OwnerMode\OwnerMode).
        Route::post('/owner-mode', [OwnerModeController::class, 'store'])
            ->middleware('throttle:clinic-owner-mode')
            ->name('clinic.owner-mode.store');
        Route::delete('/owner-mode', [OwnerModeController::class, 'destroy'])->name('clinic.owner-mode.destroy');

        // Destructive-action governance: anyone with the domain permission
        // asks; only the owner, in Owner Mode, acts or decides.
        Route::get('/approvals', [DeletionRequestController::class, 'index'])->name('clinic.approvals.index');
        Route::post('/approvals', [DeletionRequestController::class, 'store'])->middleware('throttle:30,1')->name('clinic.approvals.store');
        Route::post('/approvals/direct', [DeletionRequestController::class, 'execute'])->middleware('clinic_owner_mode')->name('clinic.approvals.direct');
        Route::post('/approvals/{deletionRequest}/respond', [DeletionRequestController::class, 'respond'])->whereNumber('deletionRequest')->name('clinic.approvals.respond');
        Route::post('/approvals/{deletionRequest}/cancel', [DeletionRequestController::class, 'cancel'])->whereNumber('deletionRequest')->name('clinic.approvals.cancel');
        Route::middleware('clinic_owner_mode')->whereNumber('deletionRequest')->group(function () {
            Route::post('/approvals/{deletionRequest}/approve', [DeletionRequestController::class, 'approve'])->name('clinic.approvals.approve');
            Route::post('/approvals/{deletionRequest}/reject', [DeletionRequestController::class, 'reject'])->name('clinic.approvals.reject');
            Route::post('/approvals/{deletionRequest}/clarify', [DeletionRequestController::class, 'clarify'])->name('clinic.approvals.clarify');
        });

        // The clinic's follow-up worklist (changes go through the patient's follow-up routes).
        Route::middleware('clinic_entitled:patients')->group(function () {
            Route::get('/follow-ups', [FollowUpBoardController::class, 'index'])->name('clinic.follow-ups.index');
            Route::patch('/follow-ups/{followUp}/notes', [FollowUpBoardController::class, 'annotate'])->whereNumber('followUp')->name('clinic.follow-ups.annotate');
            Route::post('/follow-ups/{followUp}/calls', [FollowUpBoardController::class, 'call'])->whereNumber('followUp')->name('clinic.follow-ups.call');
        });

        // The top bar's search: pages, patients, appointments and support requests, each on its own destination's rule.
        Route::get('/search', [ClinicSearchController::class, 'index'])->middleware('throttle:clinic-patient-lookup')->name('clinic.search');

        // The member's own notifications at this clinic (the list is the shared notification API's).
        Route::get('/notifications', [ClinicNotificationsController::class, 'index'])->name('clinic.notifications.index');

        // OralCares support: the clinic raises requests and follows them; the support desk answers.
        Route::get('/support', [ClinicSupportController::class, 'index'])->name('clinic.support.index');
        Route::post('/support', [ClinicSupportController::class, 'store'])->middleware('throttle:10,1')->name('clinic.support.store');
        Route::get('/support/{ticket}', [ClinicSupportController::class, 'show'])->whereNumber('ticket')->name('clinic.support.show');

        // Expenses: seeing them is `expense.view`, recording and paying `expense.manage`, deciding `expense.approve`.
        Route::prefix('expenses')->name('clinic.expenses.')->middleware('clinic_permission:expense.view')->group(function () {
            Route::get('/', [ExpenseController::class, 'index'])->name('index');
            Route::get('/{expense}/receipt', [ExpenseController::class, 'receipt'])->whereNumber('expense')->name('receipt');
            Route::middleware('clinic_permission:expense.approve')->group(function () {
                Route::post('/{expense}/approve', [ExpenseController::class, 'approve'])->whereNumber('expense')->name('approve');
                Route::post('/{expense}/reject', [ExpenseController::class, 'reject'])->whereNumber('expense')->name('reject');
            });
        });
        Route::prefix('expenses')->name('clinic.expenses.')->middleware('clinic_permission:expense.manage')->group(function () {
            Route::post('/', [ExpenseController::class, 'store'])->middleware('throttle:60,1')->name('store');
            Route::post('/categories', [ExpenseController::class, 'storeCategory'])->name('categories.store');
            Route::post('/vendors', [ExpenseController::class, 'storeVendor'])->name('vendors.store');
            Route::post('/recurring', [ExpenseController::class, 'storeRecurring'])->name('recurring.store');
            Route::post('/recurring/{recurring}/active', [ExpenseController::class, 'toggleRecurring'])->whereNumber('recurring')->name('recurring.active');
            Route::post('/{expense}/pay', [ExpenseController::class, 'pay'])->whereNumber('expense')->name('pay');
        });

        // Payroll: salaries are visible only with `payroll.view`; every change is `payroll.manage`.
        Route::prefix('payroll')->name('clinic.payroll.')->middleware('clinic_permission:payroll.view')->group(function () {
            Route::get('/', [ClinicPayrollController::class, 'index'])->name('index');
            Route::get('/entries/{entry}/payslip', [ClinicPayrollController::class, 'payslip'])->whereNumber('entry')->name('payslip');
            Route::middleware('clinic_permission:payroll.manage')->group(function () {
                Route::put('/salaries/{employee}', [ClinicPayrollController::class, 'salary'])->whereNumber('employee')->name('salaries.update');
                Route::post('/advances', [ClinicPayrollController::class, 'advance'])->name('advances.store');
                Route::post('/periods', [ClinicPayrollController::class, 'open'])->name('periods.store');
                Route::post('/periods/{period}/finalise', [ClinicPayrollController::class, 'finalise'])->whereNumber('period')->name('periods.finalise');
                Route::post('/entries/{entry}/recalculate', [ClinicPayrollController::class, 'recalculate'])->whereNumber('entry')->name('entries.recalculate');
                Route::put('/entries/{entry}/units', [ClinicPayrollController::class, 'units'])->whereNumber('entry')->name('entries.units');
                Route::post('/entries/{entry}/lines', [ClinicPayrollController::class, 'line'])->whereNumber('entry')->name('entries.lines.store');
                Route::delete('/entries/{entry}/lines/{line}', [ClinicPayrollController::class, 'removeLine'])->whereNumber(['entry', 'line'])->name('entries.lines.destroy');
                Route::post('/entries/{entry}/pay', [ClinicPayrollController::class, 'pay'])->whereNumber('entry')->name('entries.pay');
            });
        });

        // Reports: the owner's and administrator's (the Command Center workspace), each report gated again by specialty and permission.
        // The clinic's reports (`reports.view` in the Command Center), or a practitioner's own: `ClinicReports::available` decides, per report.
        Route::prefix('reports')->name('clinic.reports.')->group(function () {
            Route::get('/', [ClinicReportController::class, 'index'])->name('index');
            Route::get('/file', [ClinicReportController::class, 'file'])->middleware('throttle:20,1')->name('file');
            Route::post('/exports', [ClinicReportController::class, 'export'])->middleware('throttle:10,1')->name('exports.store');
            Route::get('/exports/{export}', [ClinicReportController::class, 'download'])->whereNumber('export')->name('exports.download');
        });

        // Patient WhatsApp: the owner's choices; the number itself is OralCares'.
        Route::prefix('whatsapp')->name('clinic.whatsapp.')->middleware('clinic_permission:settings.manage')->group(function () {
            Route::get('/', [WhatsAppController::class, 'index'])->name('index');
            // The page stays open without the plan feature: it says WhatsApp is not included.
            Route::put('/', [WhatsAppController::class, 'update'])->middleware('clinic_entitled:whatsapp')->name('update');
            Route::post('/own-number', [WhatsAppController::class, 'requestOwn'])->middleware(['clinic_entitled:whatsapp', 'throttle:6,1'])->name('request-own');
        });

        // ==========================================
        // FRONT DESK (Reception's workspace)
        // ==========================================
        // Closing the day has permissions of its own, so it is not behind the front desk: the owner may give it
        // to billing staff or anyone else. The branch is the member's working branch.
        Route::middleware(['clinic_entitled:patients'])->prefix('reception/day-closing')->name('clinic.reception.day-closing')->group(function () {
            Route::get('/', [DayClosingController::class, 'show'])->middleware('clinic_permission:day_closing.view');
            Route::post('/', [DayClosingController::class, 'store'])->middleware(['clinic_permission:day_closing.perform', 'throttle:20,1'])->name('.store');
            Route::middleware(['clinic_permission:day_closing.approve', 'throttle:20,1'])->group(function () {
                Route::post('/{closing}/approve', [DayClosingController::class, 'approve'])->whereNumber('closing')->name('.approve');
                Route::post('/{closing}/reopen', [DayClosingController::class, 'reopen'])->whereNumber('closing')->name('.reopen');
                Route::patch('/{closing}', [DayClosingController::class, 'correct'])->whereNumber('closing')->name('.correct');
            });
        });
        // Behind the workspace rule as well as the permission: a practitioner
        // holds queue.manage only to call their next patient (below), so the
        // Front Desk and everything it does is closed to them on the server.
        Route::middleware(['clinic_entitled:patients', 'clinic_permission:queue.manage'])->group(function () {
            Route::prefix('reception')->name('clinic.reception.')->middleware('clinic_workspace:front_desk')->group(function () {
                Route::get('/', [ReceptionController::class, 'index'])->name('index');
                Route::get('/check-in/search', [ReceptionController::class, 'search'])
                    ->middleware('throttle:clinic-patient-lookup')
                    ->name('check-in.search');
                Route::get('/check-in/recent', [ReceptionController::class, 'recent'])->name('check-in.recent');
                Route::get('/intake', [ReceptionController::class, 'intake'])->name('intake');
                Route::get('/bookings/match', [ReceptionController::class, 'bookingMatches'])->name('bookings.match');
                Route::post('/check-in', [ReceptionController::class, 'checkIn'])->name('check-in');
                Route::get('/fee-quote', [ReceptionController::class, 'feeQuote'])->name('fee-quote');
                Route::post('/walk-in', [ReceptionController::class, 'walkIn'])->name('walk-in');
                Route::patch('/queue/{item}/status', [ReceptionController::class, 'updateQueueStatus'])->name('queue.status');
                Route::patch('/queue/{item}/priority', [ReceptionController::class, 'updatePriority'])->name('queue.priority');
                // Corrections before the consultation starts: another doctor, or why the patient came.
                Route::patch('/queue/{item}/doctor', [ReceptionController::class, 'reassign'])->name('queue.doctor');
                Route::patch('/queue/{item}/visit', [ReceptionController::class, 'correctVisit'])->name('queue.visit');
                // Physiotherapy at the desk: the patient's care at a glance, and confirming a session took place.
                Route::get('/patients/{patient}/physio-summary', [ReceptionController::class, 'physioSummary'])->whereNumber('patient')->name('physio-summary');
                Route::post('/patients/{patient}/physio-programme', [ReceptionController::class, 'startPhysioProgramme'])
                    ->whereNumber('patient')->middleware(['clinic_permission:physio.session.confirm', 'throttle:30,1'])->name('physio-programme');
                Route::post('/queue/{item}/physio-session', [ReceptionController::class, 'confirmPhysioSession'])
                    ->whereNumber('item')->middleware('clinic_permission:physio.session.confirm')->name('queue.physio-session');
                // The desk runs a physiotherapy visit for a therapist without a login (`DeskPhysio`): the same
                // workspace and actions as the therapist's, in the therapist's name.
                Route::middleware('clinic_permission:physio.session.confirm')->prefix('physio')->name('physio-desk.')->group(function () {
                    Route::post('/queue/{item}/open', [ConsultationController::class, 'deskStartPhysio'])->whereNumber('item')->name('open');
                });
                // The desk runs a dental visit for a dentist without a login (`DeskDental`): the dentist's own
                // workspace, in the dentist's name.
                Route::middleware('clinic_permission:dental.desk.run')->prefix('dental')->name('dental-desk.')->group(function () {
                    Route::post('/queue/{item}/open', [ConsultationController::class, 'deskStartDental'])->whereNumber('item')->name('open');
                });
                // A Front Desk list in full ("View all"): today, this branch, cursor pages.
                Route::get('/list/{list}', [ReceptionController::class, 'list'])->whereIn('list', ['waiting', 'with_doctor', 'done', 'not_present'])->name('list');
                // Bill a signed consultation and take the payment at the desk.
                Route::post('/billing/{encounter}/collect', [ReceptionController::class, 'collect'])
                    ->whereNumber('encounter')->middleware('clinic_permission:payment.collect')->name('billing.collect');
            });
            Route::get('/reception', [ReceptionController::class, 'index'])->middleware('clinic_workspace:front_desk')->name('clinic.reception');
            // The day's queue in full, by stage: a destination of its own only with the Queue module.
            Route::get('/queue', [ReceptionController::class, 'queue'])->middleware(['clinic_workspace:front_desk', 'clinic_module:queue'])->name('clinic.queue');
            // Calling the next patient in queue order is the Queue module.
            Route::post('/queue/call-next', [ReceptionController::class, 'callNext'])->middleware('clinic_module:queue')->name('clinic.queue.call-next');
        });

        // ==========================================
        // PHYSIOTHERAPY RUN AT THE DESK
        // ==========================================
        // For a therapist who has no login: the desk works the visit with the therapist's workspace and actions,
        // each one checked again by `DeskPhysio` (physiotherapy only, a therapist without a login, this branch).
        Route::prefix('front-desk/physio/{encounter}')->name('clinic.desk-physio.')->whereNumber('encounter')
            ->middleware(['clinic_entitled:patients', 'clinic_workspace:front_desk', 'clinic_permission:physio.session.confirm'])->group(function () {
                Route::get('/', [ConsultationController::class, 'deskPhysio'])->name('show');
                Route::post('/finish', [ConsultationController::class, 'finishPhysio'])->middleware('throttle:30,1')->name('finish');
                Route::post('/plan', [ConsultationController::class, 'physioPlan'])->middleware('throttle:60,1')->name('plan');
                Route::post('/courses/{course}/package', [ConsultationController::class, 'physioPackage'])->whereNumber('course')->middleware('throttle:30,1')->name('courses.package');
                Route::post('/courses/{course}/progress', [ConsultationController::class, 'physioProgress'])->whereNumber('course')->middleware('throttle:60,1')->name('courses.progress');
                Route::get('/courses/{course}/exercise-sheet', [ConsultationController::class, 'physioExerciseSheet'])->whereNumber('course')->name('courses.sheet');
                Route::get('/courses/{course}/reports/{kind}', [ConsultationController::class, 'physioReport'])->whereNumber('course')
                    ->where('kind', 'assessment|plan|session|progress|package')->name('courses.report');
            });

        // ==========================================
        // DENTISTRY RUN AT THE DESK
        // ==========================================
        // For a dentist who has no login: the desk works the visit with the dentist's workspace, each action checked
        // again by `DeskDental` (dentistry only, a dentist without a login, this branch).
        Route::prefix('front-desk/dental/{encounter}')->name('clinic.desk-dental.')->whereNumber('encounter')
            ->middleware(['clinic_entitled:patients', 'clinic_workspace:front_desk', 'clinic_permission:dental.desk.run'])->group(function () {
                Route::get('/', [ConsultationController::class, 'deskDental'])->name('show');
                Route::post('/finish', [ConsultationController::class, 'finishDental'])->middleware('throttle:30,1')->name('finish');
                Route::put('/draft', [ConsultationController::class, 'saveDentalDraft'])->middleware('throttle:120,1')->name('draft');
                Route::get('/summary', [ConsultationController::class, 'dentalSummary'])->name('summary');
            });

        // ==========================================
        // CONSULTATIONS (clinical core)
        // ==========================================
        // Reading needs clinical.view, writing clinical.edit; each action is
        // then authorised on the encounter by ClinicalEncounterPolicy.
        Route::prefix('consultations')->name('clinic.consultations.')->middleware(['clinic_entitled:patients', 'clinic_permission:clinical.view'])->group(function () {
            Route::get('/', [ConsultationController::class, 'index'])->name('index');
            Route::get('/queue', [ConsultationController::class, 'queue'])->name('queue');
            Route::get('/{encounter}', [ConsultationController::class, 'show'])->whereNumber('encounter')->name('show');
            Route::get('/{encounter}/dental/summary', [ConsultationController::class, 'dentalSummary'])->whereNumber('encounter')->name('dental.summary');

            Route::middleware('clinic_permission:clinical.edit')->group(function () {
                Route::post('/queue/{item}', [ConsultationController::class, 'startFromQueue'])->name('start-from-queue');
                Route::post('/patients/{patient}', [ConsultationController::class, 'startForPatient'])->name('start-for-patient');
                Route::patch('/{encounter}/draft', [ConsultationController::class, 'autosave'])->middleware('throttle:120,1')->name('autosave');
                Route::post('/{encounter}/diagnoses', [ConsultationController::class, 'storeDiagnosis'])->name('diagnoses.store');
                Route::delete('/{encounter}/diagnoses/{diagnosis}', [ConsultationController::class, 'destroyDiagnosis'])->scopeBindings()->name('diagnoses.destroy');
                Route::post('/{encounter}/procedures', [ConsultationController::class, 'storeProcedure'])->name('procedures.store');
                Route::delete('/{encounter}/procedures/{procedure}', [ConsultationController::class, 'destroyProcedure'])->scopeBindings()->name('procedures.destroy');
                Route::post('/{encounter}/notes', [ConsultationController::class, 'storeNote'])->name('notes.store');
                Route::post('/{encounter}/finalize', [ConsultationController::class, 'finalize'])->name('finalize');
                // A physiotherapy visit finished in one step: sessions, payment, signature, next visit.
                Route::post('/{encounter}/dental/finish', [ConsultationController::class, 'finishDental'])->middleware('throttle:30,1')->name('dental.finish');
                Route::put('/{encounter}/dental/draft', [ConsultationController::class, 'saveDentalDraft'])->middleware('throttle:120,1')->name('dental.draft');
                Route::post('/{encounter}/physio/finish', [ConsultationController::class, 'finishPhysio'])->middleware('throttle:30,1')->name('physio.finish');
                Route::post('/{encounter}/physio/problems', [ConsultationController::class, 'suggestPhysio'])->middleware('throttle:60,1')->name('physio.problems');
                Route::post('/{encounter}/physio/plan', [ConsultationController::class, 'physioPlan'])->middleware('throttle:60,1')->name('physio.plan');
                Route::get('/{encounter}/physio/courses/{course}/exercise-sheet', [ConsultationController::class, 'physioExerciseSheet'])->whereNumber('course')->name('physio.courses.sheet');
                Route::get('/{encounter}/physio/courses/{course}/reports/{kind}', [ConsultationController::class, 'physioReport'])->whereNumber('course')
                    ->where('kind', 'assessment|plan|session|progress|package')->name('physio.courses.report');
                Route::post('/{encounter}/physio/courses/{course}/progress', [ConsultationController::class, 'physioProgress'])->whereNumber('course')->middleware('throttle:60,1')->name('physio.courses.progress');
                Route::post('/{encounter}/physio/courses/{course}/start', [ConsultationController::class, 'startPhysio'])->whereNumber('course')->middleware('throttle:60,1')->name('physio.courses.start');
                Route::post('/{encounter}/physio/courses/{course}/type', [ConsultationController::class, 'physioType'])->whereNumber('course')->middleware('throttle:60,1')->name('physio.courses.type');
                Route::post('/{encounter}/physio/courses/{course}/package', [ConsultationController::class, 'physioPackage'])->whereNumber('course')->middleware('throttle:30,1')->name('physio.courses.package');
                Route::post('/{encounter}/physio/courses/{course}/details', [ConsultationController::class, 'physioDetails'])->whereNumber('course')->middleware('throttle:60,1')->name('physio.courses.details');
                Route::post('/{encounter}/addenda', [ConsultationController::class, 'storeAddendum'])->name('addenda.store');
                // Start a treatment (with its plan, package and today's session) without leaving the visit.
                Route::post('/{encounter}/treatments', [ConsultationTreatmentController::class, 'store'])
                    ->whereNumber('encounter')->middleware('clinic_permission:treatment.start')->name('treatments.store');
            });

            // Dental extension (registry extension `odontogram`).
            Route::get('/{encounter}/dental/teeth/{tooth}', [DentalController::class, 'toothHistory'])->whereNumber('tooth')->name('dental.tooth');
            Route::middleware('clinic_permission:clinical.edit')->group(function () {
                Route::post('/{encounter}/dental/chart', [DentalController::class, 'chart'])->name('dental.chart');
                Route::post('/{encounter}/dental/plans', [DentalController::class, 'proposePlan'])->name('dental.plans.store');
                Route::post('/{encounter}/dental/plans/{plan}/accept', [DentalController::class, 'acceptPlan'])->name('dental.plans.accept');
                Route::post('/{encounter}/dental/plans/{plan}/items/{item}/start', [DentalController::class, 'startItem'])->name('dental.plans.items.start');
                Route::post('/{encounter}/dental/plans/{plan}/items/{item}/complete', [DentalController::class, 'completeItem'])->name('dental.plans.items.complete');
                Route::post('/{encounter}/dental/plans/{plan}/items/{item}/finish', [DentalController::class, 'finishItem'])->name('dental.plans.items.finish');
                Route::post('/{encounter}/dental/plans/{plan}/items/{item}/cancel', [DentalController::class, 'cancelItem'])->name('dental.plans.items.cancel');
                Route::post('/{encounter}/dental/periodontal', [DentalController::class, 'periodontal'])->name('dental.periodontal');
                Route::post('/{encounter}/dental/endodontic', [DentalSpecialtyController::class, 'saveEndodontic'])->name('dental.endodontic.store');
                Route::post('/{encounter}/dental/endodontic/{record}', [DentalSpecialtyController::class, 'saveEndodontic'])->whereNumber('record')->name('dental.endodontic.update');
                Route::post('/{encounter}/dental/implants', [DentalSpecialtyController::class, 'saveImplant'])->name('dental.implants.store');
                Route::post('/{encounter}/dental/implants/{record}', [DentalSpecialtyController::class, 'saveImplant'])->whereNumber('record')->name('dental.implants.update');
                Route::post('/{encounter}/dental/orthodontic', [DentalSpecialtyController::class, 'saveOrthodontic'])->name('dental.orthodontic.store');
                Route::post('/{encounter}/dental/orthodontic/{case}', [DentalSpecialtyController::class, 'saveOrthodontic'])->whereNumber('case')->name('dental.orthodontic.update');
                Route::post('/{encounter}/dental/orthodontic/{case}/visit', [DentalSpecialtyController::class, 'recordVisit'])->whereNumber('case')->name('dental.orthodontic.visit');
                Route::post('/{encounter}/dental/lab', [DentalSpecialtyController::class, 'orderLab'])->name('dental.lab.store');
            });

            // Physiotherapy extensions.
            Route::middleware('clinic_permission:clinical.edit')->prefix('/{encounter}/physio')->name('physio.')->group(function () {
                Route::post('/assessment', [PhysioController::class, 'assessment'])->name('assessment');
                Route::post('/session', [PhysioController::class, 'session'])->name('session');
                Route::post('/plans', [PhysioController::class, 'startPlan'])->name('plans.store');
                Route::put('/plans/{plan}/exercises', [PhysioController::class, 'exercises'])->name('plans.exercises');
                Route::post('/plans/{plan}/close', [PhysioController::class, 'closePlan'])->name('plans.close');
            });

            Route::post('/{encounter}/prescription', [PrescriptionController::class, 'store'])
                ->middleware('clinic_permission:prescription.manage')
                ->name('prescription.store');
        });

        // ==========================================
        // PRESCRIPTION STUDIO
        // ==========================================
        Route::prefix('prescriptions')->name('clinic.prescriptions.')->middleware(['clinic_entitled:patients'])->group(function () {
            // Who may print is `PrescriptionPolicy::print`: clinicians, and the front desk for a signed one.
            Route::get('/{prescription}/print', [PrescriptionController::class, 'print'])->name('print');

            Route::middleware(['clinic_permission:clinical.view', 'clinic_permission:prescription.manage'])->group(function () {
                Route::patch('/{prescription}', [PrescriptionController::class, 'update'])->name('update');
                Route::post('/{prescription}/items', [PrescriptionController::class, 'storeItem'])->name('items.store');
                Route::put('/{prescription}/items/{item}', [PrescriptionController::class, 'updateItem'])->scopeBindings()->name('items.update');
                Route::delete('/{prescription}/items/{item}', [PrescriptionController::class, 'destroyItem'])->scopeBindings()->name('items.destroy');
                Route::post('/{prescription}/allergy-review', [PrescriptionController::class, 'reviewAllergies'])->name('allergy-review');
                Route::post('/{prescription}/finalize', [PrescriptionController::class, 'finalize'])->name('finalize');
                Route::post('/{prescription}/cancel', [PrescriptionController::class, 'cancel'])->name('cancel');
            });
        });
        // ==========================================
        // LAB WORK (dental): every case with a lab, and what the labs are owed
        // ==========================================
        Route::prefix('lab')->name('clinic.lab.')->middleware(['clinic_entitled:patients'])->group(function () {
            Route::get('/', [ClinicLabController::class, 'index'])->name('index');
            Route::put('/{labOrder}', [ClinicLabController::class, 'update'])->whereNumber('labOrder')->name('update');
            Route::post('/{labOrder}/paid', [ClinicLabController::class, 'pay'])->whereNumber('labOrder')->name('pay');
        });
        // The work list of the clinic's own X-ray, lab and dental lab: each action checks the member does that department's work.
        Route::prefix('department-work')->name('clinic.department-work.')->middleware(['clinic_entitled:patients'])->group(function () {
            Route::get('/', [DepartmentWorkController::class, 'index'])->name('index');
            Route::post('/items/{item}/call', [DepartmentWorkController::class, 'call'])->whereNumber('item')->middleware('throttle:60,1')->name('call');
            Route::post('/items/{item}/start', [DepartmentWorkController::class, 'start'])->whereNumber('item')->name('start');
            Route::post('/items/{item}/complete', [DepartmentWorkController::class, 'complete'])->whereNumber('item')->name('complete');
            Route::post('/dental/{labOrder}/{step}', [DepartmentWorkController::class, 'step'])->whereNumber('labOrder')->name('step');
        });
        // Clinic-wide lists over the patients' records; each controller checks who may read it.
        Route::get('/treatment-plans', [TreatmentPlanListController::class, 'index'])->middleware('clinic_entitled:patients')->name('clinic.treatment-plans.index');
        Route::get('/imaging', [ImagingController::class, 'index'])->middleware('clinic_entitled:patients')->name('clinic.imaging.index');
        Route::post('/imaging/{document}/reviewed', [ImagingController::class, 'reviewed'])->whereNumber('document')->middleware('clinic_entitled:patients')->name('clinic.imaging.reviewed');
        Route::post('/imaging/{document}/remarks', [ImagingController::class, 'remarks'])->whereNumber('document')->middleware('clinic_entitled:patients')->name('clinic.imaging.remarks');
        // Every patient message, and sending a failed one again: the front desk and whoever runs the clinic.
        Route::prefix('messages')->name('clinic.messages.')->middleware(['clinic_entitled:patients', 'clinic_workspace:command_center,front_desk', 'clinic_permission:patient.view'])->group(function () {
            Route::get('/', [MessageCentreController::class, 'index'])->name('index');
            Route::post('/{message}/retry', [MessageCentreController::class, 'retry'])->whereNumber('message')->middleware('throttle:20,1')->name('retry');
        });
        // Staff tasks: every member;the controller limits what each one sees and changes.
        Route::prefix('tasks')->name('clinic.tasks.')->group(function () {
            Route::get('/', [ClinicTaskController::class, 'index'])->name('index');
            Route::post('/', [ClinicTaskController::class, 'store'])->name('store');
            Route::put('/{task}', [ClinicTaskController::class, 'update'])->whereNumber('task')->name('update');
            Route::put('/{task}/status', [ClinicTaskController::class, 'status'])->whereNumber('task')->name('status');
            Route::post('/{task}/comments', [ClinicTaskController::class, 'comment'])->whereNumber('task')->name('comments.store');
            Route::post('/{task}/proof', [ClinicTaskController::class, 'proof'])->whereNumber('task')->middleware('throttle:20,1')->name('proof.store');
            Route::get('/{task}/proof', [ClinicTaskController::class, 'downloadProof'])->whereNumber('task')->name('proof.download');
        });
        // The clinic's own papers; the controller limits others to what is shared with staff.
        Route::prefix('documents')->name('clinic.documents.')->group(function () {
            Route::get('/', [DocumentLibraryController::class, 'index'])->name('index');
            Route::post('/', [DocumentLibraryController::class, 'store'])->middleware('throttle:30,1')->name('store');
            Route::put('/{document}', [DocumentLibraryController::class, 'update'])->whereNumber('document')->name('update');
            Route::delete('/{document}', [DocumentLibraryController::class, 'destroy'])->whereNumber('document')->name('destroy');
            Route::get('/{document}/download', [DocumentLibraryController::class, 'download'])->whereNumber('document')->name('download');
        });
        // The owner's own pages.
        Route::get('/activity', [ActivityLogController::class, 'index'])->name('clinic.activity.index');
        Route::get('/subscription', [SubscriptionPageController::class, 'index'])->name('clinic.subscription.index');
        // ==========================================
        // INVESTIGATIONS (order → fulfilment → result → review)
        // ==========================================
        Route::prefix('orders')->name('clinic.orders.')->middleware(['clinic_entitled:patients', 'clinic_permission:clinical.view'])->group(function () {
            Route::get('/', [InvestigationController::class, 'index'])->name('index');
            Route::get('/{order}', [InvestigationController::class, 'show'])->whereNumber('order')->name('show');

            Route::middleware('clinic_permission:clinical.edit')->scopeBindings()->group(function () {
                Route::post('/{order}/items/{item}/collect', [InvestigationController::class, 'collect'])->name('items.collect');
                Route::post('/{order}/items/{item}/result', [InvestigationController::class, 'result'])->name('items.result');
                Route::post('/{order}/items/{item}/review', [InvestigationController::class, 'review'])->name('items.review');
                Route::post('/{order}/items/{item}/cancel', [InvestigationController::class, 'cancel'])->name('items.cancel');
            });
        });
        Route::post('/consultations/{encounter}/orders', [InvestigationController::class, 'store'])
            ->middleware(['clinic_entitled:patients', 'clinic_permission:clinical.view', 'clinic_permission:clinical.edit'])
            ->name('clinic.consultations.orders.store');
        Route::get('/investigations/search', [InvestigationController::class, 'catalogue'])
            ->middleware(['clinic_permission:clinical.edit', 'throttle:120,1'])
            ->name('clinic.investigations.search');

        // ==========================================
        // STOCK: items, deliveries, use, corrections, history (plan capability `inventory`; each action checks its own permission)
        // ==========================================
        Route::prefix('inventory')->name('clinic.inventory.')->middleware(['clinic_entitled:inventory', 'clinic_permission:inventory.view'])->group(function () {
            Route::get('/', [InventoryController::class, 'index'])->name('index');
            Route::post('/items', [InventoryController::class, 'storeItem'])->middleware('clinic_permission:inventory.manage')->name('items.store');
            Route::put('/items/{item}', [InventoryController::class, 'updateItem'])->whereNumber('item')->middleware('clinic_permission:inventory.manage')->name('items.update');
            Route::post('/items/{item}/receive', [InventoryController::class, 'receive'])->whereNumber('item')->middleware('clinic_permission:inventory.manage')->name('receive');
            Route::post('/items/{item}/use', [InventoryController::class, 'use'])->whereNumber('item')->middleware('clinic_permission:inventory.use')->name('use');
            Route::post('/items/{item}/send', [InventoryController::class, 'send'])->whereNumber('item')->middleware('clinic_permission:inventory.manage')->name('send');
            Route::post('/batches/{batch}/adjust', [InventoryController::class, 'adjust'])->whereNumber('batch')->middleware('clinic_permission:inventory.manage')->name('adjust');
            Route::post('/suppliers', [InventoryController::class, 'storeSupplier'])->middleware('clinic_permission:inventory.manage')->name('suppliers.store');
            Route::put('/suppliers/{supplier}', [InventoryController::class, 'updateSupplier'])->whereNumber('supplier')->middleware('clinic_permission:inventory.manage')->name('suppliers.update');
            Route::post('/orders', [InventoryController::class, 'storeOrder'])->middleware('clinic_permission:inventory.manage')->name('orders.store');
            Route::post('/orders/{order}/receive', [InventoryController::class, 'receiveOrder'])->whereNumber('order')->middleware('clinic_permission:inventory.manage')->name('orders.receive');
            Route::post('/orders/{order}/cancel', [InventoryController::class, 'cancelOrder'])->whereNumber('order')->middleware('clinic_permission:inventory.manage')->name('orders.cancel');
            Route::post('/orders/{order}/approve', [InventoryController::class, 'approveOrder'])->whereNumber('order')->middleware('clinic_permission:inventory.manage')->name('orders.approve');
            Route::post('/suppliers/{supplier}/pay', [InventoryController::class, 'paySupplier'])->whereNumber('supplier')->middleware('clinic_permission:inventory.manage')->name('suppliers.pay');
        });

        // ==========================================
        // BILLING: checkout after the consultation
        // ==========================================
        Route::prefix('billing')->name('clinic.billing.')->middleware(['clinic_entitled:billing', 'clinic_permission:billing.view'])->group(function () {
            // The Billing work center: whoever runs the clinic, the front desk, or billing staff (not a practitioner's day).
            Route::get('/', [CheckoutController::class, 'index'])->middleware('clinic_workspace:command_center,front_desk,billing')->name('index');
            // Billing's read-only sections: the refund and adjustment history, and the financial summary (finance reports' audience).
            Route::get('/reversals', [BillingRegisterController::class, 'reversals'])->middleware('clinic_workspace:command_center,front_desk,billing')->name('reversals');
            Route::get('/summary', [BillingRegisterController::class, 'summary'])->middleware(['clinic_permission:reports.view', 'clinic_workspace:command_center,billing'])->name('summary');
            // Money still due, by patient and by how old the bill is.
            Route::get('/outstanding', [OutstandingController::class, 'index'])->middleware('clinic_workspace:command_center,front_desk,billing')->name('outstanding');
            // Insurance claims; each change is authorised again at the bill's branch.
            Route::get('/claims', [InsuranceClaimController::class, 'index'])->middleware('clinic_workspace:command_center,front_desk,billing')->name('claims');
            Route::post('/claims', [InsuranceClaimController::class, 'store'])->middleware('throttle:30,1')->name('claims.store');
            Route::post('/claims/{claim}', [InsuranceClaimController::class, 'update'])->whereNumber('claim')->middleware('throttle:30,1')->name('claims.update');
            // One bill in full, for the Billing pages' detail (JSON); each action it offers is authorized again by its own route.
            Route::get('/bills/{bill}', [CheckoutController::class, 'bill'])->whereNumber('bill')->name('bills.show');
            Route::post('/bills/{bill}/refunds', [CheckoutController::class, 'refund'])
                ->middleware('clinic_permission:refund.process')->name('refunds.store');
            Route::post('/bills/{bill}/adjustments', [CheckoutController::class, 'adjust'])
                ->middleware('clinic_permission:discount.apply')->name('adjustments.store');
            // The owner's answer to a discount staff asked for (checked in the service).
            Route::post('/discounts/{discount}/approve', [DiscountRequestController::class, 'approve'])->whereNumber('discount')->name('discounts.approve');
            Route::post('/discounts/{discount}/reject', [DiscountRequestController::class, 'reject'])->whereNumber('discount')->name('discounts.reject');
        });
        // Billing one patient's consultation, and paying or printing one bill: the desk's work, not the
        // clinic's ledger, so each needs its own right at the record's branch (checked again in the
        // controller) rather than `billing.view`. A practitioner holds none of them.
        Route::prefix('billing')->name('clinic.billing.')->middleware('clinic_entitled:billing')->group(function () {
            Route::get('/checkout/{encounter}', [CheckoutController::class, 'show'])->whereNumber('encounter')
                ->middleware('clinic_permission:billing.create')->name('checkout');
            Route::post('/checkout/{encounter}', [CheckoutController::class, 'store'])->whereNumber('encounter')
                ->middleware('clinic_permission:billing.create')->name('checkout.store');
            Route::post('/bills/{bill}/payments', [CheckoutController::class, 'pay'])
                ->middleware('clinic_permission:payment.collect')->name('payments.store');
            Route::post('/bills/{bill}/instalments', [CheckoutController::class, 'planInstalments'])
                ->middleware('clinic_permission:payment.collect')->name('instalments.store');
            Route::delete('/bills/{bill}/instalments', [CheckoutController::class, 'clearInstalments'])
                ->middleware('clinic_permission:payment.collect')->name('instalments.destroy');
            Route::get('/bills/{bill}/print', [CheckoutController::class, 'printBill'])->name('bills.print');
            Route::get('/payments/{payment}/messages', [CheckoutController::class, 'paymentMessages'])->whereNumber('payment')
                ->middleware('clinic_permission:payment.collect')->name('payments.messages');
            Route::post('/payments/{payment}/messages/retry', [CheckoutController::class, 'retryPaymentMessages'])->whereNumber('payment')
                ->middleware(['clinic_permission:payment.collect', 'throttle:10,1'])->name('payments.messages.retry');
        });

        Route::get('/medicines/search', [PrescriptionController::class, 'medicines'])
            ->middleware(['clinic_permission:prescription.manage', 'throttle:120,1'])
            ->name('clinic.medicines.search');

        // ==========================================
        // PATIENTS & PATIENT 360 (Phase 2)
        // ==========================================
        // Plan layer: the module must be in the clinic's plan. Per-user access
        // is checked by `PatientPolicy` inside the controllers.
        // Doctor cover: given and ended by the owner or whoever manages staff (`PatientCoverageController`).
        Route::prefix('patient-coverage')->name('clinic.coverage.')->middleware('clinic_entitled:patients')->group(function () {
            Route::get('/', [PatientCoverageController::class, 'index'])->name('index');
            Route::post('/', [PatientCoverageController::class, 'store'])->middleware('throttle:30,1')->name('store');
            Route::delete('/{coverage}', [PatientCoverageController::class, 'destroy'])->whereNumber('coverage')->name('destroy');
        });

        Route::prefix('patients')->name('clinic.patients.')->middleware('clinic_entitled:patients')->group(function () {
            Route::get('/', [ClinicPatientController::class, 'index'])->name('index');
            // The directory as JSON keyset pages (PatientDirectory).
            Route::get('/directory', [PatientDirectoryController::class, 'index'])
                ->middleware('throttle:120,1')
                ->name('directory');
            Route::get('/create', [ClinicPatientController::class, 'create'])->name('create');
            // Duplicate-check is a step of registering a patient and returns
            // matching patients, so it needs the permission to register one.
            Route::post('/check-duplicate', [ClinicPatientController::class, 'checkDuplicate'])
                ->middleware(['clinic_permission:patient.create', 'throttle:clinic-patient-lookup'])
                ->name('check-duplicate');
            Route::post('/', [ClinicPatientController::class, 'store'])->name('store');
            Route::get('/deleted', [ClinicPatientController::class, 'deleted'])->name('deleted');
            Route::get('/{patient}', [Patient360Controller::class, 'show'])->name('show');
            // The printable patient summary (Patient 360 → Print): the page's data for this member, audited.
            Route::get('/{patient}/print', [Patient360Controller::class, 'print'])->name('print');
            Route::get('/{patient}/print-and-send', [Patient360Controller::class, 'printables'])->middleware('throttle:60,1')->name('print-and-send');
            Route::get('/{patient}/appointment-slip', [Patient360Controller::class, 'appointmentSlip'])->name('appointment-slip');
            Route::get('/{patient}/edit', [ClinicPatientController::class, 'edit'])->name('edit');
            Route::put('/{patient}', [ClinicPatientController::class, 'update'])->name('update');
            Route::post('/{patient}/transfer', [ClinicPatientController::class, 'transfer'])->name('transfer');
            // Look-alike records, for merging a duplicate.
            Route::get('/{patient}/duplicates', [ClinicPatientController::class, 'duplicates'])->middleware('throttle:clinic-patient-lookup')->name('duplicates');
            // Open the record to another branch of the clinic.
            Route::post('/{patient}/branches', [ClinicPatientController::class, 'shareWithBranch'])->middleware('throttle:30,1')->name('branches.store');
            Route::get('/{patient}/branches', [ClinicPatientController::class, 'branches'])->middleware('throttle:60,1')->name('branches.index');
            Route::delete('/{patient}/branches/{branch}', [ClinicPatientController::class, 'withdrawBranch'])->whereNumber('branch')->middleware('throttle:30,1')->name('branches.destroy');
            // Two records side by side before a merge, and the merges that can be undone.
            Route::get('/{patient}/compare/{other}', [ClinicPatientController::class, 'compare'])->whereNumber('other')->middleware('throttle:60,1')->name('compare');
            Route::get('/{patient}/merges', [ClinicPatientController::class, 'merges'])->middleware('throttle:60,1')->name('merges');
            // A patient's advance: take it, pay a bill from it, give it back (`PatientAdvances`).
            Route::post('/{patient}/advance', [PatientAdvanceController::class, 'store'])->middleware('throttle:30,1')->name('advance.store');
            Route::post('/{patient}/advance/use', [PatientAdvanceController::class, 'apply'])->middleware('throttle:30,1')->name('advance.use');
            Route::post('/{patient}/advance/return', [PatientAdvanceController::class, 'giveBack'])->middleware('throttle:30,1')->name('advance.return');
            // Bill one of the clinic's packages to this patient.
            Route::post('/{patient}/packages', [PatientPackageController::class, 'store'])->middleware('throttle:30,1')->name('packages.store');
            // Family members of a patient (`PatientFamily`).
            Route::post('/{patient}/family', [PatientFamilyController::class, 'store'])->middleware('throttle:60,1')->name('family.store');
            Route::delete('/{patient}/family/{link}', [PatientFamilyController::class, 'destroy'])->whereNumber('link')->name('family.destroy');
            // Clinical staff change recorded conditions/allergies/medications (writeClinicalData).
            Route::put('/{patient}/clinical-entries/{kind}', [PatientClinicalEntryController::class, 'update'])
                ->where('kind', 'condition|allergy|medication')
                ->name('clinical-entries.update');
            // Clinical staff manage safety alerts and the medical-history notes (writeClinicalData); history is kept.
            Route::post('/{patient}/alerts', [PatientSafetyController::class, 'storeAlert'])->name('alerts.store');
            Route::post('/{patient}/alerts/{alert}/resolve', [PatientSafetyController::class, 'resolveAlert'])->whereNumber('alert')->name('alerts.resolve');
            Route::put('/{patient}/medical-notes', [PatientSafetyController::class, 'updateNotes'])->name('medical-notes.update');
            Route::put('/{patient}/medical-history', [PatientSafetyController::class, 'updateHistory'])->name('medical-history.update');
            // Send a WhatsApp message by hand (approved templates only; each kind checks its own permission).
            Route::post('/{patient}/messages/share', [PatientMessageShareController::class, 'store'])->middleware('throttle:30,1')->name('messages.share');
            Route::post('/{patient}/session-packages', [PhysioController::class, 'sellPackage'])->name('session-packages.store');
            Route::post('/{patient}/session-packages/{package}/cancel', [PhysioController::class, 'cancelPackage'])->name('session-packages.cancel');
            // Patient 360 sections, each loaded when opened, a page at a time.
            Route::get('/{patient}/360/bills/{bill}', [Patient360SectionController::class, 'bill'])->whereNumber('bill')->name('360.bill');
            Route::get('/{patient}/360/dental/teeth/{tooth}', [Patient360SectionController::class, 'tooth'])->whereNumber('tooth')->name('360.dental.tooth');
            Route::get('/{patient}/360/{section}', [Patient360SectionController::class, 'show'])
                ->where('section', 'timeline|visits|encounters|appointments|treatment|prescriptions|investigations|billing|documents|follow-ups|communications|requests|audit|dental|physio|cases')
                ->middleware('throttle:240,1')
                ->name('360.section');
            // A case's lifecycle: recommend completion, close, reopen (`PatientCaseLifecycle` authorises each).
            Route::post('/{patient}/cases/{case}/{transition}', [Patient360SectionController::class, 'transitionCase'])
                ->whereNumber('case')->where('transition', 'recommend|close|reopen')
                ->middleware('throttle:60,1')->name('cases.transition');
            Route::post('/{patient}/dental/lab/{labOrder}/{step}', [DentalSpecialtyController::class, 'labStep'])
                ->whereNumber('labOrder')->where('step', 'send|start|receive|trial|accept|remake|fit|complete|cancel')
                ->name('dental.lab.step');
            Route::get('/{patient}/dental/plans/{plan}/estimate', [DentalController::class, 'estimate'])->whereNumber('plan')->name('dental.plans.estimate');
            Route::post('/{patient}/dental/plans/{plan}/{transition}', [DentalController::class, 'transitionPlan'])
                ->whereNumber('plan')->where('transition', 'accept|present|refer|pause|resume|decline|cancel')
                ->middleware('clinic_permission:clinical.edit')
                ->name('dental.plans.transition');
            Route::post('/{patient}/follow-ups', [PatientFollowUpController::class, 'store'])->name('follow-ups.store');
            Route::patch('/{patient}/follow-ups/{followUp}', [PatientFollowUpController::class, 'update'])->whereNumber('followUp')->name('follow-ups.update');
            Route::post('/{patient}/follow-ups/{followUp}/complete', [PatientFollowUpController::class, 'complete'])->whereNumber('followUp')->name('follow-ups.complete');
            Route::post('/{patient}/follow-ups/{followUp}/cancel', [PatientFollowUpController::class, 'cancel'])->whereNumber('followUp')->name('follow-ups.cancel');
            // Uploading needs its own permission. Being able to view a patient
            // is not enough to add files to their record.
            Route::post('/{patient}/documents', [Patient360Controller::class, 'uploadDocument'])
                ->middleware('clinic_permission:documents.manage')
                ->name('documents.store');
            Route::get('/{patient}/documents/{document}', [Patient360Controller::class, 'downloadDocument'])
                ->whereNumber('document')
                ->name('documents.download');

            // Treatments (T7/T8): reading needs patient.view (PatientPolicy +
            // branch); every write is authorised again in PatientTreatments.
            Route::get('/{patient}/treatments', [PatientTreatmentController::class, 'index'])->name('treatments.index');
            Route::get('/{patient}/treatments/options', [PatientTreatmentController::class, 'options'])
                ->middleware('clinic_permission:treatment.start')->name('treatments.options');
            Route::post('/{patient}/treatments', [PatientTreatmentController::class, 'store'])
                ->middleware('clinic_permission:treatment.start')->name('treatments.store');
            // A treatment without a catalogue entry (e.g. an ad-hoc physiotherapy programme): same canonical model.
            Route::post('/{patient}/treatments/adhoc', [TreatmentCareController::class, 'startAdHoc'])
                ->middleware('clinic_permission:treatment.start')->name('treatments.adhoc');

            // Treatment charges outside a consultation: this patient's due charges, billed at the desk.
            // Billing work, not the ledger (OD-9), so `billing.create` rather than `billing.view`.
            Route::middleware('clinic_permission:billing.create')->group(function () {
                Route::get('/{patient}/treatment-charges', [TreatmentChargeController::class, 'index'])->name('treatment-charges.index');
                Route::post('/{patient}/treatment-charges', [TreatmentChargeController::class, 'store'])
                    ->middleware('clinic_permission:billing.create')->name('treatment-charges.store');
            });

            // Consents (X1).
            Route::get('/{patient}/consents', [PatientConsentController::class, 'index'])->name('consents.index');
            // The consent form to print and sign (nothing is recorded by printing).
            Route::get('/{patient}/consents/print', [PatientConsentController::class, 'print'])->middleware('clinic_permission:consent.manage')->name('consents.print');
            Route::middleware('clinic_permission:consent.manage')->group(function () {
                Route::post('/{patient}/consents', [PatientConsentController::class, 'store'])->name('consents.store');
                Route::post('/{patient}/consents/{consent}/revoke', [PatientConsentController::class, 'revoke'])->whereNumber('consent')->name('consents.revoke');
            });
        });

        // ==========================================
        // TREATMENTS (detail, execution, board)
        // ==========================================
        Route::prefix('treatments')->name('clinic.treatments.')->middleware('clinic_entitled:patients')->group(function () {
            Route::get('/', [TreatmentBoardController::class, 'index'])
                ->middleware(['clinic_permission:patient.view', 'throttle:120,1'])->name('board');
            Route::get('/{treatment}', [PatientTreatmentController::class, 'show'])->whereNumber('treatment')->name('show');
            // Packages belong to one treatment; selling and adjusting need billing rights (checked in the controller/service).
            Route::whereNumber(['treatment', 'package'])->group(function () {
                Route::get('/{treatment}/packages/eligible', [TreatmentCareController::class, 'eligiblePackages'])->name('packages.eligible');
                Route::post('/{treatment}/packages', [TreatmentCareController::class, 'sellPackage'])->name('packages.store');
                Route::post('/{treatment}/packages/{package}/adjust', [TreatmentCareController::class, 'adjustPackage'])->name('packages.adjust');
            });

            Route::middleware('clinic_permission:treatment.execute')->whereNumber(['treatment', 'stage'])->group(function () {
                Route::post('/{treatment}/pause', [PatientTreatmentController::class, 'pause'])->name('pause');
                Route::post('/{treatment}/resume', [PatientTreatmentController::class, 'resume'])->name('resume');
                Route::post('/{treatment}/cancel', [PatientTreatmentController::class, 'cancel'])->name('cancel');
                // Care inside the treatment: context, completion, plan revisions, sessions (4E.2).
                Route::put('/{treatment}/context', [TreatmentCareController::class, 'context'])->name('context');
                Route::post('/{treatment}/complete', [TreatmentCareController::class, 'complete'])->name('complete');
                Route::middleware('clinic_permission:clinical.edit')->whereNumber(['plan', 'session'])->group(function () {
                    Route::post('/{treatment}/plans', [TreatmentCareController::class, 'startPlan'])->name('plans.store');
                    Route::post('/{treatment}/plans/{plan}/revise', [TreatmentCareController::class, 'revisePlan'])->name('plans.revise');
                    Route::post('/{treatment}/sessions', [TreatmentCareController::class, 'openSession'])->name('sessions.store');
                    Route::put('/{treatment}/sessions/{session}', [TreatmentCareController::class, 'saveSession'])->name('sessions.update');
                    Route::post('/{treatment}/sessions/{session}/complete', [TreatmentCareController::class, 'completeSession'])->name('sessions.complete');
                    Route::post('/{treatment}/sessions/{session}/reverse', [TreatmentCareController::class, 'reverseSession'])->name('sessions.reverse');
                });
                Route::scopeBindings()->group(function () {
                    Route::post('/{treatment}/stages/{stage}/start', [PatientTreatmentController::class, 'startStage'])->name('stages.start');
                    Route::post('/{treatment}/stages/{stage}/complete', [PatientTreatmentController::class, 'completeStage'])->name('stages.complete');
                    Route::post('/{treatment}/stages/{stage}/skip', [PatientTreatmentController::class, 'skipStage'])->name('stages.skip');
                    Route::post('/{treatment}/stages/{stage}/procedures', [PatientTreatmentController::class, 'recordProcedure'])->name('stages.procedures.store');
                });
            });
        });
        Route::get('/search/patients', [ClinicPatientController::class, 'search'])
            ->middleware(['clinic_entitled:patients', 'clinic_permission:patient.search', 'throttle:clinic-patient-lookup'])
            ->name('clinic.patients.search');

        // ==========================================
        // APPOINTMENTS (Phase 2)
        // ==========================================
        // These routes had no permission check at the route or in the
        // controller. The nav hid Appointments from users without
        // `appointment.view`, but any clinic user could still open, create or
        // re-status appointments directly. Each action now needs its own
        // permission, on top of the plan layer.
        Route::prefix('appointments')->name('clinic.appointments.')->middleware('clinic_entitled:appointments')->group(function () {
            Route::get('/', [ClinicAppointmentController::class, 'index'])
                ->middleware('clinic_permission:appointment.view')
                ->name('index');
            Route::get('/availability', [ClinicAppointmentController::class, 'availability'])
                ->middleware(['clinic_permission:appointment.view', 'throttle:60,1'])
                ->name('availability');
            Route::get('/{appointment}/brief', [ClinicAppointmentController::class, 'brief'])
                ->whereNumber('appointment')
                ->middleware(['clinic_permission:appointment.view', 'clinic_permission:clinical.view', 'throttle:120,1'])
                ->name('brief');
            Route::post('/', [ClinicAppointmentController::class, 'store'])
                ->middleware('clinic_permission:appointment.create')
                ->name('store');
            Route::patch('/{appointment}/reschedule', [ClinicAppointmentController::class, 'reschedule'])
                ->middleware('clinic_permission:appointment.manage')
                ->name('reschedule');
            Route::patch('/{appointment}/status', [ClinicAppointmentController::class, 'updateStatus'])
                ->middleware('clinic_permission:appointment.manage')
                ->name('status');
            Route::post('/{appointment}/cancel', [ClinicAppointmentController::class, 'cancel'])
                ->middleware('clinic_permission:appointment.manage')
                ->name('cancel');
            Route::patch('/{appointment}/patient', [ClinicAppointmentController::class, 'linkPatient'])
                ->middleware('clinic_permission:appointment.manage')
                ->name('link-patient');
            Route::put('/settings', [AppointmentSettingsController::class, 'update'])
                ->middleware('clinic_permission:settings.manage')
                ->name('settings');
            Route::get('/{appointment}/edit-options', [AppointmentEditController::class, 'options'])
                ->whereNumber('appointment')
                ->middleware(['clinic_permission:appointment.manage', 'throttle:60,1'])
                ->name('edit-options');
            Route::patch('/{appointment}', [AppointmentEditController::class, 'update'])
                ->whereNumber('appointment')
                ->middleware('clinic_permission:appointment.manage')
                ->name('update');
            Route::get('/history', [AppointmentHistoryController::class, 'index'])
                ->middleware('clinic_permission:appointment.view')
                ->name('history');
            Route::get('/history/export', [AppointmentHistoryController::class, 'export'])
                ->middleware(['clinic_permission:appointment.view', 'clinic_permission:reports.view', 'throttle:10,1'])
                ->name('history.export');
            Route::get('/reminders', [AppointmentReminderController::class, 'index'])
                ->middleware('clinic_permission:appointment.view')
                ->name('reminders');
            Route::put('/reminders/settings', [AppointmentReminderController::class, 'settings'])
                ->middleware('clinic_permission:settings.manage')
                ->name('reminders.settings');
            Route::middleware(['clinic_permission:appointment.manage', 'throttle:30,1'])->group(function () {
                Route::post('/reminders/{reminder}/cancel', [AppointmentReminderController::class, 'cancel'])->whereNumber('reminder')->name('reminders.cancel');
                Route::post('/reminders/{reminder}/restore', [AppointmentReminderController::class, 'restore'])->whereNumber('reminder')->name('reminders.restore');
                Route::post('/reminders/{reminder}/retry', [AppointmentReminderController::class, 'retry'])->whereNumber('reminder')->name('reminders.retry');
            });
            Route::post('/waitlist', [AppointmentWaitlistController::class, 'store'])
                ->middleware('clinic_permission:appointment.create')
                ->name('waitlist.store');
            Route::delete('/waitlist/{entry}', [AppointmentWaitlistController::class, 'destroy'])
                ->middleware('clinic_permission:appointment.create')
                ->name('waitlist.destroy');
        });

        // "My profile": the member's own staff record, read-only (always their own: there is no id in the URL).
        Route::get('my-profile', [ClinicMyProfileController::class, 'show'])->name('clinic.my-profile.show');

        // ==========================================
        // ATTENDANCE: staff check themselves in; managers mark the team
        // ==========================================
        // The controller decides who may see or change what (own attendance, or `leave.approve` / `staff.manage`).
        Route::prefix('attendance')->name('clinic.attendance.')->group(function () {
            Route::get('/', [ClinicAttendanceController::class, 'index'])->name('index');
            Route::post('/check-in', [ClinicAttendanceController::class, 'checkIn'])->middleware('throttle:20,1')->name('check-in');
            Route::post('/check-out', [ClinicAttendanceController::class, 'checkOut'])->middleware('throttle:20,1')->name('check-out');
            Route::put('/{employee}', [ClinicAttendanceController::class, 'mark'])->whereNumber('employee')->name('mark');
            Route::put('/{employee}/roster', [ClinicAttendanceController::class, 'roster'])->whereNumber('employee')->name('roster');
            Route::post('/shifts', [ClinicAttendanceController::class, 'saveShift'])->name('shifts.save');
            Route::put('/shifts/{shift}', [ClinicAttendanceController::class, 'saveShift'])->whereNumber('shift')->name('shifts.update');
            Route::delete('/shifts/{shift}', [ClinicAttendanceController::class, 'deleteShift'])->whereNumber('shift')->name('shifts.delete');
        });

        // ==========================================
        // LEAVE: staff request their own; approvers decide
        // ==========================================
        // Index and requests check `leave.request` or `leave.approve` in the
        // controller (either is enough); deciding needs `leave.approve`.
        Route::prefix('leave')->name('clinic.leave.')->group(function () {
            Route::get('/', [ClinicLeaveController::class, 'index'])->name('index');
            Route::post('/', [ClinicLeaveController::class, 'store'])->name('store');
            Route::put('/allowance', [ClinicLeaveController::class, 'allowance'])->name('allowance');
            Route::post('/{leave}/approve', [ClinicLeaveController::class, 'approve'])
                ->middleware('clinic_permission:leave.approve')
                ->name('approve');
            Route::post('/{leave}/reject', [ClinicLeaveController::class, 'reject'])
                ->middleware('clinic_permission:leave.approve')
                ->name('reject');
            Route::post('/{leave}/cancel', [ClinicLeaveController::class, 'cancel'])->name('cancel');
        });

        // ==========================================
        // VISITS (Phase 2)
        // ==========================================
        Route::prefix('visits')->name('clinic.visits.')->middleware('clinic_entitled:patients')->group(function () {
            Route::get('/', [ClinicVisitController::class, 'index'])
                ->middleware('clinic_permission:visit.view')
                ->name('index');
            Route::post('/', [ClinicVisitController::class, 'store'])
                ->middleware('clinic_permission:visit.create')
                ->name('store');
        });

        // ==========================================
        // ONBOARDING WIZARD
        // ==========================================
        Route::prefix('onboarding')->name('clinic.onboarding.')->group(function () {
            // Anyone in the clinic can see where setup stands; only a clinic
            // admin can tick steps off or finish it.
            Route::get('/', [ClinicOnboardingController::class, 'index'])->name('index');
            Route::post('/', [ClinicOnboardingController::class, 'update'])
                ->middleware('clinic_permission:settings.manage')
                ->name('update');
            Route::post('/complete', [ClinicOnboardingController::class, 'complete'])
                ->middleware('clinic_permission:settings.manage')
                ->name('complete');

            // The onboarding engine. Who may change which session is decided
            // in the controller: clinic setup needs settings.manage, a staff
            // member's own setup is theirs alone.
            Route::get('/account', [ClinicOnboardingController::class, 'account'])->name('account');
            Route::post('/account', [ClinicOnboardingController::class, 'saveAccount'])->name('account.store');
            Route::get('/done', [ClinicOnboardingController::class, 'done'])->name('done');
            Route::post('/pause', [ClinicOnboardingController::class, 'pause'])->name('pause');
            Route::post('/resume', [ClinicOnboardingController::class, 'resume'])->name('resume');
            Route::put('/steps/{step}/draft', [ClinicOnboardingController::class, 'draft'])
                ->middleware('throttle:120,1')
                ->where('step', '[a-z_]+')
                ->name('draft');
            Route::post('/steps/{step}', [ClinicOnboardingController::class, 'submit'])
                ->middleware('throttle:60,1')
                ->where('step', '[a-z_]+')
                ->name('submit');
            Route::post('/steps/{step}/skip', [ClinicOnboardingController::class, 'skip'])
                ->where('step', '[a-z_]+')
                ->name('skip');
            Route::post('/documents', [ClinicOnboardingController::class, 'uploadDocument'])
                ->middleware('throttle:30,1')
                ->name('documents.store');
        });

        // ==========================================
        // CLINIC ADMIN (staff, invitations, infrastructure)
        // ==========================================
        Route::prefix('admin')->name('admin.')->group(function () {
            Route::middleware('clinic_permission:staff.manage')->group(function () {
                Route::resource('employees', ClinicAdminEmployeeController::class);
                Route::patch('employees/{employee}/status', [ClinicAdminEmployeeController::class, 'updateStatus'])->name('employees.status');
                Route::get('employees/{employee}/photo', [StaffProfileController::class, 'photo'])->name('employees.photo');
                Route::post('employees/{employee}/photo', [StaffProfileController::class, 'uploadPhoto'])->name('employees.photo.store');
                Route::put('employees/{employee}/branches', [StaffProfileController::class, 'branches'])->name('employees.branches');

                // A practitioner's professional record: its own permission.
                Route::middleware('clinic_permission:practitioner.manage')->group(function () {
                    Route::put('employees/{employee}/professional', [StaffProfileController::class, 'professional'])->name('employees.professional');
                    Route::post('employees/{employee}/qualifications', [StaffProfileController::class, 'storeQualification'])->name('employees.qualifications.store');
                    Route::put('employees/{employee}/qualifications/{qualification}', [StaffProfileController::class, 'updateQualification'])->name('employees.qualifications.update');
                    Route::delete('employees/{employee}/qualifications/{qualification}', [StaffProfileController::class, 'destroyQualification'])->name('employees.qualifications.destroy');
                    Route::put('employees/{employee}/services', [StaffProfileController::class, 'services'])->name('employees.services');
                    Route::put('employees/{employee}/schedule', [StaffProfileController::class, 'schedule'])->name('employees.schedule');
                });

                // Staff documents: private files, streamed only after the same
                // checks as the profile. Verifying is its own permission.
                Route::post('employees/{employee}/documents', [StaffDocumentController::class, 'store'])
                    ->middleware('throttle:30,1')
                    ->name('employees.documents.store');
                Route::get('employees/{employee}/documents/{document}', [StaffDocumentController::class, 'download'])->name('employees.documents.download');
                Route::middleware('clinic_permission:staff.documents.verify')->group(function () {
                    Route::post('employees/{employee}/documents/{document}/verify', [StaffDocumentController::class, 'verify'])->name('employees.documents.verify');
                    Route::post('employees/{employee}/documents/{document}/reject', [StaffDocumentController::class, 'reject'])->name('employees.documents.reject');
                });
                Route::get('staff-documents/settings', [StaffDocumentController::class, 'settings'])->name('staff-documents.settings');
                Route::put('staff-documents/settings', [StaffDocumentController::class, 'updateSettings'])->name('staff-documents.update');
                Route::post('staff-documents/types', [StaffDocumentController::class, 'storeType'])->name('staff-documents.types.store');

                // The team at a glance, the doctors, and who can sign in (with the controls over those sign-ins).
                Route::get('team', [TeamOverviewController::class, 'dashboard'])->name('team.overview');
                Route::get('doctors', [TeamOverviewController::class, 'doctors'])->name('doctors.index');
                Route::get('logins', [LoginAccessController::class, 'index'])->name('logins.index');
                Route::post('employees/{employee}/resend-invitation', [LoginAccessController::class, 'resend'])->middleware('throttle:20,1')->name('logins.resend');
                Route::post('employees/{employee}/password-link', [LoginAccessController::class, 'sendPasswordReset'])->middleware('throttle:10,1')->name('logins.reset');
                Route::post('employees/{employee}/sign-out', [LoginAccessController::class, 'signOut'])->middleware('throttle:20,1')->name('logins.sign-out');
                Route::post('employees/{employee}/unlock', [LoginAccessController::class, 'unlock'])->middleware('throttle:20,1')->name('logins.unlock');
                Route::get('invitations', [LoginAccessController::class, 'invitations'])->name('invitations.index');
                Route::get('branch-access', [BranchAccessController::class, 'index'])->name('branch-access.index');
                Route::put('employees/{employee}/branch-roles', [BranchAccessController::class, 'update'])->middleware(['clinic_permission:roles.manage', 'throttle:30,1'])->name('branch-access.update');
                Route::get('security-activity', [SecurityActivityController::class, 'index'])->name('security-activity.index');

                Route::prefix('invitations')->name('invitations.')->group(function () {
                    Route::post('/', [ClinicAdminEmployeeInvitationController::class, 'store'])->name('store');
                    Route::post('/{invitation}/revoke', [ClinicAdminEmployeeInvitationController::class, 'revoke'])->name('revoke');
                });
            });

            // No separate department/room permission exists: both are branch
            // infrastructure, managed by whoever manages branches.
            Route::middleware('clinic_permission:branch.manage')->group(function () {
                Route::resource('branches', ClinicAdminBranchController::class)->only(['index', 'show', 'store', 'update', 'destroy'])->whereNumber('branch');
                Route::post('branches/{branch}/floors', [ClinicAdminBranchLayoutController::class, 'storeFloor'])->name('branches.floors.store');
                Route::put('branches/{branch}/floors', [ClinicAdminBranchLayoutController::class, 'renameFloor'])->name('branches.floors.rename');
                Route::put('branches/{branch}/floors/status', [ClinicAdminBranchLayoutController::class, 'floorStatus'])->name('branches.floors.status');
                Route::delete('branches/{branch}/floors', [ClinicAdminBranchLayoutController::class, 'destroyFloor'])->name('branches.floors.destroy');
                Route::put('branches/{branch}/special-hours', [ClinicAdminBranchLayoutController::class, 'specialHours'])->name('branches.special-hours');
                Route::put('layout', [ClinicAdminBranchLayoutController::class, 'structure'])->name('layout.update');
                Route::put('branches/{branch}/hours', [ClinicAdminBranchLayoutController::class, 'hours'])->whereNumber('branch')->name('branches.hours');
                Route::put('branches/{branch}/queue', [ClinicAdminBranchLayoutController::class, 'queue'])->whereNumber('branch')->name('branches.queue');
                // Closed days, managed inside a branch.
                Route::get('settings/holidays', [HolidayController::class, 'index'])->name('holidays.index');
                Route::post('settings/holidays', [HolidayController::class, 'store'])->name('holidays.store');
                Route::post('settings/holidays/calendar', [HolidayController::class, 'importCalendarDays'])->name('holidays.calendar');
                Route::put('settings/holidays/{holiday}', [HolidayController::class, 'update'])->whereNumber('holiday')->name('holidays.update');
                Route::delete('settings/holidays/{holiday}', [HolidayController::class, 'destroy'])->whereNumber('holiday')->name('holidays.destroy');
                Route::resource('departments', ClinicAdminDepartmentController::class)->only(['index', 'store', 'update', 'destroy']);
                Route::resource('rooms', ClinicAdminRoomController::class)->only(['index', 'store', 'update', 'destroy']);
                Route::put('doctor-places/{employee}', [ClinicAdminRoomController::class, 'placement'])->whereNumber('employee')->name('rooms.placement');
            });

            // Treatment catalog (T1–T4), pricing (T5): catalog.manage, re-checked in the services.
            Route::middleware('clinic_permission:catalog.manage')->prefix('catalog')->name('catalog.')->group(function () {
                Route::get('treatments', [ClinicAdminTreatmentCatalogController::class, 'index'])->name('treatments.index');
                Route::post('treatments', [ClinicAdminTreatmentCatalogController::class, 'store'])->name('treatments.store');
                Route::get('treatments/{treatment}', [ClinicAdminTreatmentCatalogController::class, 'show'])->whereNumber('treatment')->name('treatments.show');
                Route::post('treatments/{treatment}/active', [ClinicAdminTreatmentCatalogController::class, 'setActive'])->whereNumber('treatment')->name('treatments.active');
                Route::put('treatments/{treatment}/capability', [ClinicAdminTreatmentCatalogController::class, 'setCapability'])->whereNumber('treatment')->name('treatments.capability');
                Route::post('treatments/{treatment}/versions', [ClinicAdminTreatmentCatalogController::class, 'storeVersion'])->whereNumber('treatment')->name('versions.store');
                Route::put('treatments/{treatment}/versions/{version}', [ClinicAdminTreatmentCatalogController::class, 'updateVersion'])->whereNumber(['treatment', 'version'])->name('versions.update');
                Route::post('treatments/{treatment}/versions/{version}/publish', [ClinicAdminTreatmentCatalogController::class, 'publish'])->whereNumber(['treatment', 'version'])->name('versions.publish');

                Route::get('/', [ClinicAdminCatalogPageController::class, 'index'])->name('index');
                // Branch prices: a service's price at one branch, and "Use clinic price".
                Route::get('branch-prices', [BranchPriceController::class, 'index'])->name('branch-prices.index');
                Route::put('branch-prices', [BranchPriceController::class, 'set'])->name('branch-prices.set');
                Route::delete('branch-prices', [BranchPriceController::class, 'clear'])->name('branch-prices.clear');
                Route::get('procedures', [ClinicAdminProcedureCatalogController::class, 'index'])->name('procedures.index');
                Route::post('procedures', [ClinicAdminProcedureCatalogController::class, 'store'])->name('procedures.store');
                Route::post('procedures/library', [ClinicAdminProcedureCatalogController::class, 'importLibrary'])->name('procedures.library');
                Route::put('procedures/{procedure}', [ClinicAdminProcedureCatalogController::class, 'update'])->whereNumber('procedure')->name('procedures.update');
                Route::post('procedures/{procedure}/active', [ClinicAdminProcedureCatalogController::class, 'setActive'])->whereNumber('procedure')->name('procedures.active');
                Route::put('procedures/{procedure}/materials', [ClinicAdminProcedureCatalogController::class, 'materials'])->whereNumber('procedure')->name('procedures.materials');

                Route::get('prices', [ClinicAdminPricingController::class, 'index'])->name('prices.index');
                Route::post('prices', [ClinicAdminPricingController::class, 'store'])->name('prices.store');

                Route::post('packages', [ClinicAdminPackageController::class, 'store'])->name('packages.store');
                Route::put('packages/{package}', [ClinicAdminPackageController::class, 'update'])->whereNumber('package')->name('packages.update');
            });

            // What each role may do at this clinic: the primary owner only (checked in the controller), in Owner Mode.
            Route::get('roles', [ClinicAdminRolePermissionController::class, 'index'])->name('roles.index');
            Route::put('roles/{role}/permissions', [ClinicAdminRolePermissionController::class, 'update'])->name('roles.permissions.update');
            Route::post('roles/{role}/reset', [ClinicAdminRolePermissionController::class, 'reset'])->name('roles.reset');

            // Roles the owner makes for this clinic, who holds which, and one login's own choices (same rule: owner only, Owner Mode).
            Route::post('roles/custom', [ClinicAdminCustomAccessController::class, 'store'])->name('roles.custom.store');
            Route::put('roles/custom/{role}/permissions', [ClinicAdminCustomAccessController::class, 'setPermission'])->whereNumber('role')->name('roles.custom.permissions');
            Route::delete('roles/custom/{role}', [ClinicAdminCustomAccessController::class, 'destroy'])->whereNumber('role')->name('roles.custom.destroy');
            Route::get('access', [ClinicAdminCustomAccessController::class, 'people'])->name('access.index');
            Route::put('access/{membership}/roles', [ClinicAdminCustomAccessController::class, 'assign'])->whereNumber('membership')->name('access.roles');
            Route::put('access/{membership}/permissions', [ClinicAdminCustomAccessController::class, 'setOverride'])->whereNumber('membership')->name('access.permissions');

            // Who changed access and undoing it, and who a change would touch before it is made.
            Route::get('access-history', [ClinicAdminAccessHistoryController::class, 'index'])->name('access-history.index');
            Route::post('access-history/{entry}/undo', [ClinicAdminAccessHistoryController::class, 'undo'])->whereNumber('entry')->name('access-history.undo');
            Route::get('access-preview', [ClinicAdminAccessHistoryController::class, 'preview'])->name('access-preview');

            // Specialties (T6): readable by catalog managers; changed only by the owner, in Owner Mode.
            Route::get('specialties', [ClinicAdminSpecialtyController::class, 'index'])
                ->middleware('clinic_permission:catalog.manage')->name('specialties.index');
            Route::put('specialties', [ClinicAdminSpecialtyController::class, 'update'])
                ->middleware(['clinic_permission:specialty.configure', 'clinic_owner_mode'])->name('specialties.update');

            Route::middleware('clinic_permission:settings.manage')->group(function () {
                // Who does X-ray and lab work here.
                Route::get('settings/departments', [DepartmentWorkSettingsController::class, 'index'])->name('settings.departments');
                Route::put('settings/departments', [DepartmentWorkSettingsController::class, 'update'])->name('settings.departments.update');
                // Consent types and their versioned wording.
                Route::get('consents', [ConsentTypeController::class, 'index'])->name('consents.index');
                Route::post('consents', [ConsentTypeController::class, 'store'])->name('consents.store');
                Route::put('consents/{type}', [ConsentTypeController::class, 'update'])->whereNumber('type')->name('consents.update');
                Route::post('consents/{type}/active', [ConsentTypeController::class, 'setActive'])->whereNumber('type')->name('consents.active');

                Route::get('profile', [ClinicAdminProfileController::class, 'show'])->name('profile.show');
                Route::put('profile', [ClinicAdminProfileController::class, 'update'])->name('profile.update');
                Route::get('settings', [ClinicAdminSettingsController::class, 'index'])->name('settings.index');
                Route::put('settings', [ClinicAdminSettingsController::class, 'update'])->name('settings.update');
                Route::get('settings/patient-form', [ClinicAdminSettingsController::class, 'patientForm'])->name('settings.patient-form');
                Route::put('settings/patient-fields', [ClinicAdminSettingsController::class, 'updatePatientFields'])->name('settings.patient-fields');
                Route::post('settings/patient-fields/template', [ClinicAdminSettingsController::class, 'applyPatientFieldTemplate'])->name('settings.patient-fields.template');
                Route::put('settings/patient-flow', [ClinicAdminSettingsController::class, 'updatePatientFlow'])->name('settings.patient-flow');
                Route::put('settings/check-in', [ClinicAdminSettingsController::class, 'updateCheckIn'])->name('settings.check-in');
                Route::put('settings/quick-care', [ClinicAdminSettingsController::class, 'updateQuickCare'])->name('settings.quick-care');
                Route::get('settings/catalogue/{kind}', [ClinicAdminSettingsController::class, 'catalogue'])->name('settings.catalogue.index');
                Route::post('settings/catalogue/{kind}', [ClinicAdminSettingsController::class, 'addCatalogueItem'])->name('settings.catalogue.store');
                Route::put('settings/catalogue/{kind}/{key}', [ClinicAdminSettingsController::class, 'configureCatalogueItem'])->name('settings.catalogue.update');
                Route::put('settings/case-number', [ClinicAdminSettingsController::class, 'updateCaseNumber'])->name('settings.case-number');
                Route::put('settings/billing', [ClinicAdminSettingsController::class, 'updateBilling'])->name('settings.billing');
                // The owner's automation: missed appointments, dental recall and the WhatsApp messages patients get.
                // What a visit costs: registration and consultation fees by kind, per clinic, branch and doctor.
                // Where each branch's patients pay: UPI ID and payment methods, with the clinic's as the fallback.
                Route::get('settings/branch-payments', [BranchPaymentController::class, 'index'])->name('settings.branch-payments');
                Route::put('settings/branch-payments', [BranchPaymentController::class, 'update'])->name('settings.branch-payments.update');
                Route::get('settings/fees', [FeeController::class, 'index'])->name('settings.fees');
                Route::post('settings/fees', [FeeController::class, 'store'])->name('settings.fees.store');
                Route::put('settings/fees/rules', [FeeController::class, 'updateRules'])->name('settings.fees.rules');
                Route::get('settings/automation', [ClinicAdminSettingsController::class, 'automation'])->name('settings.automation');
                Route::put('settings/automation', [ClinicAdminSettingsController::class, 'updateAutomation'])->name('settings.automation.update');
                // The owner's own copy of the clinic's data, and whether the system is backed up.
                Route::get('settings/data', [ClinicDataController::class, 'index'])->name('settings.data');
                Route::post('settings/data/restore', [ClinicDataController::class, 'restore'])->middleware('throttle:5,10')->name('settings.data.restore');
                Route::post('settings/data/confirm', [ClinicDataController::class, 'confirm'])->middleware('clinic_owner_mode')->name('settings.data.confirm');
                Route::get('settings/data/download', [ClinicDataController::class, 'download'])->middleware(['clinic_owner_mode', 'throttle:5,10'])->name('settings.data.download');
                Route::get('settings/physio', [ClinicAdminSettingsController::class, 'physio'])->name('settings.physio');
                Route::put('settings/physio', [ClinicAdminSettingsController::class, 'updatePhysio'])->name('settings.physio.update');
            });
        });
    });
};

// ==========================================
// APPLY ROUTING ARCHITECTURE
// ==========================================

if (config('app.routing_mode') === 'path') {
    Route::prefix('company')->group($companyRoutes);
    Route::prefix('clinic')->group($clinicRoutes);
} else {
    Route::domain('admin.'.$baseDomain)->group($companyRoutes);
    Route::domain('{clinic}.'.$baseDomain)->group($clinicRoutes);
}

require __DIR__.'/auth.php';

Route::middleware(['auth'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Web Views
    Route::get('/notifications', [NotificationViewController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/preferences', [NotificationViewController::class, 'preferences'])->name('notifications.preferences.show');

    // API endpoints (AJAX)
    // Rate limits per signed-in user, per endpoint group (docs/security/rate-limits.md).
    Route::prefix('api/notifications')->name('api.notifications.')->middleware('throttle:api-notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::get('/unread-count', [NotificationController::class, 'unreadCount'])->name('unreadCount');
        Route::post('/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('markAllAsRead');
        Route::post('/bulk', [NotificationController::class, 'bulkAction'])->name('bulk');
        Route::patch('/{id}/read', [NotificationController::class, 'markAsRead'])->name('read');
        Route::patch('/{id}/archive', [NotificationController::class, 'archive'])->name('archive');

        Route::get('/preferences', [NotificationPreferenceController::class, 'show'])->name('preferences.show');
        Route::post('/preferences', [NotificationPreferenceController::class, 'update'])->name('preferences.update');
    });

    Route::prefix('search')->name('search.')->group(function () {
        Route::get('/results', function () {
            return view('search.results');
        })->name('results');
    });

    Route::prefix('api/search')->name('api.search.')->middleware('throttle:api-global-search')->group(function () {
        Route::get('/', [GlobalSearchController::class, 'search'])->name('index');
    });

    // Geo Location Intelligence APIs (Platform Master Data)
    Route::prefix('api/v1/geo')->name('api.v1.geo.')->middleware('throttle:api-geo')->group(function () {
        Route::get('/pincodes/{pincode}', [GeoLocationController::class, 'pincode'])->name('pincode');
        Route::get('/pincode/{pincode}', [GeoLocationController::class, 'pincode'])->name('pincode.alias');
        Route::get('/countries', [GeoLocationController::class, 'countries'])->name('countries');
        Route::get('/states', [GeoLocationController::class, 'states'])->name('states');
        Route::get('/districts', [GeoLocationController::class, 'districts'])->name('districts');
        Route::get('/cities', [GeoLocationController::class, 'cities'])->name('cities');
        Route::get('/areas', [GeoLocationController::class, 'areas'])->name('areas');
        Route::get('/pincodes', [GeoLocationController::class, 'pincodes'])->name('pincodes');
        Route::get('/search', [GeoLocationController::class, 'search'])->name('search');
        Route::post('/validate', [GeoLocationController::class, 'validateLocation'])->name('validate');
    });
});
