<?php

namespace App\Support\Dashboards;

use App\ClinicPermission;
use App\Support\ClinicAccess\ClinicAccess;

/**
 * What a member's permissions make their work mostly about, and so what their
 * Dashboard starts with: which buttons come first and which widgets wait in
 * Customize. It decides no access, only the starting arrangement, and never
 * looks at a role's name.
 */
class DashboardFocus
{
    /** The buttons put first, at most four: the ones a phone shows without "More". */
    private const FIRST_ACTIONS = [
        'owner' => ['new_case', 'reports', 'add_expense', 'settings'],
        'manager' => ['new_case', 'repeat_case', 'find_patient', 'book_appointment'],
        'desk' => ['new_case', 'repeat_case', 'find_patient', 'book_appointment'],
        'doctor' => ['find_patient', 'start_consultation'],
        'accounts' => ['receive_payment', 'add_expense', 'financial_summary_page'],
        'billing' => ['receive_payment', 'create_invoice', 'patient_outstanding', 'day_closing'],
        'imaging' => ['find_patient', 'upload_imaging'],
        'department' => [],
        'stock' => ['stock', 'purchase_orders'],
    ];

    /** Detail that someone overseeing the whole clinic opens when they want it. */
    private const OVERSIGHT_EXTRAS = [
        'my_waiting', 'my_patients_today', 'my_in_consultation', 'my_completed', 'my_upcoming', 'visits_today', 'completed_visits',
        'numbers', 'patient_growth', 'new_vs_repeat', 'dental_cases', 'follow_through', 'rooms', 'waiting_queue', 'upcoming_appointments',
        'imaging_requests_today', 'imaging_pending', 'imaging_completed_today', 'imaging_images_today', 'imaging_queue', 'imaging_completed', 'recent_imaging',
        'team_stats', 'attendance_overview', 'payroll_stats', 'salaries', 'recent_invoices', 'outstanding_patients', 'expense_categories', 'payment_methods', 'branch_summary',
        'stock_stats', 'stock_orders', 'suppliers', 'stock_movements',
        // Already a line in "Needs your attention".
        'financial_tasks',
    ];

    /** What the owner's overview carries from the start: the branches, the money's breakdown, the doctors and the team. */
    private const OWNER_VISIBLE = ['numbers', 'branch_summary', 'outstanding_patients', 'payment_methods', 'expense_categories', 'team_stats', 'attendance_overview'];

    private const DEPARTMENT_WIDGETS = ['dept_waiting', 'dept_started', 'dept_sent', 'dept_urgent', 'dept_work'];

    /** Off until the member switches them on. */
    private const HIDDEN = [
        'owner' => [...self::OVERSIGHT_EXTRAS, 'with_doctor'],
        'manager' => self::OVERSIGHT_EXTRAS,
        'desk' => ['revenue_today', 'patients_total', 'appointments_today', 'floor_queue', 'upcoming_appointments', 'payment_methods', 'recent_transactions'],
        'doctor' => ['patients_total', 'upcoming_appointments'],
        'accounts' => ['patients_total', 'recent_invoices', 'outstanding_patients', 'patient_growth', 'follow_through'],
        'billing' => ['revenue_today', 'patients_total', 'month_money', 'revenue_chart', 'financial_summary', 'payment_methods', 'outstanding_patients', 'recent_invoices', 'patient_growth', 'follow_through'],
        'imaging' => ['patients_total'],
    ];

    public function __construct(protected ClinicAccess $access) {}

    public function key(): string
    {
        return self::keyFor(
            $this->access->isOwner() && $this->access->ownerModeActive(),
            $this->access->workspaces(),
            fn (ClinicPermission $permission) => $this->access->allows(['permissions' => [$permission->value]]),
        );
    }

    /**
     * The same reading of any set of access: the signed-in member's, or a role's when the owner sets its default.
     *
     * @param  list<string>  $workspaces
     * @param  callable(ClinicPermission): bool  $can
     */
    public static function keyFor(bool $owner, array $workspaces, callable $can): string
    {
        return match (true) {
            $owner => 'owner',
            in_array('command_center', $workspaces, true) => 'manager',
            in_array('front_desk', $workspaces, true) => 'desk',
            in_array('today', $workspaces, true) => 'doctor',
            $can(ClinicPermission::ExpenseManage) => 'accounts',
            $can(ClinicPermission::BillingView) => 'billing',
            $can(ClinicPermission::ImagingManage) => 'imaging',
            $can(ClinicPermission::DiagnosticsManage), $can(ClinicPermission::DentalLabManage) => 'department',
            $can(ClinicPermission::InventoryManage) => 'stock',
            default => 'other',
        };
    }

    /** @return list<string> */
    public static function hiddenFor(string $key): array
    {
        $hidden = self::HIDDEN[$key] ?? [];
        if (in_array($key, ['owner', 'manager'], true)) {
            // Navigation lives in the sidebar: those running the clinic start with no row of buttons above the figures.
            $actions = array_map(fn (Widget $widget) => $widget->id, array_filter(WidgetRegistry::all(), fn (Widget $widget) => $widget->section === 'quick_actions'));
            $hidden = array_values(array_unique([...array_diff($hidden, self::OWNER_VISIBLE), ...$actions]));
        }

        // The lab's and dental lab's own work list is for the people who do that work.
        if ($key !== 'department') {
            $hidden = array_values(array_unique([...$hidden, ...self::DEPARTMENT_WIDGETS]));
        }

        return $hidden;
    }

    /** @return array<string, string> */
    public function sections(): array
    {
        return WidgetRegistry::sections($this->key());
    }

    /** @return list<string> */
    public function firstActions(): array
    {
        return self::FIRST_ACTIONS[$this->key()] ?? [];
    }

    /** @return list<string> */
    public function hiddenByDefault(): array
    {
        return self::hiddenFor($this->key());
    }
}
