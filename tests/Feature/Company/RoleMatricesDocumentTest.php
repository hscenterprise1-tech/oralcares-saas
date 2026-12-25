<?php

declare(strict_types=1);

use App\Models\CompanyEmployee;
use App\Models\CompanySupportSlaTarget;
use App\Models\CompanySupportTicket;
use App\Models\Organization;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\Services\Dashboard\RoleHome\HrHome;
use App\Services\Dashboard\RoleHome\OperationsHome;
use App\Services\Dashboard\RoleHome\SupportHome;
use App\Services\Dashboard\RoleHome\SystemAdminHome;
use App\Support\Company\CompanyRoleCatalogue;
use App\Support\Company\HomePeriod;
use App\Support\CrmScope;
use App\Support\Finance\ContractValueAccess;
use App\UserType;
use Carbon\CarbonImmutable;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/*
 * The role matrices (docs/audit/PHASE-4-ROLE-MATRICES.md) are built from the code, not typed: the catalogue, the
 * navigation registry, the scope classes and the role homes themselves. This test builds them and compares them with the
 * file. When a role's permissions, landing, navigation or home blocks change, the document is out of date and this test
 * fails until it is regenerated:
 *
 *   GENERATE_ROLE_DOCS=1 php artisan test tests/Feature/Company/RoleMatricesDocumentTest.php
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->provider = Organization::factory()->provider()->create();
});

const MATRIX_DOC = 'docs/audit/PHASE-4-ROLE-MATRICES.md';

/** Pages that are a module's own overview rather than a role home: what each shows, from the module matrix. */
const MATRIX_LANDINGS = [
    'company.dashboard' => 'Executive dashboard (the Command Center is its sibling under Admin): money cards, the needs-you queue, six-month chart, sales block, customers, team and support — each block only if the viewer holds its permission.',
    'company.crm.overview' => 'CRM overview: pipeline, conversion, targets, team; the manager-only sections are gated by `crm.overview.team`.',
    'company.crm.my-workspace' => 'My work: the person\'s own leads, follow-ups, demos, trials and quotations, narrowed by CRM scope.',
    'company.marketing.overview' => 'Marketing overview: campaigns, contacts, messages, compliance and what needs a reply.',
    'company.customer-success.overview' => 'Customers · Today: renewals, onboarding, customer health and what needs a call, narrowed by customer scope.',
    'company.finance.overview' => 'Finance overview: money in and out, MRR, ageing of receivables, commitments, payroll, collections, and this month\'s GST (invoices permission).',
    'company.finance.payments.index' => 'Payments: what is to collect and what was received, with the record-payment action.',
];

/** What each permission lets a person do, by area. Anything not listed here is reported as "other". */
const MATRIX_CAPABILITIES = [
    'Sales' => [
        'view-leads' => 'see leads', 'view-all-leads' => 'see every lead in the company', 'view-team-leads' => 'see their team\'s leads', 'create leads' => 'create leads',
        'edit own leads' => 'edit leads they own', 'convert leads' => 'convert a lead to a deal', 'assign-leads' => 'assign leads to other people', 'view-unassigned-pool' => 'see and claim leads nobody owns',
        'view-pipeline' => 'see the pipeline', 'view-demos' => 'see demos', 'view-trials' => 'see trials', 'manage-trials' => 'create and change trials', 'trials.provision' => 'provision a trial', 'approve-trial-extensions' => 'approve trial extensions',
        'view-quotations' => 'see quotations', 'manage-quotations' => 'create and change quotations', 'approve-discounts' => 'approve discounts', 'view-sales-targets' => 'see sales targets', 'manage-sales-targets' => 'set sales targets',
        'manage-sales-teams' => 'manage sales teams', 'view-contacts' => 'see contacts', 'view-tasks' => 'see tasks', 'view-crm-analytics' => 'see CRM analytics', 'manage-crm-settings' => 'change CRM settings', 'manage-lead-imports' => 'import leads', 'view-crm' => 'open the CRM', 'view-plans' => 'see plans and prices',
    ],
    'Customers' => [
        'view-organizations' => 'see customer accounts', 'view-all-customers' => 'see every customer account', 'manage-organizations' => 'create and change customer accounts', 'view-subscriptions' => 'see contracts', 'view-renewals' => 'see and work renewals',
        'view-usage' => 'see usage against limits', 'view-provisioning' => 'see provisioning', 'view-onboarding' => 'see onboarding',
    ],
    'Support' => ['view-support' => 'see the support desk', 'manage-support' => 'reply to, assign and resolve tickets', 'manage-support-targets' => 'set support response and resolution targets'],
    'Finance' => [
        'view-finance' => 'open Finance', 'view-revenue' => 'see revenue analytics', 'view-invoices' => 'see invoices and the GST report', 'view-payments' => 'see payments and what is owed', 'record-payment' => 'record a payment', 'manage-refunds' => 'give refunds and credit notes',
        'view-expenses' => 'see expenses', 'manage-expenses' => 'raise and change expenses', 'approve-expenses' => 'approve expenses', 'manage-packages' => 'change packages and prices',
    ],
    'People' => [
        'view-employees' => 'see employees', 'employees.view' => 'see employee profiles', 'manage-employees' => 'create and change employees, hiring and documents', 'employees.manage' => 'manage employee records', 'departments.manage' => 'manage departments', 'teams.manage' => 'manage teams',
        'view-attendance' => 'see everyone\'s attendance', 'manage-attendance' => 'mark and correct attendance', 'view-leave' => 'see everyone\'s leave', 'manage-leave' => 'enter and change leave', 'approve-leave' => 'decide leave',
        'view-payroll' => 'see payroll', 'manage-payroll' => 'prepare and pay payroll', 'approve-payroll' => 'approve payroll', 'view-incentives' => 'see incentives', 'manage-incentives' => 'manage incentives',
    ],
    'Marketing' => [
        'view-marketing' => 'open Marketing', 'view-campaigns' => 'see campaigns', 'view-templates' => 'see templates', 'view-ai-content' => 'use AI content', 'view-analytics' => 'see marketing analytics', 'manage-marketing-contacts' => 'manage marketing contacts',
        'send-marketing-campaigns' => 'send campaigns', 'manage-marketing-templates' => 'manage message templates', 'manage-marketing-compliance' => 'manage consent and opt-outs', 'manage-marketing-settings' => 'change marketing settings', 'emergency-marketing-killswitch' => 'freeze all outbound marketing',
    ],
    'Administration' => [
        'view executive dashboard' => 'open the executive dashboard', 'roles.manage' => 'manage roles and who holds them', 'manage-settings' => 'change company settings', 'view-audit-logs' => 'read the audit trail', 'view-integrations' => 'see integrations',
        'view-platform' => 'see platform health', 'manage-notifications' => 'manage notifications', 'view-notifications' => 'see notification operations', 'view-reports' => 'open Reports',
    ],
];

/** Things a role is told it may not do, whenever it lacks the permission that does them. */
const MATRIX_PROHIBITIONS = [
    'approve-expenses' => 'approve expenses', 'approve-payroll' => 'approve payroll', 'approve-leave' => 'decide leave', 'approve-discounts' => 'approve discounts', 'approve-trial-extensions' => 'approve trial extensions',
    'record-payment' => 'record payments', 'manage-refunds' => 'give refunds or credit notes', 'view-finance' => 'open Finance', 'view-payroll' => 'see payroll', 'view-employees' => 'see employee records',
    'manage-support' => 'reply to or resolve support tickets', 'send-marketing-campaigns' => 'send campaigns', 'roles.manage' => 'change roles', 'manage-settings' => 'change company settings', 'view-audit-logs' => 'read the audit trail',
    'view-all-customers' => 'see customers outside their own accounts', 'view-all-leads' => 'see leads outside their own scope', 'manage-organizations' => 'change customer accounts', 'manage-sales-targets' => 'set sales targets', 'view-platform' => 'see platform health',
];

function matrixUser(string $role): User
{
    setPermissionsTeamId(0);
    $user = User::factory()->create(['organization_id' => test()->provider->id, 'user_type' => UserType::CompanyUser, 'name' => $role.' (matrix)']);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);
    app(CompanyRoleService::class)->assign($user, Role::findByName($role, 'web'));
    setPermissionsTeamId(0);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

/** @return list<array{pillar: string, id: string, label: string, href: string, permission: ?string}> */
function matrixRegistry(): array
{
    $lines = file(__DIR__.'/../../../resources/js/ovs/layouts/sidebar-configs.ts', FILE_IGNORE_NEW_LINES);
    $items = [];
    $inRegistry = false;
    $pillar = null;

    foreach ($lines as $index => $line) {
        if (str_contains($line, 'export const COMPANY_MODULES')) {
            $inRegistry = true;

            continue;
        }

        if (! $inRegistry) {
            continue;
        }

        if ($line === '];') {
            break;
        }

        if (preg_match("/^    id: '([a-z-]+)',$/", $line) && preg_match("/^    label: '([^']+)'/", $lines[$index + 1] ?? '', $label)) {
            $pillar = $label[1];
        }

        if ($pillar && preg_match("/^\s+\{ id: '([^']+)',\s*label: '([^']+)',\s*href: '([^']+)'(.*)\},?\s*$/", $line, $item)) {
            $items[] = ['pillar' => $pillar, 'id' => $item[1], 'label' => $item[2], 'href' => $item[3], 'permission' => preg_match("/permission: '([^']+)'/", $item[4], $perm) ? $perm[1] : null];
        }
    }

    return $items;
}

function matrixList(array $values): string
{
    return $values === [] ? 'none' : implode(', ', $values);
}

function matrixHomeBlocks(User $user, string $route): ?array
{
    $home = match ($route) {
        'company.home.hr' => app(HrHome::class),
        'company.home.support' => app(SupportHome::class),
        'company.home.operations' => app(OperationsHome::class),
        'company.home.admin' => app(SystemAdminHome::class),
        default => null,
    };

    if ($home === null) {
        return null;
    }

    $payload = $home->build($user);
    $period = HomePeriod::fromQuery([], CarbonImmutable::parse('2026-12-24 11:00'));
    $flow = $home->flow($user, $period);
    $personal = $home->personal($user, $period);
    $team = $home->team($user, $period);

    return [
        'figures' => array_column($payload['stats'], 'label'),
        'worklists' => array_column($payload['panels'], 'title'),
        'notes' => array_column($payload['notes'], 'label'),
        'flow' => $flow ? array_column($flow['stats'], 'label') : [],
        'personal' => $personal ? array_column($personal['stats'], 'label') : [],
        'team' => $team ? $team['scope'] : null,
        'queues' => array_column($home->queues($user), 'title'),
    ];
}

/**
 * Which of the existing dashboards a role opens, and how that dashboard is narrowed for them.
 *
 * @return array<string, string>
 */
function matrixDashboards(User $user, array $matrix): array
{
    $opens = function (string $name) use ($user): bool {
        $route = Route::getRoutes()->getByName($name);

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:')) {
                [$ability, $arguments] = array_pad(explode(',', substr($middleware, 4), 2), 2, null);

                if (! ($arguments === null ? Gate::forUser($user)->allows($ability) : Gate::forUser($user)->allows($ability, $arguments))) {
                    return false;
                }
            }
        }

        return true;
    };
    $say = fn (bool $open, string $how = 'yes') => $open ? $how : '—';

    return [
        'Executive dashboard' => $say($opens('company.dashboard') && Gate::forUser($user)->allows('view executive dashboard')),
        'Command Center' => $say($opens('company.command-center.index'), 'yes, every block it may see'),
        'CRM overview' => $say($opens('company.crm.overview'), $matrix['leadScope'].'; contract value '.(str_starts_with($matrix['contractValue'], 'shown') ? 'shown' : 'masked')),
        'My Work' => $say($opens('company.crm.my-workspace'), 'own queue, approvals only where they hold the right'),
        'Customers · Today' => $say($opens('company.customer-success.overview'), $matrix['customerScope']),
        'Marketing overview' => $say($opens('company.marketing.overview')),
        'Finance overview' => $say($opens('company.finance.overview'), Gate::forUser($user)->allows('view-invoices') ? 'with the GST card' : 'without the GST card'),
        'Payments' => $say($opens('company.finance.payments.index')),
    ];
}

/** @return array<string, mixed> */
function matrixFor(string $role): array
{
    $user = matrixUser($role);
    $held = $user->getAllPermissions()->pluck('name')->sort()->values()->all();
    $can = fn (string $permission) => Gate::forUser($user)->allows($permission);
    $registry = matrixRegistry();
    $home = CompanyRoleCatalogue::roles()[$role]['home'];

    $level = CrmScope::level($user);
    $nav = collect($registry)->filter(fn (array $item) => $item['permission'] === null || $can($item['permission']))->groupBy('pillar')
        ->map(fn ($items) => $items->map(fn (array $item) => $item['label'])->values()->all())->all();

    $abilities = [];

    foreach (MATRIX_CAPABILITIES as $area => $map) {
        foreach ($map as $permission => $text) {
            if (in_array($permission, $held, true)) {
                $abilities[$area][] = $text;
            }
        }
    }

    $matrix = [
        'role' => $role,
        'description' => CompanyRoleCatalogue::roles()[$role]['description'],
        'permissions' => $held,
        'home' => $home,
        'homeLabel' => CompanyRoleCatalogue::homeLabel($home),
        'blocks' => matrixHomeBlocks($user, $home) ?? ['description' => MATRIX_LANDINGS[$home] ?? '—'],
        'dashboards' => [],
        'nav' => $nav,
        'abilities' => $abilities,
        'leadScope' => match ($level) {
            CrmScope::LEVEL_ALL => 'every lead (master admin)',
            CrmScope::LEVEL_ORGANIZATION => 'every lead in the company',
            CrmScope::LEVEL_TEAM => 'own leads and the leads of their team',
            default => 'only leads assigned to them',
        },
        'customerScope' => CrmScope::seesEveryCustomer($user) ? 'every customer account' : ($can('view-organizations') ? 'only accounts assigned to them' : 'no customer accounts'),
        'contractValue' => ContractValueAccess::canSee($user) ? 'shown (MRR, ARR, plan value)' : 'masked everywhere: list, sort, export and detail',
        'money' => matrixList(array_values(array_filter([
            $can('view-finance') ? 'Finance overview' : null, $can('view-revenue') ? 'revenue analytics' : null, $can('view-invoices') ? 'invoices and GST' : null, $can('view-payments') ? 'payments and receivables' : null,
            $can('view-expenses') ? 'expenses' : null, $can('view-payroll') ? 'payroll' : null, $can('view-incentives') ? 'incentives' : null,
        ]))),
        'people' => $can('view-employees') || $can('view-attendance') || $can('view-leave')
            ? 'all employees (module read permission)' : 'themselves and, if they manage anyone, their direct reports',
        'approvals' => array_values(array_filter(['approve-expenses', 'approve-payroll', 'approve-leave', 'approve-discounts', 'approve-trial-extensions'], fn (string $p) => in_array($p, $held, true))),
        'reports' => matrixList(array_values(array_filter([
            $can('view-reports') ? 'Reports (each section also needs its module permission; exports are masked the same way)' : null,
            $can('view-invoices') ? 'GST report and CSV export' : null, $can('view-finance') ? 'finance exports' : null, $can('view-marketing') ? 'marketing analytics' : null,
        ]))),
        'settings' => matrixList(array_values(array_filter([
            $can('manage-settings') ? 'company settings' : null, $can('roles.manage') ? 'roles and access' : null, $can('manage-crm-settings') ? 'CRM settings' : null, $can('manage-marketing-settings') ? 'marketing settings' : null,
            $can('manage-notifications') ? 'notifications' : null, $can('manage-packages') ? 'packages and prices' : null, $can('manage-support-targets') ? 'support targets' : null,
        ]))),
        'prohibited' => array_values(array_map(fn (string $permission) => MATRIX_PROHIBITIONS[$permission], array_filter(array_keys(MATRIX_PROHIBITIONS), fn (string $permission) => ! in_array($permission, $held, true)))),
    ];
    $matrix['dashboards'] = matrixDashboards($user, $matrix);

    return $matrix;
}

/** The smallest set of rows that makes every block of every home appear, so the document lists what a role CAN see, not what an empty database happens to show. */
function matrixFixtures(): void
{
    PayrollPeriod::query()->create(['code' => '2026-11', 'label' => 'November 2026', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'status' => 'pending_approval', 'total_gross' => 1000, 'total_deductions' => 100, 'total_net' => 900, 'entry_count' => 1]);
    CompanySupportSlaTarget::query()->create(['priority' => 'normal', 'first_response_minutes' => 60, 'resolution_minutes' => 480]);
    CompanySupportTicket::create(['reference' => 'TKT-M1', 'subject' => 'Matrix', 'status' => 'resolved', 'priority' => 'normal', 'reporter_name' => 'R', 'category' => 'access', 'first_responded_at' => now()->addMinutes(5)]);
}

function matrixRender(): string
{
    matrixFixtures();
    $roles = array_keys(CompanyRoleCatalogue::roles());
    $snapshot = json_decode(file_get_contents(__DIR__.'/../../Fixtures/CompanyRoles/dev_roles_snapshot_2026-12-24.json'), true);
    $matrix = collect($roles)->mapWithKeys(fn (string $role) => [$role => matrixFor($role)]);
    $o = [];
    $o[] = '# Company Portal — role matrices (Phase 4)';
    $o[] = '';
    $o[] = '**Generated from the code by `tests/Feature/Company/RoleMatricesDocumentTest.php`; do not edit by hand.** It reads the role catalogue, the navigation registry, the CRM, customer and contract-value scope classes and the role homes themselves, and the test fails when this file no longer matches them. Regenerate with `GENERATE_ROLE_DOCS=1 php artisan test tests/Feature/Company/RoleMatricesDocumentTest.php`.';
    $o[] = '';
    $o[] = 'What it does not decide: it records what each role is *given today*. It grants nothing, and the Master Admin (a user type, not a role) keeps unconditional Company access.';
    $o[] = '';
    $o[] = '## 1. The 31 roles in the database, reconciled';
    $o[] = '';
    $o[] = '| Group | Count | Roles | State |';
    $o[] = '|---|---|---|---|';
    $o[] = '| Company role catalogue | 18 | '.implode(', ', $roles).' | Current; each is given a home, a menu and a scope below |';
    $o[] = '| Retired legacy names | 9 | '.implode(', ', array_keys($snapshot['retired'])).' | Kept for records that hold them. Four hold **no permission** (Developer, Finance, HR, Marketing); four are aliases that hold the same six `manage_*`/`view_crm` permissions (CRM, Operations, Sales, Support); Sales Representative holds 14. **Nothing was granted to any of them**; they are not offered when creating a user |';
    $o[] = '| Clinic-side roles | 4 | '.implode(', ', array_keys($snapshot['clinic'])).' | Belong to the Clinic Portal. A Company login holding one opens no Company module (probe, below) |';
    $o[] = '';
    $o[] = 'The permission sets of the retired and clinic-side roles are the development database\'s (a SELECT of 24 December 2026, `tests/Fixtures/CompanyRoles/dev_roles_snapshot_2026-12-24.json`). The catalogue roles in that database equal the code catalogue exactly, except that the code gives **CRM Manager** `view-organizations` and the database has not been synchronised yet (a pending catalogue sync, not run).';
    $o[] = '';
    $o[] = '## 2. Role → landing page and dashboard blocks';
    $o[] = '';
    $o[] = '| Role | Lands on | What the page holds for this role |';
    $o[] = '|---|---|---|';

    foreach ($matrix as $role => $m) {
        $blocks = isset($m['blocks']['description'])
            ? $m['blocks']['description']
            : 'Right now: '.matrixList($m['blocks']['figures']).'. Worklists: '.matrixList($m['blocks']['worklists']).'. In the period: '.matrixList($m['blocks']['flow']).'. Your work: '.matrixList($m['blocks']['personal']).'. Team table: '.($m['blocks']['team'] ?? 'none (this role manages nobody here)').'. Waiting on you: '.matrixList($m['blocks']['queues']).'. Notifications: own, with unread count.'.($m['blocks']['notes'] ? ' Said plainly as not available: '.matrixList($m['blocks']['notes']).'.' : '');
        $o[] = "| **{$role}** | {$m['homeLabel']} (`{$m['home']}`) | {$blocks} |";
    }

    $o[] = '';
    $o[] = 'Each block on a role home is built on the server only when the viewer holds that block\'s permission; a block they may not see is not in the payload. The same holds for the module overviews, whose gating is in the module matrix.';
    $o[] = '';
    $o[] = '### 2a. The existing dashboards, by designation';
    $o[] = '';
    $dashboards = array_keys($matrix->first()['dashboards']);
    $o[] = '| Role | '.implode(' | ', $dashboards).' |';
    $o[] = '|---|'.str_repeat('---|', count($dashboards));

    foreach ($matrix as $role => $m) {
        $o[] = "| **{$role}** | ".implode(' | ', $m['dashboards']).' |';
    }

    $o[] = '';
    $o[] = 'Every cell is computed from the gate on the route and the scope classes, for a real user holding only that role. A dash means the page answers 403 (the executive dashboard answers by sending the person to their own home).';
    $o[] = '';
    $o[] = '## 3. Role → navigation (what the menu offers)';
    $o[] = '';
    $o[] = '| Role | Menu, by pillar |';
    $o[] = '|---|---|';

    foreach ($matrix as $role => $m) {
        $o[] = "| **{$role}** | ".implode(' · ', array_map(fn (string $pillar) => "**{$pillar}**: ".implode(', ', $m['nav'][$pillar]), array_keys($m['nav']))).' |';
    }

    $o[] = '';
    $o[] = 'The menu is filtered by the same permissions the routes enforce, and a probe (`RoleRouteProbeTest`) asks for every page of the portal for every role over HTTP, so an entry that the route refuses cannot hide behind a hidden link.';
    $o[] = '';
    $o[] = '## 4. Role → data scope';
    $o[] = '';
    $o[] = '| Role | Leads and deals | Customer accounts | Contract value | Money figures | People data |';
    $o[] = '|---|---|---|---|---|---|';

    foreach ($matrix as $role => $m) {
        $o[] = "| **{$role}** | {$m['leadScope']} | {$m['customerScope']} | {$m['contractValue']} | {$m['money']} | {$m['people']} |";
    }

    $o[] = '';
    $o[] = '## 5. Approval authority';
    $o[] = '';
    $o[] = '| Role | May approve | Limit |';
    $o[] = '|---|---|---|';

    foreach ($matrix as $role => $m) {
        $o[] = "| **{$role}** | ".matrixList($m['approvals']).' | '.($m['approvals'] === [] ? '—' : 'No amount limit is stored: the permission is the whole authority (decision D-F4/D-F6)').' |';
    }

    $o[] = '';
    $o[] = 'Separation of duties that holds for everyone, the Master Admin included: a payroll run is approved by someone other than its preparer; an expense is not approved by the person who raised it. Discount, refund and expense *limits* per role are not data today, so none can be enforced; the table and the screen for them are a Phase 7/9 deliverable that needs a migration and your approval.';
    $o[] = '';
    $o[] = '## 6. Role → permissions held';
    $o[] = '';

    foreach ($matrix as $role => $m) {
        $o[] = "- **{$role}** (".count($m['permissions']).'): `'.implode('`, `', $m['permissions']).'`';
    }

    $o[] = '';
    $o[] = '## 7. Role-by-role responsibilities';

    foreach ($matrix as $role => $m) {
        $o[] = '';
        $o[] = "### {$role}";
        $o[] = '';
        $o[] = "*{$m['description']}*";
        $o[] = '';
        $o[] = "- **Landing:** {$m['homeLabel']} (`{$m['home']}`).";
        $o[] = '- **Records visible:** leads and deals — '.$m['leadScope'].'; customers — '.$m['customerScope'].'; contract value — '.$m['contractValue'].'; people — '.$m['people'].'.';

        foreach ($m['abilities'] as $area => $list) {
            $o[] = "- **{$area}:** can ".implode('; ', $list).'.';
        }

        $o[] = '- **Create, edit, delete and assign:** through the `manage-*`, `create` and `assign` permissions above, and only for records inside the scope above. A financial record is never edited or deleted by anyone: it is voided or corrected by a new row.';
        $o[] = '- **Approvals:** '.($m['approvals'] === [] ? 'none' : implode(', ', $m['approvals'])).'.';
        $o[] = '- **Financial visibility:** '.$m['money'].'.';
        $o[] = '- **Reports and exports:** '.$m['reports'].'.';
        $o[] = '- **Settings:** '.$m['settings'].'.';
        $o[] = '- **Prohibited (lacks the permission):** '.matrixList($m['prohibited']).'.';
    }

    $o[] = '';

    return implode("\n", $o);
}

it('keeps the role matrices document equal to what the code gives each role', function () {
    $fresh = matrixRender();
    $path = base_path(MATRIX_DOC);

    if (getenv('GENERATE_ROLE_DOCS') === '1') {
        file_put_contents($path, $fresh);
    }

    expect(file_exists($path))->toBeTrue()
        ->and(file_get_contents($path))->toBe($fresh);
});
