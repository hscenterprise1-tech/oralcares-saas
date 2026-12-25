<?php

namespace App\Support\Dashboards;

use App\ClinicPermission;
use App\Services\Business\ClinicExpenses;
use App\Services\Clinical\ImageRecord;
use App\Services\ClinicContext;
use App\Services\OwnerMode\OwnerMode;
use App\Services\Patient\PatientReach;
use App\Support\BillingTabs;
use App\Support\ClinicAccess\ClinicAccess;
use App\Support\ClinicAccess\DeskStaffing;
use App\Support\ClinicClock;
use App\Support\Dashboards\Sources\ManagementSources;
use App\Support\Dashboards\Sources\Source;
use Throwable;

/**
 * The one Dashboard: which widgets this member has (`WidgetRegistry` against
 * `ClinicAccess`), in their order, and the data of the ones they show. A
 * widget's source is never called for a member its requirement refuses.
 */
class DashboardEngine
{
    /** The desk's figures that mirror a doctor's own day. */
    private const SAME_AS_THE_DOCTORS_OWN = ['visits_today', 'waiting', 'with_doctor', 'completed_visits'];

    /** @var array<class-string, Source> */
    private array $sources = [];

    /** @var list<Widget>|null */
    private ?array $allowed = null;

    public function __construct(
        protected ClinicContext $context,
        protected ClinicAccess $access,
        protected DashboardPreferences $preferences,
        protected DashboardFocus $focus,
    ) {}

    /**
     * Every widget this member may have, in registry order.
     *
     * @return list<Widget>
     */
    public function allowed(): array
    {
        if ($this->allowed !== null) {
            return $this->allowed;
        }
        $workspaces = $this->access->workspaces();
        $ownDayOnly = $this->ownPatientsOnly();

        $passing = array_values(array_filter(WidgetRegistry::all(), fn (Widget $widget) => ! ($widget->clinicWide && $ownDayOnly)
            && ! ($widget->supportOnly && $workspaces !== [])
            && $this->access->allows($widget->requires)
            && $this->opensItsPage($widget)));
        // A doctor-owner keeps the desk's work in Doctor Mode, but where somebody else runs the desk their
        // Dashboard stays the doctor's: no second copy of the desk's cards.
        if ($this->deskIsSomeoneElses()) {
            $doctors = array_column($this->allowedFor(ClinicPermission::defaultRolePermissions()['Practitioner'], true), 'id');
            $passing = array_values(array_filter($passing, fn (Widget $widget) => in_array($widget->id, $doctors, true)));
        }
        // With one doctor who also runs the desk, the clinic's figures are the doctor's own: each once.
        if ($this->aloneAsDoctorOwner()) {
            $passing = array_values(array_filter($passing, fn (Widget $widget) => ! in_array($widget->id, self::SAME_AS_THE_DOCTORS_OWN, true)));
        }
        $ids = array_column($passing, 'id');

        return $this->allowed = array_values(array_filter($passing, fn (Widget $widget) => $widget->replacedBy === null || ! in_array($widget->replacedBy, $ids, true)));
    }

    /** A card whose page has a rule of its own is shown only to whoever that page admits. */
    private function opensItsPage(Widget $widget): bool
    {
        return ! in_array($widget->id, ['financial_summary', 'financial_summary_page'], true) || BillingTabs::seesSummary($this->access);
    }

    /** A doctor-owner in Doctor Mode in a clinic with no other doctor: every patient is theirs. */
    private function aloneAsDoctorOwner(): bool
    {
        $ownerMode = app(OwnerMode::class);

        return $ownerMode->isDoctorOwner() && ! $ownerMode->authorized() && ! app(PatientReach::class)->isNarrowed();
    }

    /** A doctor-owner in Doctor Mode at a branch whose front desk another login runs. */
    private function deskIsSomeoneElses(): bool
    {
        $ownerMode = app(OwnerMode::class);
        if (! $ownerMode->isDoctorOwner() || $ownerMode->authorized()) {
            return false;
        }
        $context = app(ClinicContext::class);
        $branch = $context->branch();

        return $branch !== null && app(DeskStaffing::class)->coveredByOthers($context->clinic(), $branch);
    }

    /** Whether this member's only job here is their own patients: they see those, not the clinic's. */
    public function ownPatientsOnly(): bool
    {
        $workspaces = $this->access->workspaces();

        return in_array('today', $workspaces, true) && ! array_intersect($workspaces, ['command_center', 'front_desk']);
    }

    /** Whether this member finds patients for imaging only: they may search, but not open the directory. */
    public function imagingPatientsOnly(): bool
    {
        return $this->access->allows(['permissions' => [ClinicPermission::ImagingManage->value]])
            && ! $this->access->allows(['permissions' => [ClinicPermission::PatientView->value]]);
    }

    /**
     * The allowed widgets as this member arranged them, each marked hidden or not.
     *
     * @return list<array{id: string, name: string, section: string, type: string, full: bool, fixed_width: bool, ranged: bool, hidden: bool}>
     */
    public function layout(): array
    {
        $saved = $this->saved();
        $position = array_flip($saved['order'] !== [] ? $saved['order'] : $this->focus->firstActions());
        $sections = array_flip(array_keys($this->focus->sections()));

        $widgets = array_map(fn (Widget $widget, int $index) => ['full' => $widget->full || in_array($widget->id, $saved['wide'], true)] + $widget->toArray() + [
            'fixed_width' => $widget->full,
            'ranged' => $widget->ranged,
            'hidden' => in_array($widget->id, $saved['hidden'], true),
            'sort' => [$sections[$widget->section], $position[$widget->id] ?? count($position) + $index, $index],
        ], $this->allowed(), array_keys($this->allowed()));
        usort($widgets, fn (array $a, array $b) => $a['sort'] <=> $b['sort']);

        return array_map(function (array $widget): array {
            unset($widget['sort']);

            return $widget;
        }, $widgets);
    }

    /**
     * The widgets a role's permissions could bring, for the owner arranging that role's starting Dashboard. Plan and
     * branch are left to the member's own request: this only lists what the role is permitted.
     *
     * @param  list<string>  $permissions
     * @return list<Widget>
     */
    public function allowedFor(array $permissions, bool $practitioner): array
    {
        $workspaces = ClinicAccess::resolveWorkspaces($permissions, false, $practitioner);
        $ownDayOnly = in_array('today', $workspaces, true) && ! array_intersect($workspaces, ['command_center', 'front_desk']);
        $holds = function (array $requires) use ($permissions, $workspaces, $practitioner): bool {
            if (array_diff($requires['permissions_all'] ?? [], $permissions) !== []) {
                return false;
            }
            if (! empty($requires['permissions']) && array_intersect($requires['permissions'], $permissions) === []) {
                return false;
            }
            if (! empty($requires['workspace']) && array_intersect((array) $requires['workspace'], $workspaces) === []) {
                return false;
            }

            return empty($requires['practitioner']) || $practitioner;
        };
        $passing = array_values(array_filter(WidgetRegistry::all(), fn (Widget $widget) => ! ($widget->clinicWide && $ownDayOnly)
            && ! ($widget->supportOnly && $workspaces !== [])
            && $holds($widget->requires)));
        $ids = array_column($passing, 'id');

        return array_values(array_filter($passing, fn (Widget $widget) => $widget->replacedBy === null || ! in_array($widget->replacedBy, $ids, true)));
    }

    /**
     * The member's arrangement with what starts hidden for them applied.
     *
     * @return array{order: list<string>, hidden: list<string>, wide: list<string>, period: string|null, own: bool}
     */
    public function saved(): array
    {
        $clinic = $this->context->clinic();
        $membership = $this->context->membership();
        $saved = $clinic && $membership
            ? $this->preferences->layout($clinic, $membership->id, $this->preferences->roleKeys($membership, auth()->user()))
            : ['order' => [], 'hidden' => [], 'shown' => [], 'wide' => [], 'period' => null, 'own' => false];
        $hidden = array_values(array_unique([...array_diff($this->focus->hiddenByDefault(), $saved['shown']), ...$saved['hidden']]));

        return ['order' => $saved['order'], 'hidden' => $hidden, 'wide' => $saved['wide'], 'period' => $saved['period'], 'own' => $saved['own']];
    }

    /**
     * What to store for a choice of hidden widgets: only where it differs from
     * what starts hidden, so an owner's default does not carry their own
     * starting arrangement over to the front desk.
     *
     * @param  list<string>  $hidden
     * @return array{hidden: list<string>, shown: list<string>}
     */
    public function differences(array $hidden): array
    {
        $defaults = $this->focus->hiddenByDefault();
        $allowed = array_map(fn (Widget $widget) => $widget->id, $this->allowed());

        return [
            'hidden' => array_values(array_diff($hidden, $defaults)),
            'shown' => array_values(array_intersect(array_diff($allowed, $hidden), $defaults)),
        ];
    }

    /**
     * The data of the shown widgets of one kind (actions, or everything else),
     * keyed by widget id. A widget with nothing to show is left out; one that
     * fails says so without taking the page down.
     *
     * @param  array<string, string>  $routeParameters
     * @param  array<string, mixed>  $query  the address, for the dates chosen per section
     * @return array<string, array<string, mixed>>
     */
    public function data(array $query, array $routeParameters, bool $actions): array
    {
        $saved = $this->saved();
        $hidden = $saved['hidden'];
        $data = [];

        foreach ($this->allowed() as $widget) {
            if (($widget->type === 'action') !== $actions || in_array($widget->id, $hidden, true)) {
                continue;
            }
            [$class, $method] = $widget->source;
            // Today's figures are today's; only an analysis follows the dates chosen for its section.
            $range = DashboardRange::forSection($query, $widget->ranged ? $widget->section : null, $saved['period']);
            try {
                $block = $this->source($class, $range, $routeParameters)->{$method}();
            } catch (Throwable $exception) {
                report($exception);
                $block = ['type' => 'error', 'title' => $widget->name];
            }
            if ($block === null) {
                continue;
            }
            // A figure and a button say what they are by their place in the registry.
            $data[$widget->id] = ['id' => $widget->id, 'type' => $block['type'] ?? $widget->type] + $block;
        }

        return $data;
    }

    /**
     * The dates of each section that has an analysis on this member's Dashboard.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, array<string, string>>
     */
    public function ranges(array $query): array
    {
        $saved = $this->saved();
        $ranges = [];
        foreach ($this->allowed() as $widget) {
            if ($widget->ranged && ! in_array($widget->id, $saved['hidden'], true)) {
                $ranges[$widget->section] ??= DashboardRange::forSection($query, $widget->section, $saved['period'])->toArray();
            }
        }

        return $ranges;
    }

    /**
     * What the popups need, each only where a widget that opens it is allowed.
     *
     * @param  array<string, string>  $routeParameters
     * @return array{patients: string|null, doctors: list<array<string, mixed>>|null, expense: array<string, mixed>|null, bill_url: string|null, closing_url: string|null, upload: array<string, mixed>|null}
     */
    public function popups(DashboardRange $range, array $routeParameters): array
    {
        $allows = fn (array $requirement) => $this->access->allows($requirement);
        $has = fn (string ...$ids) => collect($this->allowed())->contains(fn (Widget $widget) => in_array($widget->id, $ids, true));
        $clinic = $this->context->clinic();

        $doctors = null;
        if ($clinic && $this->context->branch() && $has('doctor_availability_action')) {
            $doctors = rescue(fn () => $this->source(ManagementSources::class, $range, $routeParameters)->doctorRows(), []);
        }

        $expense = null;
        if ($clinic && $has('add_expense') && $allows(['route' => 'clinic.expenses.store'])) {
            $expense = [
                'url' => route('clinic.expenses.store', $routeParameters, false),
                'categories' => app(ClinicExpenses::class)->categories($clinic)->map(fn ($category) => ['id' => $category->id, 'name' => $category->name])->values()->all(),
                'methods' => ClinicExpenses::METHODS,
                'branch_id' => $this->context->branch()?->id,
                'branch' => $this->context->branch()?->name,
                'today' => ClinicClock::today()->toDateString(),
            ];
        }

        return [
            'patients' => $allows(['permissions' => [ClinicPermission::PatientSearch->value], 'module' => 'patients'])
                ? route('clinic.dashboard.patients', $routeParameters, false) : null,
            'doctors' => $doctors,
            'expense' => $expense,
            'bill_url' => $allows(['permissions' => [ClinicPermission::BillingView->value], 'module' => 'billing'])
                ? route('clinic.billing.bills.show', $routeParameters + ['bill' => '__ID__'], false) : null,
            'closing_url' => $has('day_closing') ? route('clinic.reception.day-closing', $routeParameters, false) : null,
            'upload' => $allows(['permissions' => [ClinicPermission::DocumentsManage->value], 'module' => 'patients', 'capabilities' => ['xray']])
                ? ['types' => ImageRecord::TYPES, 'kinds' => (array) config('clinic_dental.image_kinds')] : null,
        ];
    }

    /**
     * @param  class-string<Source>  $class
     * @param  array<string, string>  $routeParameters
     */
    private function source(string $class, DashboardRange $range, array $routeParameters): Source
    {
        return $this->sources[$class.'|'.$range->from->toDateString().'|'.$range->to->toDateString()] ??= app($class)->using($range, $routeParameters);
    }
}
