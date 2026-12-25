<?php

namespace App\Support\Dashboards;

use App\Models\Clinic;
use App\Models\ClinicMembership;
use App\Models\ClinicSettingAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * How a member arranged their Dashboard, and the starting layouts the owner set
 * for everyone or for a role. It only orders, widens and hides: what may be
 * shown at all is decided by the registry's requirements, before this is read.
 *
 * Kept on `clinics.dashboard_config` as `{"layouts": {"default": {...}, "role:Doctor": {...},
 * "custom:4": {...}, "m12": {...}}}`.
 */
class DashboardPreferences
{
    public const EVERYONE = 'default';

    public const PERIODS = ['today', '7d', '30d', 'month'];

    private const LISTS = ['order', 'hidden', 'shown', 'wide'];

    /**
     * The member's own layout, else their roles' (a widget any of them shows stays shown), else the clinic's.
     *
     * @param  list<string>  $roleKeys
     * @return array{order: list<string>, hidden: list<string>, shown: list<string>, wide: list<string>, period: string|null, own: bool}
     */
    public function layout(Clinic $clinic, int $membershipId, array $roleKeys = []): array
    {
        $layouts = $this->all($clinic);
        $own = $layouts[$this->memberKey($membershipId)] ?? null;
        $roles = array_values(array_filter(array_map(fn (string $key) => $layouts[$key] ?? null, $roleKeys)));
        $layout = $own ?? ($roles !== [] ? $this->merged($roles) : ($layouts[self::EVERYONE] ?? []));

        return $this->shape($layout) + ['own' => $own !== null];
    }

    /**
     * The owner's layout stored for one target (`default`, `role:…` or `custom:…`).
     *
     * @return array{order: list<string>, hidden: list<string>, shown: list<string>, wide: list<string>, period: string|null, own: bool}
     */
    public function stored(Clinic $clinic, string $target): array
    {
        $layout = $this->all($clinic)[$target] ?? null;

        return $this->shape($layout ?? []) + ['own' => $layout !== null];
    }

    /**
     * The roles a member holds here, as the keys their default layouts are stored under.
     *
     * @return list<string>
     */
    public function roleKeys(ClinicMembership $membership, ?User $user): array
    {
        $standard = $user ? array_map(fn (string $role) => "role:{$role}", $user->getRoleNames()->all()) : [];
        $custom = $membership->customRoles()->pluck('clinic_custom_roles.id')->map(fn ($id) => "custom:{$id}")->all();

        return [...$custom, ...$standard];
    }

    /** @param  array<string, mixed>  $layout */
    public function save(Clinic $clinic, int $membershipId, array $layout): void
    {
        $this->write($clinic, $this->memberKey($membershipId), $layout);
    }

    /** Back to the starting layout. */
    public function reset(Clinic $clinic, int $membershipId): void
    {
        $this->write($clinic, $this->memberKey($membershipId), null);
    }

    /**
     * The owner's starting layout for everyone or for a role, or its removal. Recorded.
     *
     * @param  array<string, mixed>|null  $layout
     */
    public function saveDefault(Clinic $clinic, string $target, ?array $layout, ?User $actor): void
    {
        $before = $this->write($clinic, $target, $layout);

        ClinicSettingAudit::create([
            'clinic_id' => $clinic->id,
            'user_id' => $actor?->id,
            'section' => 'dashboard_layout',
            'old_values' => [$target => $before],
            'new_values' => [$target => $layout],
        ]);
    }

    private function memberKey(int $membershipId): string
    {
        return "m{$membershipId}";
    }

    /** @return array<string, array<string, mixed>> */
    private function all(Clinic $clinic): array
    {
        return Clinic::query()->whereKey($clinic->id)->value('dashboard_config')['layouts'] ?? [];
    }

    /**
     * @param  array<string, mixed>  $layout
     * @return array{order: list<string>, hidden: list<string>, shown: list<string>, wide: list<string>, period: string|null}
     */
    private function shape(array $layout): array
    {
        $shaped = [];
        foreach (self::LISTS as $key) {
            $shaped[$key] = array_values($layout[$key] ?? []);
        }

        return $shaped + ['period' => in_array($layout['period'] ?? null, self::PERIODS, true) ? $layout['period'] : null];
    }

    /**
     * @param  list<array<string, mixed>>  $layouts
     * @return array<string, mixed>
     */
    private function merged(array $layouts): array
    {
        $layouts = array_map($this->shape(...), $layouts);
        $merged = array_shift($layouts);
        foreach ($layouts as $layout) {
            $merged['hidden'] = array_values(array_intersect($merged['hidden'], $layout['hidden']));
            $merged['shown'] = array_values(array_unique([...$merged['shown'], ...$layout['shown']]));
            $merged['wide'] = array_values(array_unique([...$merged['wide'], ...$layout['wide']]));
            $merged['period'] ??= $layout['period'];
        }

        return $merged;
    }

    /**
     * Sets or removes one layout, under a row lock so two people saving at once
     * cannot lose each other's. Everything else in the column is kept.
     *
     * @param  array<string, mixed>|null  $layout
     * @return array<string, mixed>|null what was there before
     */
    private function write(Clinic $clinic, string $key, ?array $layout): ?array
    {
        return DB::transaction(function () use ($clinic, $key, $layout): ?array {
            $row = Clinic::query()->lockForUpdate()->findOrFail($clinic->id);
            $config = $row->dashboard_config ?? [];
            $before = $config['layouts'][$key] ?? null;
            if ($layout === null) {
                unset($config['layouts'][$key]);
            } else {
                $config['layouts'][$key] = $layout;
            }
            $row->forceFill(['dashboard_config' => $config])->save();

            return $before;
        });
    }
}
