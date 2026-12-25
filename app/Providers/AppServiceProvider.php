<?php

namespace App\Providers;

use App\Contracts\MalwareScannerInterface;
use App\Contracts\TenantConnectionResolver;
use App\Contracts\VirusScannerInterface;
use App\Events\PaymentRecorded;
use App\Events\QueueItemTransitioned;
use App\Jobs\SendCampaignMessageJob;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\ClinicalEncounter;
use App\Models\ClinicMembership;
use App\Models\CommercialDocument;
use App\Models\CommercialInvoice;
use App\Models\CompanyDepartment;
use App\Models\CompanyEmployee;
use App\Models\CompanyQuotation;
use App\Models\CompanyTeam;
use App\Models\Contact;
use App\Models\Demo;
use App\Models\Lead;
use App\Models\MarketingCampaignRecipient;
use App\Models\MarketingContact;
use App\Models\MarketingWhatsAppConversation;
use App\Models\Organization;
use App\Models\PatientBilling;
use App\Models\PatientBillingPayment;
use App\Models\PatientProcedure;
use App\Models\PatientTreatmentStage;
use App\Models\Payment;
use App\Models\PhysioSession;
use App\Models\Task;
use App\Models\Trial;
use App\Models\User;
use App\Observers\CommercialDocumentObserver;
use App\Observers\CRM\DemoObserver;
use App\Observers\CRM\LeadObserver;
use App\Observers\CRM\TrialObserver;
use App\Observers\Marketing\MarketingContactObserver;
use App\Observers\Marketing\MarketingWhatsAppConversationObserver;
use App\Observers\Messaging\PatientMessageObserver;
use App\Observers\OrganizationObserver;
use App\Observers\PatientActivityObserver;
use App\Observers\PatientCareObserver;
use App\Observers\PaymentObserver;
use App\Observers\Security\ClinicalAuditObserver;
use App\Observers\Security\StaffIdentityAuditObserver;
use App\Observers\TaskObserver;
use App\Policies\CompanyDepartmentPolicy;
use App\Policies\CompanyTeamPolicy;
use App\Policies\MarketingWhatsAppConversationPolicy;
use App\Policies\QuotationPolicy;
use App\Scopes\TenantScope;
use App\Services\Backup\DatabaseDumper;
use App\Services\Backup\DatabaseRestorer;
use App\Services\Backup\MysqlDumper;
use App\Services\Backup\MysqlRestorer;
use App\Services\Billing\BillInstalments;
use App\Services\ClinicContext;
use App\Services\Communication\PatientMessaging;
use App\Services\CRM\CrmSettingsService;
use App\Services\Marketing\MarketingSettingsService;
use App\Services\OwnerMode\OwnerModeVerifier;
use App\Services\OwnerMode\PasswordOwnerModeVerifier;
use App\Services\Platform\SingleDatabaseTenantResolver;
use App\Services\Security\Malware\ClamAvScanner;
use App\Services\Security\Malware\FakeMalwareScanner;
use App\Services\Security\Malware\MalwareScannerVirusAdapter;
use App\Services\Security\Malware\UnconfiguredScanner;
use App\Services\Security\SecurityAudit;
use App\Services\Staff\ClinicRolePermissions;
use App\Shared\Search\Observers\SearchIndexObserver;
use App\Support\ClinicPortalErrors;
use App\Support\CrmPermissions;
use App\Support\CrmScope;
use App\Support\Specialty\SpecialtyEntitlements;
use App\UserType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Inertia\ExceptionResponse;
use Inertia\Inertia;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(ClinicContext::class);
        // Which specialty products the clinic bought, read once per request or job.
        $this->app->scoped(SpecialtyEntitlements::class);
        // What a clinic's owner changed about each role, read once per request or job (`ClinicRolePermissions`).
        $this->app->scoped(ClinicRolePermissions::class);
        // The CRM's tunable figures, read once per request or job.
        $this->app->scoped(CrmSettingsService::class);

        // Where a clinic's data lives: one primary database today (ADR-001 §P).
        $this->app->singleton(TenantConnectionResolver::class, SingleDatabaseTenantResolver::class);

        // Owner Mode's step-up check. A one-time code or MFA verifier replaces it here.
        $this->app->bind(OwnerModeVerifier::class, PasswordOwnerModeVerifier::class);

        // Database backups: mysqldump / mysql client, swappable (see BackupManager).
        $this->app->bind(DatabaseDumper::class, fn () => new MysqlDumper(config('database.default'), config('security.backup.mysqldump_binary')));
        $this->app->bind(DatabaseRestorer::class, fn () => new MysqlRestorer(config('security.backup.mysql_binary')));

        /*
         * One malware scanner for the whole app. `clamav` is the real one. In
         * production, anything else becomes `UnconfiguredScanner`, which fails
         * every scan, so uploads stop instead of being admitted unscanned.
         * `DummyVirusScanner` (always "clean") is gone. The older
         * `VirusScannerInterface` used by FileEngine is served by an adapter
         * over the same scanner.
         */
        $this->app->singleton(MalwareScannerInterface::class, function ($app) {
            if (config('security.malware.driver') === 'clamav') {
                $clam = config('security.malware.clamav');

                return new ClamAvScanner($clam['host'], $clam['port'], $clam['connect_timeout'], $clam['read_timeout'], $clam['max_bytes']);
            }

            if ($app->isProduction()) {
                logger()->critical('MALWARE_SCANNER is not a real scanner in production; every upload will be refused until it is.');

                return new UnconfiguredScanner;
            }

            return new FakeMalwareScanner;
        });
        $this->app->bind(VirusScannerInterface::class, MalwareScannerVirusAdapter::class);
    }

    public function boot(): void
    {
        /*
         * Production never shows debug output, even if APP_DEBUG=true was left
         * in its environment: a stack trace on a patient page would expose
         * query text, file paths and configuration to whoever triggered it.
         * The misconfiguration is logged loudly and reported by
         * `php artisan security:production-check`, which a deploy should run.
         */
        if ($this->app->isProduction() && config('app.debug')) {
            config(['app.debug' => false]);
            logger()->critical('APP_DEBUG was true in production and has been forced off. Fix the environment.');
        }

        /* Forwarded scheme and host are believed only from the proxies named in TRUSTED_PROXIES; see config/app.php. */
        if (filled(config('app.trusted_proxies'))) {
            \Illuminate\Http\Middleware\TrustProxies::at(
                config('app.trusted_proxies') === '*' ? '*' : array_map('trim', explode(',', (string) config('app.trusted_proxies'))),
            );
        }

        /*
         * Day filters that indexes can serve. `whereDate($column, $day)`
         * compiles to `date(column) = ?`, which wraps the column in a function
         * so no index on it is usable: on a hospital-sized tenant the
         * dashboard's "today" counts scanned every appointment the clinic had
         * ever booked. These compile to a half-open range on the bare column
         * instead, which is equivalent for DATE and DATETIME columns.
         */
        QueryBuilder::macro('whereOnDate', function (string $column, CarbonInterface|string $date) {
            $day = CarbonImmutable::parse($date)->startOfDay();

            /** @var QueryBuilder $this */
            return $this->where($column, '>=', $day->toDateString())->where($column, '<', $day->addDay()->toDateString());
        });
        QueryBuilder::macro('whereSinceDate', function (string $column, CarbonInterface|string $date) {
            /** @var QueryBuilder $this */
            return $this->where($column, '>=', CarbonImmutable::parse($date)->toDateString());
        });

        // The Clinic Portal's own error pages and session-expiry redirect.
        Inertia::handleExceptionsUsing(fn (ExceptionResponse $response) => ClinicPortalErrors::handle($response));

        /*
         * Where an already-signed-in visitor goes when they open a sign-in or
         * password page.
         *
         * Laravel's default is the `dashboard` route, which in this application
         * is the clinic one — so a signed-in Company user was sent into the
         * clinic portal and refused by its middleware.
         */
        RedirectIfAuthenticated::redirectUsing(function (Request $request): string {
            $user = $request->user();

            return $user && ($user->isMasterAdmin() || $user->user_type === UserType::CompanyUser)
                ? route('company.dashboard')
                : route('dashboard');
        });

        Relation::morphMap([
            'lead' => Lead::class,
            'clinic' => Clinic::class,
            'organization' => Organization::class,
            'contact' => Contact::class,
        ]);

        Route::model('quotation', CompanyQuotation::class);
        Gate::policy(CompanyQuotation::class, QuotationPolicy::class);
        Gate::policy(MarketingWhatsAppConversation::class, MarketingWhatsAppConversationPolicy::class);

        /*
         * The People hierarchy. Both policies were written, both name real
         * seeded permissions — `employees.view`, `departments.manage`,
         * `teams.manage`, held by CEO, Operations Manager, HR Manager and
         * System Administrator — and neither had ever been registered, so
         * nothing could authorise against them.
         */
        Gate::policy(CompanyDepartment::class, CompanyDepartmentPolicy::class);
        Gate::policy(CompanyTeam::class, CompanyTeamPolicy::class);

        Gate::before(function (User $user, string $ability) {
            if ($user->isMasterAdmin()) {
                return true;
            }

            return null; // Let Spatie handle the rest
        });

        // Own-account actions: no permission is needed beyond being company staff.
        Gate::define('manage-own-two-factor', fn (User $user) => in_array($user->user_type, [UserType::MasterAdmin, UserType::CompanyUser], true));

        // CRM surfaces that have no dedicated Eloquent policy. These resolve
        // through App\Support\CrmPermissions so they honour the same canonical
        // names and legacy aliases as the CRM policies.
        // Catalog *administration* is a management surface. Reps still receive
        // the package list they need for quotations through the lead payload,
        // so restricting this screen does not block their workflow.
        // Clinic WhatsApp numbers: integrations staff see them; only settings managers enter credentials.
        Gate::define('clinic-whatsapp.view', fn (User $user) => CrmPermissions::checkAny($user, 'view-integrations', 'manage-settings'));
        Gate::define('clinic-whatsapp.manage', fn (User $user) => CrmPermissions::check($user, 'manage-settings'));
        /* The company profile — legal name, GSTIN, address and bank on every document the company issues. */
        Gate::define('company.settings.manage', fn (User $user) => CrmPermissions::check($user, 'manage-settings'));

        /* The CRM's own settings are the CRM Manager's job as well as the company administrator's (the approved catalogue gives it manage-crm-settings). It opens nothing else. */
        /* Importing leads is for whoever may create a lead, and for the CRM Manager, whose job in the approved catalogue is keeping the CRM clean (manage-lead-imports). */
        Gate::define('crm.leads.import', fn (User $user) => Gate::forUser($user)->allows('create', \App\Models\Lead::class) || CrmPermissions::check($user, 'manage-lead-imports'));

        Gate::define('company.crm.settings.manage', fn (User $user) => CrmPermissions::checkAny($user, 'manage-crm-settings', 'manage-settings'));
        Gate::define('crm.packages.view', fn (User $user) => CrmPermissions::check($user, 'view-plans'));
        Gate::define('crm.operations.view', fn (User $user) => CrmScope::isManager($user));
        /* The price list: who may change what a package or an add-on costs. Reading it (`view-plans`) never grants this. */
        Gate::define('crm.packages.manage', fn (User $user) => CrmPermissions::checkAny($user, 'manage-packages', 'manage-settings'));
        /* Wider scope, team management, or simply belonging to a team: a rep may see their own roster. */
        Gate::define('crm.teams.view', fn (User $user) => CrmScope::level($user) !== CrmScope::LEVEL_ASSIGNED
            || CrmPermissions::check($user, 'manage-sales-teams')
            || DB::table('team_users')->where('user_id', $user->id)->exists());
        Gate::define('crm.teams.manage', fn (User $user) => CrmPermissions::check($user, 'manage-sales-teams'));
        /* Everyone in the CRM sees their own target; whose others they see is decided by their lead scope. */
        Gate::define('crm.targets.view', fn (User $user) => CrmPermissions::checkAny($user, 'view-crm', 'view-leads'));
        Gate::define('crm.targets.manage', fn (User $user) => CrmPermissions::check($user, 'manage-sales-targets'));
        Gate::define('crm.onboarding.view', fn (User $user) => CrmPermissions::checkAny($user, 'view-onboarding', 'view-pending-onboarding'));
        Gate::define('crm.subscriptions.view', fn (User $user) => CrmPermissions::checkAny($user, 'view-subscriptions', 'view-crm'));
        /*
         * The renewals queue is Customer Success's, with contract values and the plan price list in it. Being able
         * to read the CRM (`view-crm`) never opened it: the catalogue gives it to the roles that run renewals, and
         * the menu already asked for exactly that. The CRM address redirects here, so it asks the same question.
         */
        Gate::define('crm.renewals.view', fn (User $user) => CrmPermissions::check($user, 'view-renewals'));
        Gate::define('crm.dashboard.view', fn (User $user) => CrmPermissions::checkAny($user, 'view-crm', 'view-leads'));

        /*
         * The header search is for HQ staff. It authorizes the person; each group of
         * results inside it is gated by the permission of the module it searches.
         */
        Gate::define('company.search', fn (User $user) => in_array($user->user_type, [UserType::CompanyUser, UserType::MasterAdmin], true));

        // Customer Success gates
        Gate::define('cs.accounts.view', fn (User $user) => CrmPermissions::checkAny($user, 'view-organizations', 'view-crm'));
        Gate::define('cs.accounts.manage', fn (User $user) => CrmPermissions::check($user, 'manage-organizations'));
        /*
         * Acting on a contract — renew, change plan, record a value, add-ons, bills and payments, cancel. Managing a
         * customer *account* (health, owner, setup, clinics) is `manage-organizations`; the contract is the renewals
         * work and also asks for `view-renewals`, so a role that administers accounts without running renewals (the
         * CRM Manager) cannot renew by posting to the address. No new permission: it is the two that already exist.
         */
        Gate::define('cs.contracts.manage', fn (User $user) => CrmPermissions::check($user, 'manage-organizations') && CrmPermissions::check($user, 'view-renewals'));
        Gate::define('cs.renewals.view', fn (User $user) => CrmPermissions::check($user, 'view-renewals'));
        /*
         * Today and Setup are the module's own pages, not customer records. They ask for what the menu entry asks
         * for. A CRM reader still opens the accounts they are scoped to (`cs.accounts.view`, the policy) — that is
         * the CRM's own door to a customer — but not the module's overview of the whole book.
         */
        Gate::define('cs.overview.view', fn (User $user) => CrmPermissions::check($user, 'view-organizations'));

        /*
         * The Super Admin Command Center: the master admin, or whoever holds all four of the executive dashboard,
         * role management, company settings and the audit trail. See CommandCenterAccess for why those and no new
         * permission.
         */
        Gate::define(\App\Services\CommandCenter\CommandCenterAccess::GATE, fn (User $user) => \App\Services\CommandCenter\CommandCenterAccess::allows($user));

        // Team-wide reporting. The Overview itself is open to any CRM user —
        // a rep sees their own numbers there — but the sections that expose
        // other people's performance are management-only.
        Gate::define('crm.overview.team', fn (User $user) => CrmScope::isManager($user));
        Gate::define('crm.quotations.approve', fn (User $user) => CrmPermissions::check($user, 'approve-discounts'));
        /*
         * Its own permission, separate from `approve-discounts`: quotation and
         * trial-extension approval are different authorities that the Sales
         * Manager happens to hold both of. If they ever diverge, only one of
         * them has to move.
         */
        Gate::define('crm.trials.approve-extension', fn (User $user) => CrmPermissions::check($user, 'approve-trial-extensions'));

        // Proactive per-account WhatsApp send throttling — read from the
        // tenant's own `hourly_dispatch_rate` setting (Marketing Settings),
        // ahead of dispatch rather than only reacting to a 429 after the
        // fact. Keyed by WhatsApp account, not organization, since capacity
        // is a property of the sending number.
        RateLimiter::for('campaign-dispatch', function (SendCampaignMessageJob $job) {
            $recipient = MarketingCampaignRecipient::find($job->recipientId);
            $campaign = $recipient?->campaign;
            $accountId = $campaign?->whatsapp_account_id;
            $rate = ($campaign && $campaign->organization_id)
                ? app(MarketingSettingsService::class)->getSettings($campaign->organization_id)->hourly_dispatch_rate
                : 500;

            return Limit::perHour($rate ?: 500)->by('whatsapp-account:'.($accountId ?? 'unknown'));
        });

        /*
         * Per-address ceilings on the clinic's public auth forms. These sit
         * on top of the per-email lockout in `ClinicLoginRequest`, which one
         * machine could otherwise sidestep by trying a different email on
         * every attempt. The ceilings are generous enough for a reception
         * desk full of staff behind one office IP.
         */
        /*
         * Company sign-in: tighter than the clinic desk, because the people
         * behind it hold company-wide access. A ceiling per address stops one
         * machine cycling through accounts; a ceiling per email and address
         * stops it hammering one account's password.
         */
        RateLimiter::for('company-login', fn (Request $request) => [
            Limit::perMinute(20)->by('company-login:'.$request->ip()),
            Limit::perMinute(5)->by('company-login:'.mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
        ]);
        /*
         * A six-digit code has a million values, so guessing is limited per
         * person: by the account that passed the password step, and by the
         * signed-in user when confirming enrolment.
         */
        RateLimiter::for('company-2fa', fn (Request $request) => Limit::perMinute(5)->by(
            'company-2fa:'.($request->user()?->getAuthIdentifier() ?? $request->session()->get('company_2fa.user_id') ?? $request->ip())
        ));
        RateLimiter::for('clinic-login', fn (Request $request) => Limit::perMinute(30)->by('clinic-login:'.$request->ip()));
        RateLimiter::for('clinic-password', fn (Request $request) => Limit::perMinute(10)->by('clinic-password:'.$request->ip()));
        // Owner Mode checks a password, so it is limited like sign-in, per account.
        RateLimiter::for('clinic-owner-mode', fn (Request $request) => Limit::perMinute(5)->by('clinic-owner-mode:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        /*
         * Signed-in API and lookup endpoints, one bucket per user per group.
         * Keying on the user means a busy reception desk in one clinic can
         * never throttle anyone in another, and one user's heavy searching
         * does not use up their own notification polling. Numbers live in
         * config/security.php and docs/security/rate-limits.md.
         */
        $perUser = fn (string $group, string $configKey) => fn (Request $request) => Limit::perMinute((int) config("security.rate_limits.{$configKey}"))
            ->by($group.':'.($request->user()?->getAuthIdentifier() ?? $request->ip()));
        RateLimiter::for('clinic-patient-lookup', $perUser('clinic-patient-lookup', 'patient_lookup'));
        RateLimiter::for('api-global-search', $perUser('api-global-search', 'global_search'));
        RateLimiter::for('api-notifications', $perUser('api-notifications', 'notifications'));
        RateLimiter::for('api-geo', $perUser('api-geo', 'geo'));

        /*
         * Tell `TenantScope` when a queued job is running, so clinic-scoped
         * data read with no tenant context fails instead of returning every
         * clinic's rows. Cleared after the job, however it ends. See
         * docs/security/tenant-context.md.
         */
        Queue::before(fn () => $this->app->instance(TenantScope::IN_QUEUE_JOB, true));
        Queue::after(fn () => $this->app->forgetInstance(TenantScope::IN_QUEUE_JOB));
        Queue::exceptionOccurred(fn () => $this->app->forgetInstance(TenantScope::IN_QUEUE_JOB));

        // Clinical and financial record changes into the security trail.
        foreach (array_keys(ClinicalAuditObserver::SUBJECTS) as $auditedModel) {
            $auditedModel::observe(ClinicalAuditObserver::class);
        }

        foreach (array_keys(StaffIdentityAuditObserver::SUBJECTS) as $staffModel) {
            $staffModel::observe(StaffIdentityAuditObserver::class);
        }

        // Where a patient has been seen: the basis of branch-limited patient access.
        foreach (array_keys(PatientActivityObserver::SUBJECTS) as $activityModel) {
            $activityModel::observe(PatientActivityObserver::class);
        }

        // Committed clinic events into patient messages (and their WhatsApp).
        foreach ([Appointment::class, ClinicalEncounter::class, PatientTreatmentStage::class, PhysioSession::class, PatientBilling::class, PatientBillingPayment::class] as $messagedModel) {
            $messagedModel::observe(PatientMessageObserver::class);
        }
        // Patient-care automation: first doctor assigned, care advice after a procedure.
        ClinicalEncounter::observe(PatientCareObserver::class);
        PatientProcedure::observe(PatientCareObserver::class);
        // A payment fills the bill's payment plan, earliest instalment first, inside the payment's own transaction.
        Event::listen(PaymentRecorded::class, fn (PaymentRecorded $event) => app(BillInstalments::class)->allocate($event->payment));
        Event::listen(QueueItemTransitioned::class, function (QueueItemTransitioned $event) {
            match ($event->action) {
                'checked_in' => DB::afterCommit(fn () => app(PatientMessaging::class)->checkedIn($event->queueItem)),
                'call', 'recall' => DB::afterCommit(fn () => app(PatientMessaging::class)->calledIn($event->queueItem->fresh() ?? $event->queueItem)),
                default => null,
            };
        });

        /*
         * A clinic or a membership changing standing (active, inactive,
         * suspended) decides who can reach patient data, so every change goes
         * into the security trail, whichever screen or job made it.
         */
        Clinic::updated(function (Clinic $clinic): void {
            if ($clinic->wasChanged('status')) {
                app(SecurityAudit::class)->record('clinic.status_changed', $clinic, [
                    'from' => $clinic->getOriginal('status')?->value ?? $clinic->getOriginal('status'),
                    'to' => $clinic->status?->value ?? $clinic->status,
                ], ['clinic_id' => $clinic->id]);
            }
        });
        ClinicMembership::updated(function (ClinicMembership $membership): void {
            if ($membership->wasChanged('status')) {
                app(SecurityAudit::class)->record('membership.status_changed', $membership, [
                    'member_user_id' => $membership->user_id,
                    'from' => $membership->getOriginal('status')?->value ?? $membership->getOriginal('status'),
                    'to' => $membership->status?->value ?? $membership->status,
                ], ['clinic_id' => $membership->clinic_id]);
            }
        });

        Lead::observe(LeadObserver::class);
        Demo::observe(DemoObserver::class);
        Trial::observe(TrialObserver::class);
        CommercialDocument::observe(CommercialDocumentObserver::class);
        Payment::observe(PaymentObserver::class);
        Task::observe(TaskObserver::class);
        MarketingContact::observe(MarketingContactObserver::class);
        MarketingWhatsAppConversation::observe(MarketingWhatsAppConversationObserver::class);

        /*
         * Every customer account gets its Customer Success projection row the
         * moment it exists, so the list query can INNER JOIN that table. See
         * OrganizationObserver for the two measurements that made it matter.
         */
        Organization::observe(OrganizationObserver::class);

        // Auto-Index Models in Search Documents Index
        Lead::observe(SearchIndexObserver::class);
        Organization::observe(SearchIndexObserver::class);
        Clinic::observe(SearchIndexObserver::class);
        CommercialInvoice::observe(SearchIndexObserver::class);
        Task::observe(SearchIndexObserver::class);
        CommercialDocument::observe(SearchIndexObserver::class);
        CompanyEmployee::observe(SearchIndexObserver::class);
        User::observe(SearchIndexObserver::class);
    }
}
