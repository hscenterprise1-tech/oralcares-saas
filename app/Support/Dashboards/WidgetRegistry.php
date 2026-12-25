<?php

namespace App\Support\Dashboards;

use App\ClinicPermission as P;
use App\Support\ClinicNavigation;
use App\Support\Dashboard\DashboardWidgets;
use App\Support\Dashboards\Sources\ActionSources;
use App\Support\Dashboards\Sources\DepartmentSources;
use App\Support\Dashboards\Sources\FrontOfficeSources;
use App\Support\Dashboards\Sources\ImagingSources;
use App\Support\Dashboards\Sources\ManagementSources;
use App\Support\Dashboards\Sources\MoneySources;
use App\Support\Dashboards\Sources\OwnDaySources;
use App\Support\Dashboards\Sources\StockSources;
use App\Support\Dashboards\Sources\TeamSources;

/**
 * Every widget of the one Dashboard. A member sees those whose requirement
 * passes: permissions, the clinic's plan and their branch, never a role's name.
 * The order here is the default order within each section.
 */
class WidgetRegistry
{
    /** The page's sections, in reading order. */
    public const SECTIONS = [
        'quick_actions' => 'Quick actions',
        'kpi' => 'Key figures',
        'analytics' => 'Financial analytics',
        'operations' => 'Clinic operations',
        'clinical' => 'Clinical overview',
        'staff' => 'Staff overview',
        'finance' => 'Financial operations',
        'inventory' => 'Inventory alerts',
        'alerts' => 'Alerts and activity',
    ];

    /**
     * The sections in the order this focus reads them: someone running the clinic starts with the figures and the money, then
     * the work, the people and what needs them, with no wall of buttons above it.
     *
     * @return array<string, string>
     */
    public static function sections(string $focus): array
    {
        $order = match ($focus) {
            'owner', 'manager' => ['kpi', 'analytics', 'operations', 'staff', 'clinical', 'finance', 'alerts', 'inventory', 'quick_actions'],
            default => array_keys(self::SECTIONS),
        };

        return array_replace(array_flip($order), self::SECTIONS);
    }

    /** @var list<Widget>|null */
    private static ?array $widgets = null;

    /** @return list<Widget> */
    public static function all(): array
    {
        return self::$widgets ??= [...self::actions(), ...self::figures(), ...self::analytics(), ...self::operations(), ...self::clinical(), ...self::staff(), ...self::finance(), ...self::inventory(), ...self::alerts()];
    }

    /**
     * Money the desk and whoever runs the clinic may see (the Billing pages' own audience).
     *
     * @param  list<P>  $also  every one of these too
     * @param  list<P>  $anyOf
     * @return array<string, mixed>
     */
    private static function ledger(array $also = [], array $anyOf = []): array
    {
        $requires = DashboardWidgets::BILLING_AUDIENCE;
        unset($requires['permissions']);
        $requires['permissions_all'] = array_map(fn (P $p) => $p->value, [P::BillingView, ...$also]);
        if ($anyOf !== []) {
            $requires['permissions'] = array_map(fn (P $p) => $p->value, $anyOf);
        }

        return $requires;
    }

    /**
     * The billing desk's own cards: whoever works the ledger without running the front desk or the clinic. Those who do have
     * the desk's and the owner's dashboards, which carry the same figures their own way.
     *
     * @return array<string, mixed>
     */
    private static function billingDesk(): array
    {
        return ['permissions_all' => [P::BillingView->value], 'module' => 'billing', 'workspace' => ['billing'], 'unless' => ['workspace' => ['front_desk', 'command_center']]];
    }

    /** @return array<string, mixed> */
    private static function any(P ...$permissions): array
    {
        return ['permissions' => array_map(fn (P $p) => $p->value, $permissions)];
    }

    /** @return array<string, mixed> */
    private static function every(P ...$permissions): array
    {
        return ['permissions_all' => array_map(fn (P $p) => $p->value, $permissions)];
    }

    /** A practitioner's own day at the branch being worked. @return array<string, mixed> */
    private static function ownDay(P $permission = P::ClinicalView): array
    {
        return ['workspace' => ['today'], 'practitioner' => true, 'branch' => 'active', 'module' => 'patients'] + self::any($permission);
    }

    /** @return list<Widget> */
    private static function actions(): array
    {
        $action = fn (string $id, string $name, array $requires, bool $clinicWide = false, bool $supportOnly = false, ?string $replacedBy = null, bool $money = false) => new Widget($id, $name, 'quick_actions', 'action', $requires, [ActionSources::class, str($id)->camel()->toString()], $clinicWide, $supportOnly, replacedBy: $replacedBy, money: $money);
        $patients = ['module' => 'patients'];
        $appointments = ['module' => 'appointments'];
        $intake = ClinicNavigation::INTAKE;
        // Optional parts of the plan: the same rule the pages behind them apply, on top of the permission.
        $xray = ['capabilities' => ['xray']];
        $stockroom = ['capabilities' => ['inventory'], 'module' => 'inventory'];

        return [
            $action('new_case', 'New Case', $intake),
            $action('repeat_case', 'Repeat Case', $intake),
            $action('find_patient', 'Search Patient', self::any(P::PatientSearch) + $patients),
            $action('book_appointment', 'Book Appointment', self::any(P::AppointmentCreate) + $appointments),
            $action('doctor_availability_action', 'Doctor Availability', self::any(P::AppointmentView) + ['branch' => 'active'], clinicWide: true),
            $action('front_desk', 'Check-in, Doctor & Floor', ['workspace' => ['front_desk'], 'route' => 'clinic.reception']),
            $action('start_consultation', 'Start Consultation', self::ownDay()),
            $action('dental_chart', 'Dental Chart', self::ownDay(P::ClinicalEdit)),
            $action('add_diagnosis', 'Add Diagnosis', self::ownDay(P::ClinicalEdit)),
            $action('treatment_plan', 'Treatment Plan', self::ownDay(P::ClinicalEdit)),
            $action('prescription', 'Prescription', self::ownDay(P::PrescriptionManage)),
            $action('receive_payment', 'Receive Payment', self::ledger([P::PaymentCollect])),
            $action('create_invoice', 'Create Invoice', self::ledger([P::BillingCreate])),
            $action('patient_outstanding', 'Patient Outstanding', self::ledger()),
            $action('process_refund', 'Process Refund', self::ledger([P::RefundProcess])),
            $action('day_closing', 'Day Closing', self::any(P::DayClosingView) + ['module' => 'patients', 'branch' => 'active']),
            $action('add_expense', 'Add Expense', self::any(P::ExpenseManage)),
            $action('expenses', 'Expenses', self::any(P::ExpenseView, P::ExpenseManage)),
            $action('financial_summary_page', 'Financial Summary', self::ledger([P::ReportsView]), money: true),
            $action('upload_imaging', 'Upload Imaging', self::every(P::DocumentsManage, P::ImagingManage, P::PatientSearch) + $patients + $xray),
            $action('imaging_gallery', 'All Images', self::any(P::ImagingManage) + $xray),
            $action('stock', 'Stock In / Out', self::any(P::InventoryUse, P::InventoryManage) + $stockroom, clinicWide: true),
            $action('purchase_orders', 'Purchase Orders', self::any(P::InventoryManage) + $stockroom),
            $action('mark_attendance', 'Mark Attendance', self::any(P::LeaveApprove, P::StaffManage)),
            $action('leave_requests_page', 'Leave', self::any(P::LeaveApprove)),
            $action('payroll', 'Payroll', self::any(P::PayrollView)),
            $action('staff', 'Staff', self::any(P::StaffManage)),
            $action('settings', 'Settings', self::any(P::SettingsManage)),
            $action('reports', 'Reports', self::any(P::ReportsView) + ['workspace' => ['command_center', 'billing']]),
            $action('my_attendance', 'My Attendance', self::any(P::PayrollView, P::PayrollManage), supportOnly: true, replacedBy: 'mark_attendance'),
            $action('request_leave', 'Request Leave', ['permissions_all' => [P::LeaveRequest->value], 'permissions' => [P::PayrollView->value, P::PayrollManage->value]], supportOnly: true, replacedBy: 'leave_requests_page'),
        ];
    }

    /** @return list<Widget> */
    private static function figures(): array
    {
        $kpi = fn (string $id, string $name, array $requires, string $class, bool $clinicWide = false, bool $money = false, ?string $replacedBy = null) => new Widget($id, $name, 'kpi', 'kpi', $requires, [$class, str($id)->camel()->toString()], $clinicWide, replacedBy: $replacedBy, money: $money);
        $queue = self::any(P::QueueManage) + ['module' => 'patients'];
        $visits = self::any(P::VisitView) + ['module' => 'patients'];
        $imaging = self::any(P::ImagingManage) + ['module' => 'patients', 'capabilities' => ['xray']];
        // The lab and dental lab the clinic runs itself; the source draws nothing for a clinic that does this work another way.
        $department = self::any(P::DiagnosticsManage, P::DentalLabManage) + ['module' => 'patients'];

        return [
            $kpi('my_waiting', 'Waiting for you', self::ownDay(), OwnDaySources::class),
            $kpi('my_patients_today', 'My patients today', self::ownDay(), OwnDaySources::class),
            $kpi('my_in_consultation', 'In consultation with you', self::ownDay(), OwnDaySources::class),
            $kpi('my_completed', 'Completed by you', self::ownDay(), OwnDaySources::class),
            $kpi('my_upcoming', 'Your upcoming appointments', self::ownDay(P::AppointmentView), OwnDaySources::class),
            $kpi('dept_waiting', 'Waiting for you', $department, DepartmentSources::class),
            $kpi('dept_started', 'In progress', $department, DepartmentSources::class),
            $kpi('dept_sent', 'Sent today', $department, DepartmentSources::class),
            $kpi('dept_urgent', 'Urgent or due', $department, DepartmentSources::class),
            $kpi('imaging_pending', 'Pending imaging', $imaging, ImagingSources::class),
            $kpi('imaging_requests_today', "Today's imaging requests", $imaging, ImagingSources::class),
            $kpi('imaging_completed_today', 'Imaging completed today', $imaging, ImagingSources::class),
            $kpi('imaging_images_today', 'Images filed today', $imaging, ImagingSources::class),
            $kpi('revenue_today', "Today's revenue", self::ledger(), MoneySources::class, money: true),
            $kpi('collection_today', "Today's collection", self::ledger([P::CollectionsView]), MoneySources::class, money: true),
            $kpi('patients_total', 'Total patients', self::any(P::PatientView) + ['module' => 'patients'], FrontOfficeSources::class),
            $kpi('visits_today', "Today's patients", $visits, FrontOfficeSources::class, true),
            $kpi('new_today', 'New patients', $visits, FrontOfficeSources::class, true),
            $kpi('repeat_today', 'Repeat patients', $visits, FrontOfficeSources::class, true),
            $kpi('appointments_today', "Today's appointments", self::any(P::AppointmentView) + ['module' => 'appointments'], FrontOfficeSources::class, true),
            $kpi('waiting', 'Waiting patients', $queue, FrontOfficeSources::class, true),
            $kpi('with_doctor', 'With a doctor', $queue, FrontOfficeSources::class, true),
            $kpi('completed_visits', 'Completed visits', $queue, FrontOfficeSources::class, true),
            $kpi('outstanding', 'Outstanding payments', self::ledger(), MoneySources::class, money: true),
            // How many bills wait, without the amounts, for whoever is not shown them.
            $kpi('pending_bills', 'Bills pending today', self::ledger(), FrontOfficeSources::class, replacedBy: 'outstanding'),
        ];
    }

    /** Money over time. @return list<Widget> */
    private static function analytics(): array
    {
        $analysis = self::ledger([P::ReportsView]);

        return [
            new Widget('month_money', "This month's money", 'analytics', 'month_money', self::ledger([P::ReportsView, P::CollectionsView]), [MoneySources::class, 'monthMoney'], full: true, money: true),
            new Widget('revenue_chart', 'Revenue, collection and expenses', 'analytics', 'chart', $analysis, [MoneySources::class, 'revenueChart'], full: true, money: true, ranged: true),
            new Widget('financial_summary', 'Financial summary', 'analytics', 'stats', $analysis, [MoneySources::class, 'financialSummary'], full: true, money: true, ranged: true),
            new Widget('expense_categories', 'Expense categories', 'analytics', 'bars', self::any(P::ExpenseView, P::ExpenseManage), [MoneySources::class, 'expenseCategories'], money: true, ranged: true),
            new Widget('payment_methods', 'Payment methods', 'analytics', 'bars', self::ledger([P::CollectionsView]), [MoneySources::class, 'paymentMethods'], money: true, ranged: true),
            new Widget('branch_summary', 'Branch-wise summary', 'analytics', 'table', $analysis + ['multi_branch' => true], [MoneySources::class, 'branchSummary'], full: true, money: true, ranged: true),
            new Widget('numbers', 'Numbers for any dates', 'analytics', 'numbers', self::any(P::ReportsView) + ['workspace' => ['command_center']], [ManagementSources::class, 'numbers'], full: true),
        ];
    }

    /** The day as it runs. @return list<Widget> */
    private static function operations(): array
    {
        $patients = ['module' => 'patients'];
        $appointments = ['module' => 'appointments'];
        $imaging = self::any(P::ImagingManage) + $patients + ['capabilities' => ['xray']];
        // Open time is for whoever may book into it.
        $books = ['permissions' => [P::AppointmentCreate->value, P::AppointmentManage->value], 'permissions_all' => [P::AppointmentView->value]] + self::ownDay();

        return [
            // First: what must not be missed about the patient in the chair.
            new Widget('dept_work', 'Your work list', 'operations', 'list', self::any(P::DiagnosticsManage, P::DentalLabManage) + $patients, [DepartmentSources::class, 'deptWork'], full: true),
            new Widget('patient_alerts', 'Patient alerts', 'operations', 'list', self::ownDay(), [OwnDaySources::class, 'patientAlerts'], full: true),
            new Widget('my_patients', 'My patients today', 'operations', 'list', self::ownDay(), [OwnDaySources::class, 'myPatients']),
            new Widget('my_schedule', 'My schedule', 'operations', 'list', self::ownDay(P::AppointmentView), [OwnDaySources::class, 'mySchedule']),
            new Widget('free_slots', 'Available slots today', 'operations', 'list', $books, [OwnDaySources::class, 'freeSlots']),
            new Widget('imaging_queue', 'Imaging queue', 'operations', 'table', $imaging, [ImagingSources::class, 'imagingQueue'], full: true),
            new Widget('imaging_completed', 'Completed imaging', 'operations', 'list', $imaging, [ImagingSources::class, 'imagingCompleted']),
            new Widget('recent_imaging', 'Recent imaging records', 'operations', 'list', $imaging, [ImagingSources::class, 'recentImaging']),
            new Widget('patient_queue', 'Patient queue', 'operations', 'table', self::any(P::QueueManage) + $patients + ['workspace' => ['front_desk'], 'branch' => 'active'], [FrontOfficeSources::class, 'patientQueue'], full: true),
            new Widget('waiting_queue', 'Waiting queue', 'operations', 'list', self::any(P::QueueManage) + $patients, [FrontOfficeSources::class, 'waitingQueue'], clinicWide: true, replacedBy: 'patient_queue'),
            new Widget('todays_appointments', "Today's appointments", 'operations', 'table', self::any(P::AppointmentView) + $appointments, [ManagementSources::class, 'todaysAppointments'], clinicWide: true, full: true),
            new Widget('doctor_availability', 'Doctor availability', 'operations', 'list', self::any(P::AppointmentView) + ['branch' => 'active'], [ManagementSources::class, 'doctorAvailability'], clinicWide: true),
            new Widget('floor_queue', 'Waiting by floor', 'operations', 'bars', self::any(P::QueueManage) + $patients + ['workspace' => ['command_center', 'front_desk']], [ManagementSources::class, 'floorQueue']),
            new Widget('rooms', 'Rooms and chairs', 'operations', 'list', self::any(P::AppointmentView) + ['branch' => 'active', 'workspace' => ['command_center']], [ManagementSources::class, 'rooms']),
            new Widget('upcoming_appointments', 'Upcoming appointments', 'operations', 'list', self::any(P::AppointmentView) + $appointments, [ManagementSources::class, 'upcomingAppointments'], clinicWide: true),
        ];
    }

    /** Treatment and follow-up. @return list<Widget> */
    private static function clinical(): array
    {
        $patients = ['module' => 'patients'];
        $overview = self::every(P::ReportsView, P::ClinicalView) + $patients;

        return [
            new Widget('clinical_work', 'Clinical work', 'clinical', 'list', self::ownDay(), [OwnDaySources::class, 'clinicalWork']),
            new Widget('follow_up_patients', 'Your follow-up patients', 'clinical', 'list', self::ownDay(), [OwnDaySources::class, 'followUpPatients']),
            new Widget('treatments_started', 'Treatments started', 'clinical', 'bars', self::every(P::ReportsView, P::VisitView), [ManagementSources::class, 'treatmentsStarted'], ranged: true),
            new Widget('treatment_plans_pending', 'Pending treatment plans', 'clinical', 'list', $overview, [ManagementSources::class, 'treatmentPlansPending'], clinicWide: true),
            new Widget('treatments_completed', 'Completed treatments', 'clinical', 'list', $overview, [ManagementSources::class, 'treatmentsCompleted'], clinicWide: true, ranged: true),
            new Widget('callbacks', 'Follow-up patients to call', 'clinical', 'callbacks', self::any(P::ClinicalEdit, P::AppointmentCreate) + $patients, [ManagementSources::class, 'callbacks'], clinicWide: true),
            new Widget('follow_through', 'Patient follow-through', 'clinical', 'list', self::every(P::ReportsView, P::PatientView) + $patients, [ManagementSources::class, 'followThrough']),
            new Widget('dental_cases', 'Dental cases running', 'clinical', 'dental', self::every(P::ReportsView, P::PatientView) + $patients, [ManagementSources::class, 'dentalCases']),
            new Widget('patient_growth', 'Patient growth', 'clinical', 'chart', self::every(P::ReportsView, P::PatientView) + $patients, [ManagementSources::class, 'patientGrowth'], full: true),
            new Widget('new_vs_repeat', 'New and repeat visits', 'clinical', 'bars', self::every(P::ReportsView, P::VisitView), [ManagementSources::class, 'newVsRepeat'], ranged: true),
        ];
    }

    /** The team and its pay. @return list<Widget> */
    private static function staff(): array
    {
        $team = self::any(P::LeaveApprove, P::StaffManage);

        return [
            new Widget('team_stats', 'Team today', 'staff', 'stats', $team, [TeamSources::class, 'teamStats'], full: true),
            new Widget('attendance', 'Staff attendance today', 'staff', 'list', $team, [TeamSources::class, 'attendance']),
            new Widget('doctor_performance', 'Doctor performance', 'staff', 'table', self::every(P::ReportsView, P::StaffManage), [ManagementSources::class, 'doctorPerformance'], full: true, ranged: true),
            new Widget('attendance_overview', 'Attendance overview', 'staff', 'bars', $team, [TeamSources::class, 'attendanceOverview']),
            new Widget('leave_requests', 'Pending leave requests', 'staff', 'list', self::any(P::LeaveApprove), [TeamSources::class, 'leaveRequests']),
            new Widget('payroll_stats', 'Payroll summary', 'staff', 'stats', self::any(P::PayrollView), [TeamSources::class, 'payrollStats'], full: true, money: true),
            new Widget('salaries', 'Salaries to be paid', 'staff', 'list', self::any(P::PayrollView), [TeamSources::class, 'salaries'], money: true),
        ];
    }

    /** Bills, payments, refunds and the day's closing. @return list<Widget> */
    private static function finance(): array
    {
        $analysis = self::ledger([P::ReportsView]);

        return [
            new Widget('billing_alerts', 'Billing alerts', 'finance', 'list', self::billingDesk(), [MoneySources::class, 'billingAlerts'], money: true),
            new Widget('my_billing_today', 'Your billing today', 'finance', 'stats', self::billingDesk(), [MoneySources::class, 'myBillingToday'], full: true, money: true),
            new Widget('pending_invoices', 'Pending invoices', 'finance', 'list', self::ledger(), [MoneySources::class, 'pendingInvoices'], money: true),
            new Widget('recent_transactions', 'Recent transactions', 'finance', 'list', self::ledger([P::CollectionsView]), [MoneySources::class, 'recentTransactions'], money: true),
            new Widget('refunds', 'Refunds and discount requests', 'finance', 'list', $analysis, [MoneySources::class, 'refunds'], money: true),
            new Widget('reconciliation', 'Day closing status', 'finance', 'list', self::ledger([P::ReportsView, P::CollectionsView, P::DayClosingView]), [MoneySources::class, 'reconciliation'], money: true),
            new Widget('outstanding_patients', 'Patient outstanding', 'finance', 'list', $analysis, [MoneySources::class, 'outstandingPatients'], money: true),
            new Widget('recent_invoices', 'Recent invoices', 'finance', 'list', $analysis, [MoneySources::class, 'recentInvoices'], money: true),
        ];
    }

    /** @return list<Widget> */
    private static function inventory(): array
    {
        $inventory = self::any(P::InventoryManage) + ['capabilities' => ['inventory'], 'module' => 'inventory', 'branch' => 'active'];

        return [
            new Widget('stock_stats', 'Stock at a glance', 'inventory', 'stats', $inventory, [StockSources::class, 'stockStats'], full: true),
            new Widget('stock_short', 'Low and out of stock', 'inventory', 'list', $inventory, [StockSources::class, 'stockShort']),
            new Widget('stock_expiring', 'Expiring products', 'inventory', 'list', $inventory, [StockSources::class, 'stockExpiring']),
            new Widget('stock_orders', 'Pending purchase orders', 'inventory', 'list', $inventory, [StockSources::class, 'stockOrders']),
            new Widget('suppliers', 'Suppliers', 'inventory', 'list', $inventory, [StockSources::class, 'suppliers']),
            new Widget('stock_movements', 'Recent stock movements', 'inventory', 'list', $inventory, [StockSources::class, 'stockMovements']),
        ];
    }

    /** What needs someone, and what changed. @return list<Widget> */
    private static function alerts(): array
    {
        return [
            new Widget('setup_steps', 'Clinic setup steps', 'alerts', 'setup', self::any(P::SettingsManage), [ManagementSources::class, 'setupSteps'], full: true),
            new Widget('needs_attention', 'Needs your attention', 'alerts', 'list', DashboardWidgets::definition('needs_attention')['requires'], [ManagementSources::class, 'needsAttention']),
            new Widget('approvals', 'Waiting for your approval', 'alerts', 'list', self::any(P::SpecialtyConfigure), [ManagementSources::class, 'approvals']),
            new Widget('financial_tasks', 'Pending financial tasks', 'alerts', 'list', self::any(P::ExpenseManage, P::ExpenseApprove), [MoneySources::class, 'financialTasks']),
            new Widget('my_tasks', 'My tasks', 'alerts', 'list', [], [TeamSources::class, 'myTasks']),
            new Widget('recent_activity', 'Recent activity', 'alerts', 'list', ['route' => 'clinic.activity.index'], [ManagementSources::class, 'recentActivity']),
        ];
    }
}
