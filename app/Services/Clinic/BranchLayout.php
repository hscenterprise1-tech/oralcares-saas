<?php

namespace App\Services\Clinic;

use App\Models\Branch;
use App\Models\BranchSetting;
use App\Models\ClinicRoom;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What a branch keeps about itself beside its own columns: its floors, its
 * manager and email, and dates with different opening hours. Stored in
 * `branch_settings`.
 *
 * A floor is a name. Rooms and doctors store that name, so renaming a floor
 * renames it there too, in one transaction. Queue entries keep the floor they
 * were given at the time. An archived floor is no longer offered.
 */
class BranchLayout
{
    private const GROUP = 'layout';

    /**
     * Every floor known at each branch: the ones set up here and any already
     * written on a room or a doctor.
     *
     * @param  list<int>  $branchIds
     * @return array<int, list<array{name: string, active: bool, rooms: int, doctors: int}>>
     */
    public function floors(array $branchIds): array
    {
        if ($branchIds === []) {
            return [];
        }

        $saved = BranchSetting::query()->whereIn('branch_id', $branchIds)->where('group', self::GROUP)->where('key', 'floors')
            ->get()->keyBy('branch_id');
        $rooms = ClinicRoom::query()->whereIn('branch_id', $branchIds)->where('is_active', true)->whereNotNull('floor')
            ->selectRaw('branch_id, floor, count(*) as total')->groupBy('branch_id', 'floor')->toBase()->get()->groupBy('branch_id');
        $doctors = DB::table('clinic_employee_floors')->whereIn('branch_id', $branchIds)
            ->selectRaw('branch_id, floor, count(*) as total')->groupBy('branch_id', 'floor')->get()->groupBy('branch_id');

        $floors = [];
        foreach ($branchIds as $branchId) {
            $byName = [];
            foreach ((array) ($saved->get($branchId)?->value ?? []) as $floor) {
                $byName[$floor['name']] = ['name' => (string) $floor['name'], 'active' => (bool) ($floor['active'] ?? true), 'rooms' => 0, 'doctors' => 0];
            }
            foreach (['rooms' => $rooms, 'doctors' => $doctors] as $kind => $rows) {
                foreach ($rows->get($branchId, collect()) as $row) {
                    $byName[$row->floor] ??= ['name' => (string) $row->floor, 'active' => true, 'rooms' => 0, 'doctors' => 0];
                    $byName[$row->floor][$kind] = (int) $row->total;
                }
            }
            $floors[$branchId] = array_values($byName);
        }

        return $floors;
    }

    public function isArchivedFloor(int $branchId, string $name): bool
    {
        return collect($this->floors([$branchId])[$branchId])->contains(fn (array $floor) => ! $floor['active'] && $this->same($floor['name'], $name));
    }

    public function addFloor(Branch $branch, string $name): void
    {
        $this->change($branch, function (array $floors) use ($name) {
            $this->assertNewName($floors, $name);

            return [...$floors, ['name' => $name, 'active' => true]];
        });
    }

    public function renameFloor(Branch $branch, string $from, string $to): void
    {
        $this->change($branch, function (array $floors) use ($branch, $from, $to) {
            $index = $this->find($floors, $from);
            if (! $this->same($from, $to)) {
                $this->assertNewName($floors, $to);
            }
            $floors[$index]['name'] = $to;
            ClinicRoom::query()->where('branch_id', $branch->id)->where('floor', $from)->update(['floor' => $to]);
            DB::table('clinic_employee_floors')->where('branch_id', $branch->id)->where('floor', $from)->update(['floor' => $to, 'updated_at' => now()]);

            return $floors;
        });
    }

    /** Archiving is refused while a room in use or a doctor is still on the floor. */
    public function setFloorActive(Branch $branch, string $name, bool $active): void
    {
        $this->change($branch, function (array $floors) use ($name, $active) {
            $index = $this->find($floors, $name);
            if (! $active && ($floors[$index]['rooms'] > 0 || $floors[$index]['doctors'] > 0)) {
                throw ValidationException::withMessages(['floor' => "{$name} still has rooms or doctors on it. Move them first."]);
            }
            $floors[$index]['active'] = $active;

            return $floors;
        });
    }

    /** Removing is refused while any room, switched off or not, or a doctor is still on the floor. */
    public function deleteFloor(Branch $branch, string $name): void
    {
        $this->change($branch, function (array $floors) use ($branch, $name) {
            $index = $this->find($floors, $name);
            $stored = $floors[$index]['name'];
            if ($floors[$index]['doctors'] > 0 || ClinicRoom::query()->where('branch_id', $branch->id)->where('floor', $stored)->exists()) {
                throw ValidationException::withMessages(['floor' => "{$stored} still has rooms or doctors on it. Move them first."]);
            }
            unset($floors[$index]);

            return $floors;
        });
    }

    /**
     * @return array{manager_employee_id: int|null, email: string|null}
     */
    public function contact(int $branchId): array
    {
        $value = (array) ($this->read($branchId, 'contact') ?? []);

        return ['manager_employee_id' => isset($value['manager_employee_id']) ? (int) $value['manager_employee_id'] : null, 'email' => $value['email'] ?? null];
    }

    /**
     * @param  array{manager_employee_id?: int|null, email?: string|null}  $changes
     */
    public function saveContact(Branch $branch, array $changes): void
    {
        if ($changes !== []) {
            $this->write($branch->id, 'contact', [...$this->contact($branch->id), ...$changes]);
        }
    }

    /**
     * Dates when the branch keeps different hours, earliest first.
     *
     * @return list<array{date: string, is_closed: bool, open_time: string|null, close_time: string|null, note: string|null}>
     */
    public function specialHours(int $branchId): array
    {
        return array_values((array) ($this->read($branchId, 'special_hours') ?? []));
    }

    /**
     * @return array{date: string, is_closed: bool, open_time: string|null, close_time: string|null, note: string|null}|null
     */
    public function specialHoursOn(int $branchId, CarbonInterface|string $date): ?array
    {
        $day = $date instanceof CarbonInterface ? $date->toDateString() : $date;

        return collect($this->specialHours($branchId))->firstWhere('date', $day);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function saveSpecialHours(Branch $branch, array $rows): void
    {
        $this->write($branch->id, 'special_hours', collect($rows)->map(function (array $row) {
            $closed = (bool) ($row['is_closed'] ?? false);

            return [
                'date' => $row['date'],
                'is_closed' => $closed,
                'open_time' => $closed ? null : $row['open_time'],
                'close_time' => $closed ? null : $row['close_time'],
                'note' => $row['note'] ?? null,
            ];
        })->sortBy('date')->values()->all());
    }

    /**
     * The branch's own break on each weekday (0 = Sunday). A day that is absent
     * follows the clinic's break; a day saved as null has none.
     *
     * @return array<int, array{0: string, 1: string}|null>
     */
    public function breaks(int $branchId): array
    {
        return (array) ($this->read($branchId, 'breaks') ?? []);
    }

    /**
     * The break that applies on a weekday, or null.
     *
     * @param  array{break_start: string|null, break_end: string|null}  $clinic
     * @param  array<int, array{0: string, 1: string}|null>  $own
     * @return array{0: string, 1: string}|null
     */
    public function breakOn(array $own, array $clinic, int $weekday): ?array
    {
        if (array_key_exists($weekday, $own)) {
            return $own[$weekday];
        }

        return $clinic['break_start'] ? [$clinic['break_start'], $clinic['break_end']] : null;
    }

    /**
     * @param  array<int, array{0: string, 1: string}|null>  $breaks
     */
    public function saveBreaks(Branch $branch, array $breaks): void
    {
        $this->write($branch->id, 'breaks', $breaks);
    }

    /**
     * What this branch does differently at check-in; empty follows the clinic.
     *
     * @return array{priority?: bool, priorities?: list<string>, queue?: bool, show_fee?: bool}
     */
    public function checkInOverride(int $branchId): array
    {
        return (array) ($this->read($branchId, 'check_in') ?? []);
    }

    /**
     * @param  array<string, mixed>  $override
     */
    public function saveCheckInOverride(Branch $branch, array $override): void
    {
        $this->write($branch->id, 'check_in', $override);
    }

    private function change(Branch $branch, callable $change): void
    {
        DB::transaction(function () use ($branch, $change) {
            Branch::withoutGlobalScopes()->whereKey($branch->id)->lockForUpdate()->first(['id']);
            $floors = $change($this->floors([$branch->id])[$branch->id]);
            $this->write($branch->id, 'floors', array_map(fn (array $floor) => ['name' => $floor['name'], 'active' => $floor['active']], array_values($floors)));
        });
    }

    /**
     * @param  list<array{name: string}>  $floors
     */
    private function find(array $floors, string $name): int
    {
        foreach ($floors as $index => $floor) {
            if ($this->same($floor['name'], $name)) {
                return $index;
            }
        }

        throw ValidationException::withMessages(['floor' => 'That floor is not at this branch.']);
    }

    /**
     * @param  list<array{name: string}>  $floors
     */
    private function assertNewName(array $floors, string $name): void
    {
        if (collect($floors)->contains(fn (array $floor) => $this->same($floor['name'], $name))) {
            throw ValidationException::withMessages(['floor' => "This branch already has a floor called {$name}."]);
        }
    }

    private function same(string $a, string $b): bool
    {
        return mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }

    private function read(int $branchId, string $key): mixed
    {
        return BranchSetting::query()->where('branch_id', $branchId)->where('group', self::GROUP)->where('key', $key)->first()?->value;
    }

    private function write(int $branchId, string $key, mixed $value): void
    {
        BranchSetting::query()->updateOrCreate(['branch_id' => $branchId, 'group' => self::GROUP, 'key' => $key], ['value' => $value]);
    }
}
