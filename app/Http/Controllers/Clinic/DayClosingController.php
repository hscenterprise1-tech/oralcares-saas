<?php

namespace App\Http\Controllers\Clinic;

use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\DailyCashClosing;
use App\Services\Billing\DayClosing;
use App\Services\ClinicContext;
use App\Services\OwnerMode\OwnerMode;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Closing the day: the ledger's figures for a day at the working branch, the
 * cash counted against them, and the review of a closing. Each action has its
 * own permission on the route (`day_closing.view`, `.perform`, `.approve`); the
 * branch is the member's own.
 */
class DayClosingController extends Controller
{
    public function __construct(protected ClinicContext $clinicContext, protected DayClosing $closing, protected OwnerMode $ownerMode) {}

    public function show(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json($this->summary($request, $data['date'] ?? null));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'counted_cash' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'notes' => ['nullable', 'string', 'max:500'],
            'opening_cash' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);
        [$clinic, $branch] = $this->scope();

        return $this->attempt(function () use ($request, $data, $clinic, $branch) {
            $closed = $this->closing->close($clinic, $branch, $data['date'], (float) $data['counted_cash'], $data['notes'] ?? null, $this->clinicContext->currentEmployee(), (float) ($data['opening_cash'] ?? 0));

            return response()->json(['message' => 'Day closed.', 'closing' => $closed, 'summary' => $this->summary($request, $data['date'])], 201);
        });
    }

    public function approve(Request $request, int $closing): JsonResponse
    {
        $row = $this->reviewable($request, $closing, 'approve');

        return $this->attempt(function () use ($request, $row) {
            $this->closing->approve($row, $this->clinicContext->currentEmployee(), $this->ownerMode->isOwner());

            return response()->json(['message' => 'Closing approved.', 'summary' => $this->summary($request, $row->business_date->toDateString())]);
        });
    }

    public function reopen(Request $request, int $closing): JsonResponse
    {
        $row = $this->reviewable($request, $closing, 'reopen');
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Say why the day is being reopened.']);

        return $this->attempt(function () use ($request, $row, $data) {
            $this->closing->reopen($row, $this->clinicContext->currentEmployee(), $data['reason']);

            return response()->json(['message' => 'Day reopened.', 'summary' => $this->summary($request, $row->business_date->toDateString())]);
        });
    }

    public function correct(Request $request, int $closing): JsonResponse
    {
        $row = $this->reviewable($request, $closing, 'correct');
        $data = $request->validate([
            'counted_cash' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'opening_cash' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'notes' => ['nullable', 'string', 'max:500'],
            'reason' => ['required', 'string', 'max:255'],
        ], ['reason.required' => 'Say why the closing is being corrected.']);

        return $this->attempt(function () use ($request, $row, $data) {
            $this->closing->correct($row, (float) $data['counted_cash'], (float) ($data['opening_cash'] ?? 0), $data['notes'] ?? null, $data['reason']);

            return response()->json(['message' => 'Closing corrected.', 'summary' => $this->summary($request, $row->business_date->toDateString())]);
        });
    }

    /**
     * A closing of this clinic at the working branch. Reviewing is a money
     * decision: the owner acts in Owner Mode and a Clinic Admin confirms their
     * password, as for a refund.
     */
    private function reviewable(Request $request, int $id, string $action): DailyCashClosing
    {
        [$clinic, $branch] = $this->scope();
        $row = DailyCashClosing::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)->findOrFail($id);
        $this->ownerMode->requireForSensitiveAction($request->user(), "billing.day_closing.{$action}", OwnerMode::STANDARD, ['closing_id' => $row->id, 'branch_id' => $branch->id]);

        return $row;
    }

    /**
     * The day's figures with what this member may do next, and where.
     *
     * @return array<string, mixed>
     */
    private function summary(Request $request, ?string $date): array
    {
        [$clinic, $branch] = $this->scope();
        $summary = $this->closing->summary($clinic, $branch, $date);
        $user = $request->user();
        $closing = $summary['closing'];
        $reviews = $closing !== null && $closing['status'] !== 'reopened' && $user->hasClinicPermission(ClinicPermission::DayClosingApprove);
        $link = fn (string $name) => route("clinic.reception.day-closing.{$name}", ['closing' => $closing['id']], false);
        // Only the owner approves a day they closed themselves.
        $own = $reviews && ! $this->ownerMode->isOwner() && $closing['by_id'] !== null && $closing['by_id'] === $this->clinicContext->currentEmployee()?->id;

        return $summary + [
            'can' => ['perform' => $user->hasClinicPermission(ClinicPermission::DayClosingPerform)],
            'review' => $reviews ? [
                'approve' => $closing['status'] === 'closed' && ! $own ? $link('approve') : null,
                'correct' => $link('correct'),
                'reopen' => $link('reopen'),
            ] : null,
        ];
    }

    /** @return array{0: Clinic, 1: Branch} */
    private function scope(): array
    {
        return [$this->clinicContext->clinic() ?? abort(403), $this->clinicContext->requireBranch()];
    }

    /** @param  \Closure(): JsonResponse  $action */
    private function attempt(\Closure $action): JsonResponse
    {
        try {
            return $action();
        } catch (DomainException|InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['counted_cash' => [$e->getMessage()]]], 422);
        }
    }
}
