<?php

declare(strict_types=1);

namespace App\Services\CustomerSuccess;

use App\ClinicPasswordTokenPurpose;
use App\LeadStatus;
use App\Models\Clinic;
use App\Models\ClinicOwnerInvitation;
use App\Models\ClinicPasswordToken;
use App\Models\ClinicProvisioningRun;
use App\Models\CompanySubscription;
use App\Models\Lead;
use App\Models\LoginHistory;
use App\Models\OnboardingProgress;
use App\Models\Organization;
use App\Models\User;
use App\OwnerInvitationStatus;
use App\ProvisioningRunStatus;
use App\UserType;

/**
 * How far a customer has come, from the won deal to a working clinic.
 *
 * Every step reads a record the system writes by itself, so the page shows
 * where a customer is without anybody updating it.
 */
class CustomerJourneyService
{
    /**
     * @return list<array{key: string, label: string, state: string, detail: string}>
     *                                                                                state: done, current, waiting or failed.
     */
    public function for(Organization $organization): array
    {
        $deals = Lead::query()->where('customer_organization_id', $organization->id)->get(['id', 'status', 'updated_at']);
        $subscription = CompanySubscription::query()->where('organization_id', $organization->id)->latest('id')->first();
        $clinic = Clinic::withoutGlobalScopes()->where('organization_id', $organization->id)->oldest('id')->first();

        $run = ClinicProvisioningRun::query()
            ->where(fn ($query) => $query->where('organization_id', $organization->id)->orWhereIn('lead_id', $deals->pluck('id')))
            ->latest('id')
            ->first();

        $invitation = $clinic
            ? ClinicOwnerInvitation::withoutGlobalScopes()->where('clinic_id', $clinic->id)->latest('id')->first()
            : null;

        $admins = User::query()
            ->where('organization_id', $organization->id)
            ->where(fn ($query) => $query->where('user_type', UserType::ClinicUser)->orWhere('email', $organization->email))
            ->pluck('id');

        /*
         * A clinic built when its trial started never had an owner invitation: its owner got a
         * one-time password-setup link instead. Without this the page said "Not sent yet" for a
         * link that had gone out days ago, and a rep resent it for nothing.
         */
        $setupLink = $admins->isNotEmpty()
            ? ClinicPasswordToken::query()
                ->whereIn('user_id', $admins)
                ->where('purpose', ClinicPasswordTokenPurpose::Setup)
                ->latest('id')
                ->first()
            : null;

        $signedIn = $invitation?->accepted_at !== null
            || ($admins->isNotEmpty() && LoginHistory::query()->whereIn('user_id', $admins)->where('status', 'success')->exists());

        $progress = OnboardingProgress::query()->with('template.steps')->where('organization_id', $organization->id)->latest('id')->first();
        $progress?->setRelation('organization', $organization);
        $steps = $progress?->steps() ?? collect();
        $done = $steps->whereIn('step_key', $progress?->completed_steps ?? [])->count();
        $live = $progress?->status === 'completed';

        $trial = $subscription?->trial_ends_at !== null;
        $won = $deals->first(fn (Lead $lead) => $lead->status === LeadStatus::Won);
        $failed = $run?->status === ProvisioningRunStatus::Failed;

        $journey = [
            [
                'key' => 'sold',
                'label' => $trial ? 'Trial started' : 'Deal won',
                'done' => $subscription !== null || $won !== null,
                'detail' => $subscription?->starts_at?->format('d M Y') ?? $won?->updated_at?->format('d M Y') ?? 'Not yet',
            ],
            [
                'key' => 'account',
                'label' => 'Account created',
                'done' => $clinic !== null && ! $failed,
                'failed' => $failed,
                'detail' => match (true) {
                    $failed => (string) ($run->last_error ?? 'It could not be created.'),
                    $clinic !== null => $clinic->created_at?->format('d M Y') ?? 'Created',
                    $run !== null => 'Being created now',
                    default => 'Created when the deal is won',
                },
            ],
            [
                'key' => 'address',
                'label' => 'Clinic address',
                'done' => $clinic !== null,
                'detail' => $clinic ? $clinic->slug.'.'.config('crm.tenant_base_domain') : 'Chosen with the account',
            ],
            [
                'key' => 'link',
                'label' => 'Link sent to owner',
                /* A clinic set up before invitations existed has an owner who already signs in. */
                'done' => $invitation?->sent_at !== null || $setupLink !== null || $signedIn,
                'failed' => ! $signedIn && $invitation?->status === OwnerInvitationStatus::Expired,
                'detail' => match (true) {
                    $invitation?->status === OwnerInvitationStatus::Expired && ! $signedIn => 'The link expired. Send it again.',
                    $invitation?->sent_at !== null => 'Sent '.$invitation->sent_at->format('d M Y').' to '.$invitation->email,
                    $setupLink !== null => 'Sent '.$setupLink->created_at->format('d M Y').' to '.$setupLink->email,
                    $signedIn => 'Owner already has access',
                    $clinic !== null && ! $failed => 'Not sent yet',
                    default => 'Sent once the account is ready',
                },
            ],
            [
                'key' => 'signed_in',
                'label' => 'Owner signed in',
                'done' => $signedIn,
                'detail' => match (true) {
                    $invitation?->accepted_at !== null => $invitation->accepted_at->format('d M Y'),
                    $signedIn => 'Yes',
                    default => 'Waiting for the owner',
                },
            ],
            [
                'key' => 'live',
                'label' => $live ? 'Live' : 'Clinic setup',
                'done' => $live,
                'detail' => match (true) {
                    $live => 'Working',
                    $steps->isNotEmpty() => "{$done} of {$steps->count()} steps",
                    default => 'Not started',
                },
            ],
        ];

        /* The first step not done is the one the customer is on. */
        $reached = false;

        return array_map(function (array $step) use (&$reached) {
            $state = match (true) {
                $step['failed'] ?? false => 'failed',
                $step['done'] => 'done',
                ! $reached => 'current',
                default => 'waiting',
            };

            $reached = $reached || ! $step['done'];

            return ['key' => $step['key'], 'label' => $step['label'], 'state' => $state, 'detail' => $step['detail']];
        }, $journey);
    }
}
