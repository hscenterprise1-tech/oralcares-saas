<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicQueue;
use App\Models\ClinicQueueItem;
use App\Models\ClinicRoom;
use App\Services\Patient\ClinicSpecialties;
use App\Services\Reception\PatientFlowConfigService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Where a patient goes: the room and floor of their visit. Both are optional.
 * A clinic with rooms derives the floor from the room; a clinic without rooms
 * may place a doctor straight on a floor; a clinic with neither gets nothing.
 * Nothing here ever stops a check-in.
 */
class QueueRoutingService
{
    public function __construct(
        protected PatientFlowConfigService $flowConfig,
        protected ClinicSpecialties $specialties,
    ) {}

    /**
     * Route patient queue step to target floors and specialized departments.
     */
    public function routePatient(ClinicQueueItem $item, ?string $floor, ?string $department = null): void
    {
        $item->update([
            'current_floor' => $floor,
            ...($department === null ? [] : ['current_department' => $department]),
        ]);
    }

    /**
     * Floors are a Dental feature: off for a clinic whose specialties are set
     * and do not include dentistry, or that has switched floors off.
     */
    public function floorsOffered(Clinic $clinic): bool
    {
        $keys = $this->specialties->activeKeys($clinic);

        return ($keys === [] || in_array('dental', $keys, true)) && $this->flowConfig->floorsEnabled($clinic);
    }

    /**
     * Each doctor's usual room and floor at one branch. Rooms count only while
     * the clinic uses them. The floor is the room's; a room with no floor, or
     * no room at all, falls back to the doctor's own floor.
     *
     * @param  iterable<int>  $doctorIds
     * @return Collection<int, array{room_id: int|null, room: string|null, floor: string|null}>
     */
    public function placements(Clinic $clinic, Branch $branch, iterable $doctorIds): Collection
    {
        $ids = collect($doctorIds)->filter()->map(fn ($id) => (int) $id)->unique()->values();

        if ($ids->isEmpty() || $branch->clinic_id !== $clinic->id) {
            return collect();
        }

        $offered = $this->floorsOffered($clinic);
        $rooms = $this->flowConfig->roomsEnabled($clinic)
            ? DB::table('clinic_employee_rooms as er')->join('clinic_rooms as r', 'r.id', '=', 'er.clinic_room_id')
                ->whereIn('er.clinic_employee_id', $ids)->where('r.branch_id', $branch->id)->where('r.is_active', true)
                ->orderBy('r.name')->orderBy('r.id')
                ->get(['er.clinic_employee_id as doctor_id', 'r.id', 'r.name', 'r.floor'])
                ->unique('doctor_id')->keyBy('doctor_id')
            : collect();
        $floors = $offered
            ? DB::table('clinic_employee_floors')->whereIn('clinic_employee_id', $ids)->where('branch_id', $branch->id)->pluck('floor', 'clinic_employee_id')
            : collect();

        return $ids->mapWithKeys(function (int $id) use ($rooms, $floors, $offered) {
            $room = $rooms->get($id);

            return [$id => [
                'room_id' => $room ? (int) $room->id : null,
                'room' => $room?->name,
                'floor' => $offered ? (($room?->floor ?: null) ?? $floors->get($id)) : null,
            ]];
        });
    }

    /**
     * The room and floor of one queue entry: the booked room when the booking
     * has one, else the doctor's. A booked room other than the doctor's own
     * never borrows the doctor's floor.
     *
     * @return array{room: string|null, floor: string|null}
     */
    public function placementFor(ClinicQueueItem $item): array
    {
        $none = ['room' => null, 'floor' => null];
        $queue = ClinicQueue::withoutGlobalScopes()->find($item->clinic_queue_id);
        $clinic = $queue ? Clinic::query()->withoutGlobalScopes()->find($queue->clinic_id) : null;
        $branch = $queue ? Branch::query()->withoutGlobalScopes()->find($queue->branch_id) : null;

        if (! $clinic || ! $branch || $branch->clinic_id !== $clinic->id) {
            return $none;
        }

        $mine = $this->placements($clinic, $branch, [$item->doctor_id])->get((int) $item->doctor_id);
        $roomId = $item->appointment_id && $this->flowConfig->roomsEnabled($clinic)
            ? Appointment::withoutGlobalScopes()->whereKey($item->appointment_id)->where('clinic_id', $clinic->id)->value('room_id')
            : null;
        $booked = $roomId ? ClinicRoom::query()->whereKey($roomId)->where('branch_id', $branch->id)->first() : null;

        if (! $booked || ($mine && $mine['room_id'] === $booked->id)) {
            return $mine ? ['room' => $mine['room'], 'floor' => $mine['floor']] : $none;
        }

        return ['room' => $booked->name, 'floor' => $this->floorsOffered($clinic) ? ($booked->floor ?: null) : null];
    }

    /**
     * Store the floor on the queue entry, when there is one to store or an old
     * one to clear.
     */
    public function place(ClinicQueueItem $item): void
    {
        $floor = $this->placementFor($item)['floor'];

        if ($floor !== $item->current_floor) {
            $this->routePatient($item, $floor);
        }
    }
}
