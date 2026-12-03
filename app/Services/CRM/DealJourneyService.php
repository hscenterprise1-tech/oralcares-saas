<?php

namespace App\Services\CRM;

use App\ActivityType;
use App\LeadStatus;
use App\Models\CompanySubscription;
use App\Models\Lead;
use App\Models\Organization;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * The deal's whole story in one place: where it has been, where it is, and —
 * once it has ended — how it ended.
 *
 * Three things the deal page lacked. It showed the current stage's panel and
 * nothing about the road behind it; a Won deal showed the quotation it was won
 * on and nothing about the customer it became; and a Lost deal showed a banner.
 */
class DealJourneyService
{
    /** The six steps of the pipeline, in order. */
    private const STEPS = [
        ['key' => 'inflow', 'label' => 'New'],
        ['key' => 'contacted', 'label' => 'Contacted'],
        ['key' => 'demo', 'label' => 'Demo'],
        ['key' => 'trial', 'label' => 'Trial'],
        ['key' => 'closing', 'label' => 'Closing'],
        ['key' => 'won', 'label' => 'Won'],
    ];

    /** Which step each status belongs to. */
    private const STEP_OF = [
        'new' => 0, 'assigned' => 0, 'contacted' => 1,
        'demo_scheduled' => 2, 'demo_completed' => 2,
        'trial_active' => 3,
        'negotiation' => 4, 'quotation_sent' => 4, 'quotation_approved' => 4, 'payment_received' => 4,
        'won' => 5,
    ];

    /**
     * Every step with whether it is behind the deal, current, or ahead, and the date it happened.
     *
     * @return list<array{key: string, label: string, state: string, date: string|null, detail: string|null}>
     */
    public function path(Lead $lead): array
    {
        $status = $lead->status instanceof LeadStatus ? $lead->status->value : (string) $lead->status;
        $isLost = $status === LeadStatus::Lost->value;
        $current = self::STEP_OF[$status] ?? $this->furthestStep($lead);

        $firstTouch = $lead->activities()
            ->whereIn('type', [ActivityType::Call->value, ActivityType::WhatsApp->value, ActivityType::Email->value, ActivityType::Meeting->value])
            ->min('created_at');
        $demo = $lead->demos()->orderBy('scheduled_at')->first();
        $trial = $lead->trials()->orderBy('start_date')->first();
        $quotation = $lead->quotations()->orderBy('created_at')->first();
        $wonAt = $status === LeadStatus::Won->value ? $lead->stage_entered_at : null;

        $dates = [
            'inflow' => [$lead->created_at, $lead->source ? (Lead::sources()[$lead->source] ?? Str::headline((string) $lead->source)) : null],
            'contacted' => [$firstTouch ? Carbon::parse($firstTouch) : null, null],
            'demo' => [$demo?->scheduled_at, $demo ? Str::headline((string) ($demo->status instanceof \BackedEnum ? $demo->status->value : $demo->status)) : null],
            'trial' => [$trial?->start_date, $trial ? Str::headline((string) ($trial->status instanceof \BackedEnum ? $trial->status->value : $trial->status)) : null],
            'closing' => [$quotation?->created_at, $quotation?->quotation_number],
            'won' => [$wonAt, null],
        ];

        return collect(self::STEPS)->map(function (array $step, int $index) use ($current, $isLost, $dates) {
            [$date, $detail] = $dates[$step['key']];
            $state = $index < $current ? 'done' : ($index === $current ? ($isLost ? 'stopped' : 'current') : 'upcoming');

            /* A won deal's last step is done, not "current". */
            if ($step['key'] === 'won' && $state === 'current') {
                $state = 'done';
            }

            return [
                'key' => $step['key'],
                'label' => $step['label'],
                'state' => $state,
                'date' => $date?->toISOString(),
                'detail' => $detail,
            ];
        })->all();
    }

    /**
     * How a deal that has ended ended: the customer it became, or why it was lost.
     *
     * @return array<string, mixed>|null Null while the deal is still open.
     */
    public function outcome(Lead $lead): ?array
    {
        $status = $lead->status instanceof LeadStatus ? $lead->status->value : (string) $lead->status;

        if ($status === LeadStatus::Won->value) {
            return ['kind' => 'won'] + $this->wonOutcome($lead);
        }

        if ($status === LeadStatus::Lost->value) {
            return ['kind' => 'lost'] + $this->lostOutcome($lead);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function wonOutcome(Lead $lead): array
    {
        $organization = $lead->customer_organization_id ? Organization::find($lead->customer_organization_id) : null;
        $subscription = $organization
            ? CompanySubscription::query()->where('organization_id', $organization->id)->with('plan:id,name')->latest('id')->first()
            : null;

        return [
            'won_at' => $lead->stage_entered_at?->toISOString(),
            'days_to_win' => $lead->stage_entered_at && $lead->created_at ? (int) $lead->created_at->diffInDays($lead->stage_entered_at) : null,
            'customer' => $organization ? [
                'id' => $organization->id,
                'name' => $organization->name,
                'url' => route('company.customer-success.accounts.show', $organization->id),
            ] : null,
            'subscription' => $subscription ? [
                'plan' => $subscription->plan?->name,
                'status' => Str::headline((string) ($subscription->status instanceof \BackedEnum ? $subscription->status->value : $subscription->status)),
                'mrr' => $subscription->mrr !== null ? (float) $subscription->mrr : null,
                'starts_at' => $subscription->starts_at?->toISOString(),
                'ends_at' => $subscription->ends_at?->toISOString(),
            ] : null,
            'onboarding' => $organization?->onboardingProgress ? [
                'status' => Str::headline((string) $organization->onboardingProgress->status),
                'steps_done' => count((array) $organization->onboardingProgress->completed_steps),
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function lostOutcome(Lead $lead): array
    {
        $reached = $this->furthestStep($lead);

        return [
            'reason' => $lead->lost_reason instanceof \BackedEnum ? $lead->lost_reason->value : $lead->lost_reason,
            'reason_label' => $lead->lost_reason instanceof \BackedEnum
                ? (method_exists($lead->lost_reason, 'label') ? $lead->lost_reason->label() : Str::headline($lead->lost_reason->value))
                : ($lead->lost_reason ? Str::headline((string) $lead->lost_reason) : null),
            'competitor' => $lead->lost_competitor,
            'lost_at' => $lead->lost_at?->toISOString(),
            'winback_at' => $lead->winback_scheduled_at?->toISOString(),
            'days_open' => $lead->created_at && $lead->lost_at ? (int) $lead->created_at->diffInDays($lead->lost_at) : null,
            'reached' => self::STEPS[$reached]['label'],
        ];
    }

    /**
     * The furthest step the deal got to, judged from what it has: used for a lost deal,
     * whose own status no longer says how far it went.
     */
    protected function furthestStep(Lead $lead): int
    {
        if ($lead->quotations()->exists()) {
            return 4;
        }
        if ($lead->trials()->exists()) {
            return 3;
        }
        if ($lead->demos()->exists()) {
            return 2;
        }
        if ($lead->activities()->whereIn('type', [ActivityType::Call->value, ActivityType::WhatsApp->value, ActivityType::Email->value])->exists()) {
            return 1;
        }

        return 0;
    }

    /**
     * How many of each thing the deal has, for the tab badges.
     *
     * @return array<string, int>
     */
    public function counts(Lead $lead): array
    {
        return [
            'evaluation' => $lead->demos()->count() + $lead->trials()->count(),
            'money' => $lead->quotations()->count(),
            'files' => $lead->documents()->count(),
        ];
    }
}
