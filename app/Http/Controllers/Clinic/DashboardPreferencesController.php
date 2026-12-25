<?php

namespace App\Http\Controllers\Clinic;

use App\ClinicPermission;
use App\ClinicRole;
use App\Http\Controllers\Concerns\LinksSettingsPages;
use App\Http\Controllers\Controller;
use App\Models\ClinicCustomRole;
use App\Services\ClinicContext;
use App\Services\Staff\ClinicRolePermissions;
use App\Support\ClinicAccess\ClinicAccess;
use App\Support\Dashboards\DashboardEngine;
use App\Support\Dashboards\DashboardFocus;
use App\Support\Dashboards\DashboardPreferences;
use App\Support\Dashboards\Widget;
use App\Support\Dashboards\WidgetRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dashboard preferences: each member's own (from their profile menu), and the
 * owner's starting layouts for everyone or for a role (from clinic settings).
 * A layout only arranges what a member is allowed; it can never add to it.
 */
class DashboardPreferencesController extends Controller
{
    use LinksSettingsPages;

    public function __construct(
        protected ClinicContext $context,
        protected ClinicAccess $access,
        protected DashboardPreferences $preferences,
    ) {}

    public function edit(Request $request, DashboardEngine $dashboard): Response
    {
        $saved = $dashboard->saved();

        return Inertia::render('ClinicPortal/Preferences/Dashboard', [
            'widgets' => $dashboard->layout(),
            'section_labels' => WidgetRegistry::SECTIONS,
            'period' => $saved['period'] ?? '30d',
            'own' => $saved['own'],
            'save_url' => route('clinic.preferences.dashboard.update', [], false),
            'dashboard_url' => route('clinic.dashboard', [], false),
        ]);
    }

    public function update(Request $request, DashboardEngine $dashboard): RedirectResponse
    {
        $clinic = $this->context->clinic() ?? abort(403);
        $membership = $this->context->membership() ?? abort(403);
        if ($request->boolean('reset')) {
            $this->preferences->reset($clinic, $membership->id);

            return back()->with('success', 'Dashboard reset.');
        }
        $layout = $this->validated($request, array_column($dashboard->layout(), 'id'), $dashboard->differences(...));
        $this->preferences->save($clinic, $membership->id, $layout);

        return back()->with('success', 'Dashboard saved.');
    }

    public function defaults(Request $request, DashboardEngine $dashboard): Response
    {
        $this->ownerOnly();
        $targets = $this->targets();
        $target = collect($targets)->firstWhere('key', $request->query('for')) ?? $targets[0];
        $stored = $this->preferences->stored($this->context->clinic(), $target['key']);
        [$widgets, $hiddenByDefault] = $this->widgetsFor($dashboard, $target);
        $hidden = array_values(array_unique([...array_diff($hiddenByDefault, $stored['shown']), ...$stored['hidden']]));
        $position = array_flip($stored['order']);

        return Inertia::render('ClinicPortal/Preferences/DashboardDefaults', [
            'settings_links' => $this->settingsLinks($this->context->clinic()),
            'targets' => array_map(fn (array $item) => [
                'key' => $item['key'], 'label' => $item['label'],
                'href' => route('clinic.dashboard.defaults', ['for' => $item['key']], false),
            ], $targets),
            'target' => ['key' => $target['key'], 'label' => $target['label']],
            'widgets' => collect($widgets)->values()->map(fn (Widget $widget, int $index) => [
                'full' => $widget->full || in_array($widget->id, $stored['wide'], true),
                'fixed_width' => $widget->full,
                'hidden' => in_array($widget->id, $hidden, true),
                'sort' => $position[$widget->id] ?? count($position) + $index,
            ] + $widget->toArray())->sortBy('sort')->map(fn (array $widget) => collect($widget)->except('sort')->all())->values(),
            'section_labels' => WidgetRegistry::SECTIONS,
            'period' => $stored['period'] ?? '30d',
            'own' => $stored['own'],
            'save_url' => route('clinic.dashboard.defaults.update', [], false),
        ]);
    }

    public function updateDefaults(Request $request, DashboardEngine $dashboard): RedirectResponse
    {
        $this->ownerOnly();
        $targets = $this->targets();
        $request->validate(['for' => ['required', Rule::in(array_column($targets, 'key'))]]);
        $target = collect($targets)->firstWhere('key', $request->string('for')->toString());
        $clinic = $this->context->clinic();
        if ($request->boolean('reset')) {
            $this->preferences->saveDefault($clinic, $target['key'], null, $request->user());

            return back()->with('success', 'Default removed.');
        }
        [$widgets, $hiddenByDefault] = $this->widgetsFor($dashboard, $target);
        $allowed = array_map(fn (Widget $widget) => $widget->id, $widgets);
        $layout = $this->validated($request, $allowed, fn (array $hidden) => [
            'hidden' => array_values(array_diff($hidden, $hiddenByDefault)),
            'shown' => array_values(array_intersect(array_diff($allowed, $hidden), $hiddenByDefault)),
        ]);
        $this->preferences->saveDefault($clinic, $target['key'], $layout, $request->user());

        return back()->with('success', "Default saved for {$target['label']}.");
    }

    /**
     * What was submitted, keeping only widgets the person or role may have.
     *
     * @param  list<string>  $allowed
     * @param  callable(list<string>): array{hidden: list<string>, shown: list<string>}  $differences
     * @return array{order: list<string>, hidden: list<string>, shown: list<string>, wide: list<string>, period: string|null}
     */
    private function validated(Request $request, array $allowed, callable $differences): array
    {
        $data = $request->validate([
            'order' => ['present', 'array', 'max:300'],
            'order.*' => ['string', 'max:60'],
            'hidden' => ['present', 'array', 'max:300'],
            'hidden.*' => ['string', 'max:60'],
            'wide' => ['sometimes', 'array', 'max:300'],
            'wide.*' => ['string', 'max:60'],
            'period' => ['sometimes', 'nullable', Rule::in(DashboardPreferences::PERIODS)],
        ]);
        $keep = fn (array $ids) => array_values(array_unique(array_intersect($ids, $allowed)));

        return [
            'order' => $keep($data['order']),
            'wide' => $keep($data['wide'] ?? []),
            'period' => $data['period'] ?? null,
        ] + $differences($keep($data['hidden']));
    }

    /**
     * Everyone, each standard role this clinic uses, and each role the clinic made.
     *
     * @return list<array{key: string, label: string, permissions: list<string>|null, practitioner: bool}>
     */
    private function targets(): array
    {
        $clinic = $this->context->clinic();
        $rights = app(ClinicRolePermissions::class);
        $targets = [['key' => DashboardPreferences::EVERYONE, 'label' => 'Everyone', 'permissions' => null, 'practitioner' => true]];
        foreach ([ClinicRole::ClinicAdmin, ClinicRole::Doctor, ClinicRole::Receptionist, ClinicRole::BillingStaff] as $role) {
            $targets[] = [
                'key' => "role:{$role->value}",
                'label' => $role->value,
                // What the role may do here, with the owner's changes to it.
                'permissions' => array_values(array_filter(ClinicPermission::values(), fn (string $permission) => $rights->decide($clinic, collect([$role->value]), $permission) ?? in_array($permission, $role->permissions(), true))),
                'practitioner' => $role === ClinicRole::Doctor,
            ];
        }
        foreach (ClinicCustomRole::query()->where('clinic_id', $clinic->id)->orderBy('name')->get() as $role) {
            $targets[] = ['key' => "custom:{$role->id}", 'label' => $role->name, 'permissions' => $role->permissions()->pluck('permission')->all(), 'practitioner' => false];
        }

        return $targets;
    }

    /**
     * The widgets a target can be given, and those that start hidden for it.
     *
     * @param  array{key: string, permissions: list<string>|null, practitioner: bool}  $target
     * @return array{0: list<Widget>, 1: list<string>}
     */
    private function widgetsFor(DashboardEngine $dashboard, array $target): array
    {
        if ($target['permissions'] === null) {
            return [WidgetRegistry::all(), []];
        }
        $workspaces = ClinicAccess::resolveWorkspaces($target['permissions'], false, $target['practitioner']);
        $focus = DashboardFocus::keyFor(false, $workspaces, fn (ClinicPermission $permission) => in_array($permission->value, $target['permissions'], true));

        return [$dashboard->allowedFor($target['permissions'], $target['practitioner']), DashboardFocus::hiddenFor($focus)];
    }

    private function ownerOnly(): void
    {
        abort_unless($this->access->isOwner() && $this->access->ownerModeActive(), 403, 'Only the clinic owner sets the default layouts.');
    }
}
