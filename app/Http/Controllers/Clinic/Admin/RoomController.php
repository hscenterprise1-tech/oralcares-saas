<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\Http\Controllers\Concerns\LinksInfrastructurePages;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\ClinicEmployee;
use App\Models\ClinicRoom;
use App\Services\ClinicContext;
use App\Services\QueueRoutingService;
use App\Services\Reception\PatientFlowConfigService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RoomController extends Controller
{
    use LinksInfrastructurePages;

    /**
     * Display a listing of the resource.
     */
    public function index(ClinicContext $context, QueueRoutingService $routing, PatientFlowConfigService $flow): Response
    {
        $clinicId = $context->clinic()->id;

        $branches = Branch::where('clinic_id', $clinicId)->orderBy('name')->get(['id', 'name']);

        $rooms = ClinicRoom::whereIn('branch_id', $branches->pluck('id'))
            ->with('branch:id,name')
            ->orderBy('name')
            ->get()
            ->map(fn (ClinicRoom $room) => [
                'id' => $room->id,
                'branch_id' => $room->branch_id,
                'branch_name' => $room->branch?->name,
                'name' => $room->name,
                'key' => $room->key,
                'type' => $room->type,
                'floor' => $room->floor,
                'is_active' => $room->is_active,
            ]);

        $floorsOffered = $routing->floorsOffered($context->clinic());

        return Inertia::render('ClinicPortal/Admin/Rooms', [
            'links' => $this->links(),
            'rooms' => $rooms,
            'branches' => $branches,
            'floorsOffered' => $floorsOffered,
            'roomsEnabled' => $flow->roomsEnabled($context->clinic()),
            // Where each doctor sits: optional, and empty for a clinic that sets neither.
            'doctors' => $floorsOffered ? $this->doctorPlacements($clinicId, $branches->pluck('id')->all()) : [],
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, ClinicContext $context): RedirectResponse
    {
        $clinicId = $context->clinic()->id;
        $branchIds = Branch::where('clinic_id', $clinicId)->pluck('id')->toArray();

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

        ClinicRoom::create($validated);

        return redirect()->route('admin.rooms.index')->with('success', 'Room created successfully.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ClinicRoom $room, ClinicContext $context): RedirectResponse
    {
        $clinicId = $context->clinic()->id;
        $branchIds = Branch::where('clinic_id', $clinicId)->pluck('id')->toArray();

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

        $room->update($validated);

        return redirect()->route('admin.rooms.index')->with('success', 'Room updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ClinicRoom $room, ClinicContext $context): RedirectResponse
    {
        $clinicId = $context->clinic()->id;
        $branchIds = Branch::where('clinic_id', $clinicId)->pluck('id')->toArray();

        if (! in_array($room->branch_id, $branchIds)) {
            abort(403);
        }

        $room->delete();

        return redirect()->route('admin.rooms.index')->with('success', 'Room deleted successfully.');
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
            'branch_id' => ['required', 'integer', Rule::in(Branch::where('clinic_id', $clinic->id)->pluck('id')->all())],
        ])['branch_id'];
        $placedAt = DB::table('clinic_employee_branches')->where('clinic_employee_id', $employee->id)->pluck('branch_id');
        abort_unless($placedAt->isEmpty() || $placedAt->contains($branchId), 422, 'This doctor does not work at that branch.');

        $validated = $request->validate([
            'floor' => ['nullable', 'string', 'max:50'],
            'room_id' => ['nullable', 'integer', Rule::exists('clinic_rooms', 'id')->where('branch_id', $branchId)->where('is_active', true)],
        ]);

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

        return redirect()->route('admin.rooms.index')->with('success', "Saved where {$employee->name} sits.");
    }

    /**
     * Every active doctor at each branch they work at, with what is set now.
     *
     * @param  list<int>  $branchIds
     * @return list<array{id: int, name: string, branch_id: int, floor: string|null, room_id: int|null}>
     */
    private function doctorPlacements(int $clinicId, array $branchIds): array
    {
        $doctors = ClinicEmployee::withoutGlobalScopes()->where('clinic_id', $clinicId)->where('status', 'active')
            ->whereHas('practitionerProfile', fn ($q) => $q->withoutGlobalScopes())->with('branches:id')->orderBy('name')->get();
        $floors = DB::table('clinic_employee_floors')->whereIn('branch_id', $branchIds)->get()->keyBy(fn ($row) => $row->clinic_employee_id.':'.$row->branch_id);
        $rooms = DB::table('clinic_employee_rooms as er')->join('clinic_rooms as r', 'r.id', '=', 'er.clinic_room_id')
            ->whereIn('r.branch_id', $branchIds)->where('r.is_active', true)->orderBy('r.name')->orderBy('r.id')
            ->get(['er.clinic_employee_id', 'r.branch_id', 'r.id'])->unique(fn ($row) => $row->clinic_employee_id.':'.$row->branch_id)
            ->keyBy(fn ($row) => $row->clinic_employee_id.':'.$row->branch_id);

        return collect($branchIds)->flatMap(fn (int $branchId) => $doctors
            ->filter(fn (ClinicEmployee $doctor) => $doctor->branches->isEmpty() || $doctor->branches->contains('id', $branchId))
            ->map(fn (ClinicEmployee $doctor) => [
                'id' => $doctor->id,
                'name' => $doctor->name,
                'branch_id' => $branchId,
                'floor' => $floors->get($doctor->id.':'.$branchId)?->floor,
                'room_id' => ($room = $rooms->get($doctor->id.':'.$branchId)) ? (int) $room->id : null,
                'url' => route('admin.rooms.placement', $doctor->id),
            ]))->values()->all();
    }
}
