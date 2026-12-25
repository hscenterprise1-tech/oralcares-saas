<?php

namespace App\Support;

use App\Services\ClinicContext;
use App\Support\ClinicAccess\ClinicAccess;
use App\Support\Specialty\SpecialtyRegistry;

/**
 * The one definition of the Clinic Portal's navigation: the sidebar's
 * destinations, grouped into the approved Main and Additional sections, and
 * the clinic administration entries the account menu offers.
 *
 * Each entry declares what it needs in `ClinicAccess`'s terms (permission,
 * plan module, workspace — itself derived from permissions — branch) and
 * `for()` keeps only those this user may use right now. Nothing is shown
 * because a role "usually" has it: a receptionist granted billing
 * permissions sees Billing, one without does not. Each area has exactly one
 * entry, so combined roles never duplicate an item. React renders this list
 * and declares no destination of its own.
 *
 * New Case and Repeat Case are not destinations: they are the Dashboard's
 * quick actions and open the canonical intake (`INTAKE`, shared to the
 * portal as `clinic.intake`). `available` says whether a destination's new
 * frontend exists yet (`ClinicFrontend`); one that does not is shown as
 * coming soon rather than linked to a placeholder. An entry without a route
 * has no backend yet and is never available.
 *
 * Hiding is presentation; every route still protects itself.
 */
class ClinicNavigation
{
    /** Who may open the Appointment Calendar: the same rule its route enforces. */
    public const CALENDAR = ['permissions' => ['appointment.view'], 'module' => 'appointments', 'route' => 'clinic.appointments.index'];

    /** Who may start New Case / Repeat Case: the front office, at the branch being worked (the intake's own rule). */
    public const INTAKE = ['workspace' => ['front_desk'], 'module' => 'patients', 'branch' => 'active', 'route' => 'clinic.reception.intake'];

    /** Who handles the clinic's money: the front desk, billing staff and whoever runs the clinic (the billing route's rule). */
    public const BILLING = ['permissions' => ['billing.view'], 'module' => 'billing', 'workspace' => ['command_center', 'front_desk', 'billing']];

    /** Sections, in order: `main` and `additional` are the sidebar's; `admin` is the account menu's. */
    public const SECTIONS = [
        'main' => 'Main',
        'manage' => 'Manage',
        // Pages that live as tabs inside another destination (Queue, Visits and Follow-ups under Patients): searchable, never in the sidebar.
        'group' => 'Inside a destination',
        // Reached from the top bar: the bell and Support.
        'util' => 'Top bar',
        'admin' => 'Clinic administration',
    ];

    /**
     * The owner's sidebar: whoever runs the clinic (Command Center) sees the destinations grouped by what the owner is
     * responsible for, in this order. A destination not listed is not in the sidebar (it is a tab, a top-bar item or
     * the account menu's). Everyone else keeps the plain Main / Manage list, exactly as before.
     * key => [group, label in the sidebar, position inside the group].
     *
     * @var array<string, array{0: string, 1: string, 2: int}>
     */
    public const OWNER_SIDEBAR = [
        'dashboard' => ['overview', 'Dashboard', 10],
        'appointments' => ['overview', 'Calendar', 20],
        'patients' => ['operations', 'Patients', 10],
        'front_desk' => ['operations', 'Reception', 20],
        'visits' => ['operations', 'Visits', 30],
        'treatment_plans' => ['operations', 'Treatment Plans', 40],
        'lab' => ['operations', 'Lab & Investigations', 50],
        'imaging' => ['operations', 'X-Ray & Imaging', 60],
        'inventory' => ['operations', 'Inventory', 70],
        'follow_ups' => ['operations', 'Follow-ups', 80],
        'billing' => ['finance', 'Billing & Payments', 10],
        'expenses' => ['finance', 'Expenses', 20],
        'payroll' => ['finance', 'Payroll', 30],
        'staff' => ['team', 'Staff & Doctors', 10],
        'attendance' => ['team', 'Attendance & Shifts', 20],
        'roles' => ['team', 'Roles & Permissions', 30],
        'reports' => ['management', 'Reports & Analytics', 10],
        'branches' => ['management', 'Branches & Rooms', 20],
        'messages' => ['management', 'Communications', 30],
        'approvals' => ['management', 'Approvals', 40],
        'tasks' => ['management', 'Tasks', 50],
        'settings' => ['configuration', 'Clinic Settings', 10],
        'services' => ['configuration', 'Services & Prices', 20],
        'documents' => ['configuration', 'Documents', 30],
        'activity' => ['configuration', 'Activity Log', 40],
        'subscription' => ['configuration', 'My Plan & Usage', 50],
    ];

    /** The practitioner's own names for the shared pages, in their sidebar only. */
    public const DOCTOR_SIDEBAR_LABELS = ['dashboard' => 'Dashboard', 'today' => 'My day', 'appointments' => 'My schedule', 'patients' => 'My patients', 'front_desk' => 'Patient queue'];

    /** The pages the practitioner's "Clinical work" group holds. */
    public const DOCTOR_CLINICAL_WORK = ['treatment_plans', 'lab', 'imaging', 'follow_ups', 'investigations'];

    /** Pages a practitioner may still open and search for, but that are not their work: left out of their sidebar and phone dock. */
    public const DOCTOR_NOT_IN_SIDEBAR = ['inventory'];

    /**
     * The dentist's whole menu, in order: key => label. Lab work and prescriptions have no entry of their own — both
     * belong to the patient and the visit, and lab cases still open are listed on the dashboard. Everything else the
     * member may open stays reachable (dashboard links, tabs, search, the account menu). The money pages are listed
     * only when the owner has given them to this dentist: a doctor's role holds none of their permissions.
     *
     * @var array<string, string>
     */
    public const DENTIST_SIDEBAR = [
        'dashboard' => 'Dashboard',
        'today' => 'My Day',
        'patients' => 'My Patients',
        'my_queue' => 'My Queue',
        'treatment_plans' => 'Treatment Plans',
        'follow_ups' => 'Follow-ups',
        'billing' => 'Billing',
        'expenses' => 'Expenses',
        'payroll' => 'Payroll',
        'reports' => 'My Reports',
    ];

    /** Owner-sidebar pages that are a tab of another destination: the sidebar item to light up when they are open. */
    public const OWNER_SIDEBAR_PARENT = ['investigations' => 'lab', 'leave' => 'attendance'];

    /** The owner sidebar's groups: key => heading, in the order shown. */
    public const OWNER_SIDEBAR_GROUPS = [
        'overview' => 'Overview',
        'operations' => 'Clinic Operations',
        'finance' => 'Finance',
        'team' => 'Team',
        'management' => 'Management',
        'configuration' => 'Configuration',
    ];

    /**
     * @var list<array{key: string, label: string, icon: string, section: string, order: int, route: string|null, query?: array<string, string>, requires?: array<string, mixed>, keywords?: list<string>}>
     */
    public const DOMAINS = [
        [
            'key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'dashboard', 'section' => 'main', 'order' => 10,
            'route' => 'clinic.dashboard',
            'keywords' => ['home', 'overview', 'command center', 'today'],
        ],
        [
            // The dentist's patients for today, by where each stands (`for()` drops it for anyone else).
            // A practitioner's working page: their patients of the day, where consultations start.
            'key' => 'today', 'label' => 'My Day', 'icon' => 'doctor', 'section' => 'main', 'order' => 15,
            'route' => 'clinic.consultations.index', 'requires' => ['workspace' => ['today'], 'permissions' => ['clinical.view'], 'module' => 'patients'],
            'keywords' => ['my day', 'consultation', 'my patients'],
        ],
        [
            'key' => 'my_queue', 'label' => 'My Queue', 'icon' => 'waiting', 'section' => 'main', 'order' => 35,
            'route' => 'clinic.consultations.queue', 'requires' => ['workspace' => ['today'], 'permissions' => ['clinical.view'], 'module' => 'patients'],
            'keywords' => ['my queue', 'waiting', 'in consultation', 'completed', 'no show'],
        ],
        [
            'key' => 'appointments', 'label' => 'Calendar', 'icon' => 'appointments', 'section' => 'main', 'order' => 20,
            'route' => 'clinic.appointments.index', 'requires' => self::CALENDAR,
            'keywords' => ['appointments', 'calendar', 'schedule', 'booking'],
        ],
        [
            'key' => 'patients', 'label' => 'Patients', 'icon' => 'patients', 'section' => 'main', 'order' => 30, 'group' => 'patients', 'tab' => 'Directory',
            'route' => 'clinic.patients.index',
            'requires' => ['permissions' => ['patient.view'], 'module' => 'patients'],
            'keywords' => ['directory', 'records', 'cases'],
        ],
        [
            // The front office's one queue destination (the Reception control center).
            'key' => 'front_desk', 'label' => 'Reception', 'icon' => 'waiting', 'section' => 'group', 'order' => 40, 'group' => 'patients',
            'route' => 'clinic.reception', 'requires' => ['workspace' => ['front_desk'], 'module' => 'patients'],
            'keywords' => ['reception', 'front desk', 'waiting', 'check in'],
        ],
        [
            'key' => 'billing', 'label' => 'Billing', 'icon' => 'billing', 'section' => 'main', 'order' => 50,
            'route' => 'clinic.billing.index', 'requires' => self::BILLING,
            'keywords' => ['invoices', 'payments', 'collections', 'receipts'],
        ],
        [
            'key' => 'reports', 'label' => 'Reports', 'icon' => 'reports', 'section' => 'main', 'order' => 60,
            'route' => 'clinic.reports.index',
            'requires' => ['permissions' => ['reports.view'], 'workspace' => ['command_center']],
            'keywords' => ['analytics', 'insights'],
        ],
        [
            // A practitioner's own staff record, read-only. Only in the practitioner's sidebar (`for()` drops it for anyone else).
            'key' => 'profile', 'label' => 'My profile', 'icon' => 'profile', 'section' => 'main', 'order' => 62,
            'route' => 'clinic.my-profile.show', 'requires' => ['workspace' => ['today']],
            'keywords' => ['my details', 'registration', 'qualifications', 'my hours', 'my schedule hours', 'account'],
        ],
        [
            // Every visit at the branch, newest first (`visit.view`).
            'key' => 'visits', 'label' => 'Visits', 'icon' => 'visits', 'section' => 'group', 'order' => 65, 'group' => 'patients',
            'route' => 'clinic.visits.index', 'requires' => ['permissions' => ['visit.view'], 'module' => 'patients'],
            'keywords' => ['visit log', 'history', 'attended', 'check in'],
        ],
        [
            // Stock on hand at the branch: low and expiring items, deliveries, use and corrections (plan capability `inventory`).
            'key' => 'inventory', 'label' => 'Stock', 'icon' => 'inventory', 'section' => 'main', 'order' => 55,
            'route' => 'clinic.inventory.index', 'requires' => ['permissions' => ['inventory.view'], 'capabilities' => ['inventory'], 'module' => 'inventory'],
            'keywords' => ['stock', 'supplies', 'materials', 'low stock', 'expiry', 'consumables'],
        ],
        [
            // The follow-up worklist, on its route's own rule (`Patient360Access::canManageFollowUps`, patients module).
            'key' => 'follow_ups', 'label' => 'Follow-ups', 'icon' => 'follow-ups', 'section' => 'group', 'order' => 70, 'group' => 'patients',
            'route' => 'clinic.follow-ups.index',
            'requires' => ['permissions' => ['clinical.edit', 'appointment.create'], 'module' => 'patients'],
            'keywords' => ['recall', 'reminders', 'due'],
        ],
        [
            // Every case with a dental lab: to send, at the lab, arrived, done (`LabController`).
            'key' => 'lab', 'label' => 'Lab work', 'icon' => 'lab', 'section' => 'group', 'order' => 75, 'group' => 'patients',
            'route' => 'clinic.lab.index', 'requires' => ['permissions' => ['clinical.view', 'queue.manage'], 'extensions' => ['odontogram'], 'module' => 'patients'],
            'keywords' => ['crown', 'bridge', 'denture', 'aligner', 'dental lab', 'x-ray', 'tests'],
        ],
        [
            // Every dental treatment plan, by where it stands (`TreatmentPlanListController`).
            'key' => 'treatment_plans', 'label' => 'Treatment plans', 'icon' => 'treatment-plans', 'section' => 'group', 'order' => 76, 'group' => 'patients',
            'route' => 'clinic.treatment-plans.index', 'requires' => ['permissions' => ['clinical.view', 'billing.view'], 'extensions' => ['odontogram'], 'module' => 'patients'],
            'keywords' => ['plan', 'estimate', 'accepted', 'pending treatment'],
        ],
        [
            // The clinic's own X-ray, lab and dental lab work lists (`DepartmentWorkController`).
            'key' => 'department_work', 'label' => 'Department work', 'icon' => 'orders', 'section' => 'group', 'order' => 78, 'group' => 'patients',
            'route' => 'clinic.department-work.index', 'requires' => ['permissions' => ['imaging.manage', 'diagnostics.manage', 'dental_lab.manage'], 'module' => 'patients'],
            'keywords' => ['x-ray', 'lab', 'dental lab', 'department', 'work list'],
        ],
        [
            // Every X-ray and tooth photo (plan capability `xray`).
            'key' => 'imaging', 'label' => 'X-rays', 'icon' => 'imaging', 'section' => 'group', 'order' => 77, 'group' => 'patients',
            'route' => 'clinic.imaging.index', 'requires' => ['permissions' => ['clinical.view', 'imaging.manage'], 'capabilities' => ['xray'], 'module' => 'patients'],
            'keywords' => ['xray', 'x-ray', 'opg', 'imaging', 'photo', 'radiograph'],
        ],
        [
            // Every message to a patient: sent, waiting, not sent (`MessageCentreController`).
            'key' => 'messages', 'label' => 'Messages', 'icon' => 'messages', 'section' => 'group', 'order' => 78, 'group' => 'patients',
            'route' => 'clinic.messages.index', 'requires' => ['permissions' => ['patient.view'], 'workspace' => ['command_center', 'front_desk'], 'module' => 'patients'],
            'keywords' => ['whatsapp', 'sms', 'reminder', 'failed', 'sent'],
        ],
        [
            // Every member's own notifications at this clinic; the top bar's bell reads the same feed.
            'key' => 'notifications', 'label' => 'Notifications', 'icon' => 'notifications', 'section' => 'util', 'order' => 80,
            'route' => 'clinic.notifications.index',
            'keywords' => ['alerts', 'messages', 'inbox', 'updates'],
        ],
        [
            // The clinic's requests to OralCares support (`ClinicSupportController`): every member may ask.
            'key' => 'support', 'label' => 'Support', 'icon' => 'support', 'section' => 'util', 'order' => 90,
            'route' => 'clinic.support.index',
            'keywords' => ['help', 'ticket', 'contact', 'issue', 'problem'],
        ],
        [
            // Spending the clinic records and approves. A tab of Billing for whoever opens it from there; the owner's sidebar lists it too.
            'key' => 'expenses', 'label' => 'Expenses', 'icon' => 'expenses', 'section' => 'group', 'order' => 52,
            'route' => 'clinic.expenses.index', 'requires' => ['permissions' => ['expense.view']],
            'keywords' => ['spending', 'rent', 'supplies', 'bills paid'],
        ],
        [
            // The investigations worklist: a tab beside Lab work, for whoever runs the clinic.
            'key' => 'investigations', 'label' => 'Investigations', 'icon' => 'orders', 'section' => 'group', 'order' => 76, 'group' => 'patients', 'tab' => 'Investigations',
            'route' => 'clinic.orders.index', 'requires' => ['permissions' => ['clinical.view'], 'workspace' => ['command_center'], 'module' => 'patients'],
            'keywords' => ['tests', 'orders', 'results', 'blood', 'investigation'],
        ],
        [
            // Owner-approved deletions; the audience that decides or answers them.
            'key' => 'approvals', 'label' => 'Approvals', 'icon' => 'shield', 'section' => 'manage', 'order' => 100,
            'route' => 'clinic.approvals.index', 'requires' => ['workspace' => ['command_center']],
            'keywords' => ['deletion requests', 'void', 'merge'],
        ],
        [
            'key' => 'staff', 'label' => 'Team', 'icon' => 'staff', 'section' => 'manage', 'order' => 110, 'group' => 'team', 'tab' => 'Staff',
            'route' => 'admin.employees.index', 'requires' => ['permissions' => ['staff.manage']],
            'keywords' => ['team', 'employees', 'doctors', 'invitations', 'shifts'],
        ],
        [
            // Check-in and check-out for everyone; the team's days and duty hours for whoever manages them.
            'key' => 'attendance', 'label' => 'Attendance', 'icon' => 'attendance', 'section' => 'admin', 'order' => 114, 'group' => 'team',
            'route' => 'clinic.attendance.index', 'requires' => ['permissions' => ['leave.request', 'leave.approve', 'staff.manage']],
            'keywords' => ['present', 'absent', 'check in', 'check out', 'duty', 'roster', 'shift', 'late'],
        ],
        [
            // Work given to staff. Every member has their own list.
            'key' => 'tasks', 'label' => 'Tasks', 'icon' => 'tasks', 'section' => 'admin', 'order' => 116, 'group' => 'team',
            'route' => 'clinic.tasks.index',
            'keywords' => ['to do', 'todo', 'assign', 'pending work'],
        ],
        [
            // Time off: staff ask for their own, whoever approves decides.
            'key' => 'leave', 'label' => 'Leave', 'icon' => 'leave', 'section' => 'admin', 'order' => 115, 'group' => 'team',
            'route' => 'clinic.leave.index', 'requires' => ['permissions' => ['leave.request', 'leave.approve']],
            'keywords' => ['time off', 'holiday', 'absence', 'sick', 'casual'],
        ],
        [
            // Salaries, monthly pay, advances and payslips (`payroll.view`).
            'key' => 'payroll', 'label' => 'Payroll', 'icon' => 'wallet', 'section' => 'admin', 'order' => 118, 'group' => 'team',
            'route' => 'clinic.payroll.index', 'requires' => ['permissions' => ['payroll.view']],
            'keywords' => ['salary', 'payslip', 'pay', 'advance', 'wages'],
        ],
        [
            // What each role may do at this clinic. Only the primary owner (the page checks).
            'key' => 'roles', 'label' => 'Roles & permissions', 'icon' => 'roles', 'section' => 'admin', 'order' => 112, 'group' => 'team', 'tab' => 'Roles',
            'route' => 'admin.roles.index', 'requires' => ['permissions' => ['specialty.configure']],
            'keywords' => ['permissions', 'access', 'role', 'who can', 'rights'],
        ],
        [
            // The clinic's own papers; staff see the ones shared with them.
            'key' => 'documents', 'label' => 'Documents', 'icon' => 'documents', 'section' => 'admin', 'order' => 119, 'group' => 'team',
            'route' => 'clinic.documents.index',
            'keywords' => ['files', 'licence', 'registration', 'agreement', 'certificate', 'forms'],
        ],
        [
            // Who did what and when. Only the primary owner (the page checks).
            'key' => 'activity', 'label' => 'Activity log', 'icon' => 'activity', 'section' => 'admin', 'order' => 135,
            'route' => 'clinic.activity.index', 'requires' => ['permissions' => ['specialty.configure']],
            'keywords' => ['audit', 'history', 'who changed', 'log'],
        ],
        [
            // The clinic's plan with OralCares: logins, branches, renewal. Only the primary owner.
            'key' => 'subscription', 'label' => 'My plan', 'icon' => 'plan', 'section' => 'admin', 'order' => 136,
            'route' => 'clinic.subscription.index', 'requires' => ['permissions' => ['specialty.configure']],
            'keywords' => ['subscription', 'renewal', 'seats', 'logins', 'upgrade'],
        ],
        [
            'key' => 'branches', 'label' => 'Branches', 'icon' => 'branches', 'section' => 'manage', 'order' => 120,
            'route' => 'admin.branches.index', 'requires' => ['permissions' => ['branch.manage']],
            'keywords' => ['locations', 'rooms'],
        ],
        [
            // The clinic's services and treatments: the owner switches on what the clinic offers and prices it.
            'key' => 'services', 'label' => 'Services', 'icon' => 'services', 'section' => 'manage', 'order' => 125,
            'route' => 'admin.catalog.index', 'requires' => ['permissions' => ['catalog.manage']],
            'keywords' => ['treatments', 'procedures', 'prices', 'price list', 'rate list', 'catalogue', 'rct', 'implant', 'braces'],
        ],
        [
            // Settings opens on General (name and logo, front desk, case numbers); the other settings pages are tabs beside it.
            'key' => 'settings', 'label' => 'Settings', 'icon' => 'settings', 'section' => 'manage', 'order' => 130,
            'route' => 'admin.settings.index', 'requires' => ['permissions' => ['settings.manage']],
            'keywords' => ['preferences', 'configuration', 'patient form', 'registration fields', 'address', 'allergies', 'visit reasons', 'template'],
        ],
    ];

    /**
     * The entries this user may use, in order, with their href, section and
     * whether their frontend exists yet.
     *
     * @param  array<string, string>  $routeParameters  e.g. the `{clinic}` host parameter in domain mode
     * @param  list<array<string, mixed>>|null  $domains  defaults to `DOMAINS`
     * @return list<array{key: string, label: string, icon: string, href: string|null, section: string, section_label: string, action: null, available: bool, keywords: list<string>, children: list<array<string, mixed>>}>
     */
    public static function for(ClinicAccess $access, array $routeParameters = [], ?array $domains = null): array
    {
        $domains ??= self::DOMAINS;
        usort($domains, fn (array $a, array $b) => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));

        // Everyone's Dashboard is `clinic.dashboard`, which shows the dashboard of their job (`DashboardAccess`);
        // the desk's queue and a practitioner's day are pages of their own beside it.
        $receptionHome = ClinicWorkspaces::receptionHome($access);
        $commandCenter = ClinicWorkspaces::commandCenter($access);
        $doctorHome = ClinicWorkspaces::doctorHome($access);
        $dentist = $doctorHome && ! $commandCenter && self::dentalPractitioner($access);
        // Nurses and dental assistants: their Dashboard is the branch's patients today. Lab technicians: Lab work.
        $supportHome = ClinicWorkspaces::supportHome($access);
        $labHome = ClinicWorkspaces::labHome($access);
        // Billing staff and accountants: their home is Billing.
        $billingDesk = ! $commandCenter && ! $receptionHome && ! $doctorHome && $access->primaryWorkspace() === 'billing';

        $resolved = [];
        foreach ($domains as $domain) {
            // The front office works the queue all day: it is in their sidebar, beside the Dashboard.
            if ($receptionHome && $domain['key'] === 'front_desk') {
                $domain = ['section' => 'main', 'order' => 15] + $domain;
            }
            // The department's work list is the main page of whoever does that work, beside their Dashboard.
            if ($domain['key'] === 'department_work' && ! $commandCenter) {
                $domain = ['section' => 'main', 'order' => 15] + $domain;
            }
            // My Queue is the dentist's own; the dentist has no separate Lab page (cases live on the patient and visit).
            if (($domain['key'] === 'my_queue' && ! $dentist) || ($domain['key'] === 'lab' && $dentist)) {
                continue;
            }
            // "My profile" is the practitioner's own sidebar entry; the owner keeps the Staff page for everyone's.
            if ($domain['key'] === 'profile' && (! $doctorHome || $commandCenter)) {
                continue;
            }
            // A practitioner without the clinic's reports gets their own: their work, scoped to them (`ClinicReports::scopedPractitioner`).
            if ($doctorHome && ! $commandCenter && $domain['key'] === 'reports') {
                $domain = ['label' => 'My reports', 'requires' => ['workspace' => ['today']], 'keywords' => [...($domain['keywords'] ?? []), 'my work', 'my patients', 'my treatments']] + $domain;
            }
            if ($supportHome && $domain['key'] === 'today') {
                $domain = ['requires' => ['permissions_all' => ['clinical.view', 'queue.manage'], 'module' => 'patients']] + $domain;
            }
            if ($labHome && $domain['key'] === 'lab') {
                $domain = ['section' => 'main'] + $domain;
            }
            // The books are read from the money reports (`ClinicReports::seesMoneyReports`).
            if ($billingDesk && $domain['key'] === 'reports') {
                $domain = ['requires' => ['permissions_all' => ['reports.view', 'reports.financial', 'billing.view'], 'workspace' => ['billing']]] + $domain;
            }
            // Whoever runs the clinic reaches their own patients through the Doctor dashboard.
            if ($domain['key'] === 'today' && $commandCenter) {
                continue;
            }
            // No dashboard entry for someone with nothing to see on one (`ClinicWorkspaces::home`).
            if ($domain['key'] === 'dashboard' && ClinicWorkspaces::home($access) !== 'clinic.dashboard') {
                continue;
            }
            $route = $domain['route'] ?? null;
            // Treatment plans are not part of the accounts' work: billing view alone does not open them.
            if ($domain['key'] === 'treatment_plans' && ! $access->allows(['permissions' => ['clinical.view', 'front_office.operate', 'package.sell']])) {
                continue;
            }

            $requires = $domain['requires'] ?? [];
            if (! $access->allows($route === null ? $requires : $requires + ['route' => $route])) {
                continue;
            }

            $section = $domain['section'] ?? 'main';
            // Stock is not a practitioner's work: still searchable and reachable, but not in their sidebar or phone dock.
            if ($doctorHome && ! $commandCenter && in_array($domain['key'], self::DOCTOR_NOT_IN_SIDEBAR, true)) {
                $section = 'group';
            }
            // The billing desk keeps its own money pages in the sidebar, not behind the account menu.
            if ($billingDesk && in_array($domain['key'], ['reports', 'expenses', 'payroll'], true)) {
                $section = 'manage';
            }
            // The owner's sidebar is grouped by responsibility; everyone else's is the plain Main / Manage list (`section`).
            if ($commandCenter) {
                [$sidebarGroup, $sidebarLabel, $sidebarOrder] = self::OWNER_SIDEBAR[$domain['key']] ?? [null, $domain['label'], 0];
                $sidebarGroupLabel = self::OWNER_SIDEBAR_GROUPS[$sidebarGroup] ?? null;
            } else {
                $sidebarGroup = in_array($section, ['main', 'manage'], true) ? $section : null;
                $sidebarGroupLabel = self::SECTIONS[$section] ?? null;
                $sidebarLabel = $domain['label'];
                $sidebarOrder = $domain['order'] ?? 0;
                // A dentist's sidebar is exactly their six destinations; the rest keeps its place elsewhere.
                if ($dentist) {
                    $position = array_search($domain['key'], array_keys(self::DENTIST_SIDEBAR), true);
                    if ($position === false) {
                        $sidebarGroup = $sidebarGroupLabel = null;
                        // Out of the phone dock too, which takes the first of the main pages.
                        $section = in_array($section, ['main', 'manage'], true) ? ($domain['key'] === 'profile' ? 'admin' : 'group') : $section;
                    } else {
                        [$sidebarGroup, $sidebarGroupLabel, $sidebarOrder] = ['main', 'My workspace', $position];
                        $sidebarLabel = self::DENTIST_SIDEBAR[$domain['key']];
                    }
                } elseif ($doctorHome) {
                    // A practitioner's sidebar is their own workspace, then their clinical work (plans, lab, X-rays, follow-ups).
                    $sidebarLabel = self::DOCTOR_SIDEBAR_LABELS[$domain['key']] ?? $sidebarLabel;
                    if (in_array($domain['key'], self::DOCTOR_CLINICAL_WORK, true)) {
                        [$sidebarGroup, $sidebarGroupLabel] = ['clinical', 'Clinical work'];
                    } elseif ($sidebarGroup === 'main') {
                        $sidebarGroupLabel = 'My workspace';
                    }
                }
            }
            $resolved[] = [
                'key' => $domain['key'],
                'label' => $domain['label'],
                'sidebar_group' => $sidebarGroup,
                'sidebar_group_label' => $sidebarGroup === null ? null : $sidebarGroupLabel,
                'sidebar_group_order' => $sidebarGroup === null ? 0 : (int) array_search($sidebarGroup, array_keys($commandCenter ? self::OWNER_SIDEBAR_GROUPS : ['main' => 1, 'clinical' => 1, 'manage' => 1]), true),
                'sidebar_label' => $sidebarLabel,
                'sidebar_order' => $sidebarOrder,
                'sidebar_parent' => $commandCenter ? (self::OWNER_SIDEBAR_PARENT[$domain['key']] ?? null) : null,
                'icon' => $domain['icon'],
                'href' => $route === null ? null : route($route, $routeParameters + ($domain['query'] ?? []), false),
                'section' => $section,
                'section_label' => self::SECTIONS[$section] ?? $section,
                // Kept for clients that read it: no entry is an action any more.
                'action' => null,
                'available' => $route !== null && ClinicFrontend::available($route),
                'keywords' => $domain['keywords'] ?? [],
                // The destination this page is a tab of (Patients, Team, Settings), and the tab's own label.
                'group' => $domain['group'] ?? null,
                'tab' => $domain['tab'] ?? $domain['label'],
                // Flat: kept for clients that read sub-areas.
                'children' => [],
            ];
        }

        return $resolved;
    }

    /**
     * Whether the signed-in practitioner practises dentistry, from their own
     * practice areas (a physiotherapist at a dental clinic is not a dentist).
     * A practitioner with no area set counts as one only where the clinic
     * offers dentistry and no session-based therapy.
     */
    public static function dentalPractitioner(ClinicAccess $access): bool
    {
        $profile = app(ClinicContext::class)->currentEmployee()?->practitionerProfile;
        if ($profile === null) {
            return false;
        }
        $specialties = $profile->specialtyKeys();
        if ($specialties === []) {
            return $access->hasExtension('odontogram') && ! $access->hasExtension('session_packages');
        }

        return in_array('odontogram', app(SpecialtyRegistry::class)->extensionsFor($specialties), true);
    }

    /**
     * Whether New Case / Repeat Case may be started here, for the portal's
     * one intake dialog. The intake's routes check again.
     *
     * @return array{available: bool, can_register: bool}
     */
    public static function intake(ClinicAccess $access): array
    {
        $available = $access->allows(self::INTAKE);

        return [
            'available' => $available,
            'can_register' => $available && $access->allows(['permissions' => ['patient.create']]),
        ];
    }
}
