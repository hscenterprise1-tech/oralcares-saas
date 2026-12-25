<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\ClinicEmployee;
use App\Models\ClinicRoom;
use App\Services\Clinic\BranchAccess;
use App\Services\Clinic\BranchLayout;
use App\Services\ClinicContext;
use App\Services\QueueRoutingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoomController extends Controller
{
    /** Rooms, chairs and where doctors sit are managed on the branch itself. */
    public function index(BranchAccess $access): RedirectResponse
    {
        $branch = $access->query()->orderByDesc('branches.is_main')->orderBy('branches.name')->first();

        return $branch
            ? redirect()->route('admin.branches.show', ['branch' => $branch->id, 'section' => 'rooms'])
            : redirect()->route('admin.branches.index');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, ClinicContext $context): RedirectResponse
    {
        $branchIds = app(BranchAccess::class)->ids();

        $validated = $request->validate([
            'branch_id' => ['required', Rule::in($branchIds)],
            'name' => ['required', 'string', 'max:255'],
            'key' => [
                'required',
                'string',
                'max:50',
                Rule::unique('clinic_rooms')->where(function ($query) use ($request) {
                    return $query->where('branch_id', $request->input('branch_id'));
                }),
            ],
            'type' => ['required', 'string', 'max:50'],
            'floor' => ['nullable', 'string', 'max:50'],
            'is_active' => ['boolean'],
        ]);

        $validated = [...$validated, ...$this->placedInside($request, $validated)];
        $this->assertFloorInUse($validated);

        ClinicRoom::create($validated);

        return back(fallback: route('admin.rooms.index'))->with('success', 'Room created successfully.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ClinicRoom $room, ClinicContext $context): RedirectResponse
    {
        $branchIds = app(BranchAccess::class)->ids();

        // Ensure the room belongs to a valid branch
        if (! in_array($room->branch_id, $branchIds)) {
            abort(403);
        }

        $validated = $request->validate([
            'branch_id' => ['required', Rule::in($branchIds)],
            'name' => ['required', 'string', 'max:255'],
            'key' => [
                'required',
                'string',
                'max:50',
                Rule::unique('clinic_rooms')->ignore($room->id)->where(function ($query) use ($request) {
                    return $query->where('branch_id', $request->input('branch_id'));
                }),
            ],
            'type' => ['required', 'string', 'max:50'],
            'floor' => ['nullable', 'string', 'max:50'],
            'is_active' => ['boolean'],
        ]);

        $validated = [...$validated, ...$this->placedInside($request, $validated, $room)];
        $this->assertFloorInUse($validated, $room);

        // An appointment's room is part of its branch's record.
        if ((int) $validated['branch_id'] !== (int) $room->branch_id && $this->hasAppointments($room)) {
            throw ValidationException::withMessages(['branch_id' => 'This room has appointments, so it stays at its branch. Switch it off and add a new one there.']);
        }

        DB::transaction(function () use ($room, $validated) {
            $room->update($validated);
            // Chairs inside a room move floors with it, and leave it if it stops being a room.
            if (ClinicRoom::supportsNesting()) {
                ClinicRoom::query()->where('parent_id', $room->id)
                    ->update($room->type === 'chair' || $room->wasChanged('branch_id') ? ['parent_id' => null] : ['floor' => $room->floor]);
            }
        });

        return back(fallback: route('admin.rooms.index'))->with('success', 'Room updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ClinicRoom $room, ClinicContext $context): RedirectResponse
    {
        $branchIds = app(BranchAccess::class)->ids();

        if (! in_array($room->branch_id, $branchIds)) {
            abort(403);
        }

        if ($this->hasAppointments($room)) {
            return back()->with('error', "{$room->name} has appointments on record and cannot be deleted. Switch it off instead.");
        }

        $room->delete();

        return back(fallback: route('admin.rooms.index'))->with('success', 'Room deleted successfully.');
    }

    /**
     * A doctor's floor and room at one branch. Both optional; sending one
     * empty clears it. The room must be an active one of that branch.
     */
    public function placement(Request $request, ClinicEmployee $employee, ClinicContext $context, QueueRoutingService $routing): RedirectResponse
    {
        $clinic = $context->clinic();
        abort_unless($employee->clinic_id === $clinic->id && $employee->practitionerProfile()->withoutGlobalScopes()->exists(), 404);
        abort_unless($routing->floorsOffered($clinic), 403, 'Floors are a Dental feature.');

        $branchId = (int) $request->validate([
            'branch_id' => ['required', 'integer', Rule::in(app(BranchAccess::class)->ids())],
        ])['branch_id'];
        $placedAt = DB::table('clinic_employee_branches')->where('clinic_employee_id', $employee->id)->pluck('branch_id');
        abort_unless($placedAt->isEmpty() || $placedAt->contains($branchId), 422, 'This doctor does not work at that branch.');

        $validated = $request->validate([
            'floor' => ['nullable', 'string', 'max:50'],
            'room_id' => ['nullable', 'integer', Rule::exists('clinic_rooms', 'id')->where('branch_id', $branchId)->where('is_active', true)],
        ]);

        if (filled($validated['floor'] ?? null) && app(BranchLayout::class)->isArchivedFloor($branchId, $validated['floor'])) {
            throw ValidationException::withMessages(['floor' => 'That floor is archived.']);
        }

        DB::transaction(function () use ($request, $employee, $branchId, $validated) {
            if ($request->exists('floor')) {
                $key = ['clinic_employee_id' => $employee->id, 'branch_id' => $branchId];
                if (blank($validated['floor'] ?? null)) {
                    DB::table('clinic_employee_floors')->where($key)->delete();
                } else {
                    DB::table('clinic_employee_floors')->upsert([[...$key, 'floor' => trim($validated['floor']), 'created_at' => now(), 'updated_at' => now()]], array_keys($key), ['floor', 'updated_at']);
                }
            }

            if ($request->exists('room_id')) {
                $employee->rooms()->detach(ClinicRoom::where('branch_id', $branchId)->pluck('id')->all());
                if (! empty($validated['room_id'])) {
                    $employee->rooms()->attach((int) $validated['room_id']);
                }
            }
        });

        return back(fallback: route('admin.rooms.index'))->with('success', "Saved where {$employee->name} sits.");
    }

    /**
     * The room a chair sits in, which also decides its floor. Only a chair can
     * be inside something, and only inside a room of the same branch.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function placedInside(Request $request, array $data, ?ClinicRoom $room = null): array
    {
        if (! $request->exists('parent_id') || ! ClinicRoom::supportsNesting()) {
            return [];
        }
        if (blank($request->input('parent_id'))) {
            return ['parent_id' => null];
        }

        $parent = ClinicRoom::query()->where('branch_id', $data['branch_id'])->where('type', '!=', 'chair')
            ->when($room, fn ($query) => $query->whereKeyNot($room->id))->find((int) $request->input('parent_id'));

        if ($data['type'] !== 'chair' || ! $parent) {
            throw ValidationException::withMessages(['parent_id' => 'A chair can sit inside a room of the same branch.']);
        }

        return ['parent_id' => $parent->id, 'floor' => $parent->floor];
    }

    private function hasAppointments(ClinicRoom $room): bool
    {
        return Appointment::withoutGlobalScopes()->where('room_id', $room->id)->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertFloorInUse(array $data, ?ClinicRoom $room = null): void
    {
        $floor = $data['floor'] ?? null;
        if (filled($floor) && $floor !== $room?->floor && app(BranchLayout::class)->isArchivedFloor((int) $data['branch_id'], $floor)) {
            throw ValidationException::withMessages(['floor' => 'That floor is archived.']);
        }
    }
}
