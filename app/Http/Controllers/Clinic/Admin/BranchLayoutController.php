<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\Http\Controllers\Controller;
use App\Services\Clinic\BranchAccess;
use App\Services\Clinic\BranchLayout;
use App\Services\ClinicContext;
use App\Services\Reception\PatientFlowConfigService;
use App\Services\ResourceService;
use App\Services\Security\SecurityAudit;
use App\VisitPriority;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A branch's floors and special dates, and the clinic's floors and rooms switches.
 */
class BranchLayoutController extends Controller
{
    public function __construct(protected BranchAccess $access, protected BranchLayout $layout) {}

    public function storeFloor(Request $request, int $branch): RedirectResponse
    {
        $branch = $this->access->find($branch);
        $name = trim($request->validate(['name' => ['required', 'string', 'max:50']])['name']);
        $this->layout->addFloor($branch, $name);
        app(SecurityAudit::class)->record('clinic.floor_added', $branch, ['floor' => $name]);

        return back()->with('success', 'Floor added.');
    }

    public function renameFloor(Request $request, int $branch): RedirectResponse
    {
        $branch = $this->access->find($branch);
        $data = $request->validate(['from' => ['required', 'string', 'max:50'], 'to' => ['required', 'string', 'max:50']]);
        $this->layout->renameFloor($branch, $data['from'], trim($data['to']));
        app(SecurityAudit::class)->record('clinic.floor_renamed', $branch, $data);

        return back()->with('success', 'Floor renamed.');
    }

    public function floorStatus(Request $request, int $branch): RedirectResponse
    {
        $branch = $this->access->find($branch);
        $data = $request->validate(['name' => ['required', 'string', 'max:50'], 'active' => ['required', 'boolean']]);
        $this->layout->setFloorActive($branch, $data['name'], (bool) $data['active']);
        app(SecurityAudit::class)->record('clinic.floor_status', $branch, $data);

        return back()->with('success', $data['active'] ? 'Floor restored.' : 'Floor archived.');
    }

    public function destroyFloor(Request $request, int $branch): RedirectResponse
    {
        $branch = $this->access->find($branch);
        $name = $request->validate(['name' => ['required', 'string', 'max:50']])['name'];
        $this->layout->deleteFloor($branch, $name);
        app(SecurityAudit::class)->record('clinic.floor_removed', $branch, ['floor' => $name]);

        return back()->with('success', 'Floor removed.');
    }

    public function specialHours(Request $request, int $branch): RedirectResponse
    {
        $branch = $this->access->find($branch);
        $data = $request->validate([
            'days' => ['present', 'array', 'max:100'],
            'days.*.date' => ['required', 'date_format:Y-m-d', 'distinct'],
            'days.*.is_closed' => ['required', 'boolean'],
            'days.*.open_time' => ['nullable', 'required_if:days.*.is_closed,false', 'date_format:H:i'],
            'days.*.close_time' => ['nullable', 'required_if:days.*.is_closed,false', 'date_format:H:i', function (string $attribute, mixed $value, Closure $fail) use ($request) {
                $day = $request->input('days.'.explode('.', $attribute)[1], []);
                if (! filter_var($day['is_closed'] ?? false, FILTER_VALIDATE_BOOL) && $value !== null && $value <= ($day['open_time'] ?? '')) {
                    $fail('Closing time must be after opening time.');
                }
            }],
            'days.*.note' => ['nullable', 'string', 'max:80'],
        ], ['days.*.date.distinct' => 'Each date can be listed once.']);

        $this->layout->saveSpecialHours($branch, $data['days']);
        app(SecurityAudit::class)->record('clinic.special_hours', $branch, ['days' => count($data['days'])]);

        return back()->with('success', 'Special hours saved.');
    }

    /** The weekly hours of one branch, with its break on each day. */
    public function hours(Request $request, int $branch, ResourceService $resources): RedirectResponse
    {
        $branch = $this->access->find($branch);
        $data = $request->validate([
            'days' => ['required', 'array', 'max:7'],
            'days.*.day_of_week' => ['required', 'integer', 'between:0,6', 'distinct'],
            'days.*.is_closed' => ['required', 'boolean'],
            'days.*.open_time' => ['required', 'date_format:H:i'],
            'days.*.close_time' => ['required', 'date_format:H:i'],
            'days.*.break_start' => ['nullable', 'required_with:days.*.break_end', 'date_format:H:i'],
            'days.*.break_end' => ['nullable', 'required_with:days.*.break_start', 'date_format:H:i'],
        ]);

        $breaks = $this->layout->breaks($branch->id);
        foreach ($data['days'] as $index => $day) {
            $open = ! $day['is_closed'];
            $from = $day['break_start'] ?? null;
            $to = $day['break_end'] ?? null;
            if ($open && $day['close_time'] <= $day['open_time']) {
                throw ValidationException::withMessages(["days.{$index}.close_time" => 'Closing time must be after opening time.']);
            }
            if ($open && $from && ($to <= $from || $from <= $day['open_time'] || $to >= $day['close_time'])) {
                throw ValidationException::withMessages(["days.{$index}.break_end" => 'A break starts after opening and ends before closing.']);
            }
            $breaks[(int) $day['day_of_week']] = $open && $from ? [$from, $to] : null;
        }

        DB::transaction(function () use ($branch, $data, $breaks, $resources) {
            foreach ($data['days'] as $day) {
                $resources->setOperatingHours($branch, (int) $day['day_of_week'], $day['open_time'], $day['close_time'], (bool) $day['is_closed']);
            }
            $this->layout->saveBreaks($branch, $breaks);
        });
        app(SecurityAudit::class)->record('clinic.branch_hours', $branch, ['days' => count($data['days'])]);

        return back()->with('success', 'Working hours saved.');
    }

    /** How this branch's queue differs from the clinic's choice; "own" off removes the difference. */
    public function queue(Request $request, int $branch): RedirectResponse
    {
        $branch = $this->access->find($branch);
        $data = $request->validate([
            'own' => ['required', 'boolean'],
            'priority' => ['required_if:own,true', 'boolean'],
            'priorities' => ['sometimes', 'array'],
            'priorities.*' => ['string', Rule::enum(VisitPriority::class)],
            'queue' => ['required_if:own,true', 'boolean'],
            'show_fee' => ['required_if:own,true', 'boolean'],
        ]);

        $this->layout->saveCheckInOverride($branch, $data['own'] ? [
            'priority' => (bool) $data['priority'],
            'priorities' => array_values(array_unique([VisitPriority::Normal->value, ...($data['priorities'] ?? [])])),
            'queue' => (bool) $data['queue'],
            'show_fee' => (bool) $data['show_fee'],
        ] : []);
        app(SecurityAudit::class)->record('clinic.branch_queue', $branch, ['own' => (bool) $data['own']]);

        return back()->with('success', $data['own'] ? 'Queue choices saved for this branch.' : 'This branch now follows the clinic.');
    }

    /** Which parts of a layout the clinic uses. Switching one off hides it; nothing is deleted. */
    public function structure(Request $request, ClinicContext $context, PatientFlowConfigService $flow): RedirectResponse
    {
        $this->access->authorizeClinicWide();
        $data = $request->validate(['floors_enabled' => ['required', 'boolean'], 'rooms_enabled' => ['required', 'boolean']]);

        $clinic = $context->clinic();
        $flow->setFloorsEnabled($clinic, (bool) $data['floors_enabled'], $request->user());
        $flow->update($clinic->refresh(), ['rooms_enabled' => (bool) $data['rooms_enabled']], $request->user());

        return back()->with('success', 'Layout choices saved.');
    }
}
