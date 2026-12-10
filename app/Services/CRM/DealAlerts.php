<?php

namespace App\Services\CRM;

use App\ActivityType;
use App\LeadStatus;
use App\Models\CompanyQuotation;
use App\Models\Demo;
use App\Models\Lead;
use App\Models\MarketingWhatsAppConversation;
use App\Models\Payment;
use App\Models\Task;
use App\Models\Trial;
use App\Models\User;
use App\Services\LeadWorkspaceService;
use App\Shared\Notification\Enums\NotificationPriority;
use App\Support\CrmScope;
use App\TaskPriority;
use App\TaskStatus;
use App\TaskType;
use App\UserType;
use Illuminate\Support\Collection;

/**
 * The moments in a deal when somebody should be told at once.
 *
 * A client opening the quotation, answering on WhatsApp, paying, or the deal
 * closing are the four times a rep can do the most with a call. Each one tells
 * the right people on the bell and, where a call is the right answer, puts that
 * call on the owner's list — which is also what puts it on the calendar. A
 * marker on the deal's timeline makes each alert fire once, however many times
 * the underlying event is seen.
 *
 * Nothing here is allowed to break the event it reports on: the callers wrap it,
 * and a missing owner simply means there is nobody to tell yet.
 */
class DealAlerts
{
    /** A reply inside this many minutes of the last alert is the same conversation, not a new one. */
    private const REPLY_QUIET_MINUTES = 30;

    public function __construct(protected LeadWorkspaceService $workspace) {}

    /**
     * The client opened the quotation: tell the owner, and put a call on their list.
     */
    public function quotationOpened(CompanyQuotation $quotation): void
    {
        $lead = $quotation->lead;

        if (! $lead || $this->isClosed($lead) || ! $lead->assigned_user_id) {
            return;
        }

        $key = "quotation_{$quotation->id}_opened";

        if ($this->hasRun($lead, $key)) {
            return;
        }

        $this->workspace->notifyUser(
            $lead->assigned_user_id,
            'Client opened the quotation',
            "{$lead->company_name} is reading quotation {$quotation->quotation_number} right now — a good time to call.",
            NotificationPriority::HIGH,
            ['type' => 'quotation_opened', 'lead_id' => $lead->id, 'quotation_id' => $quotation->id],
        );

        $this->callNow($lead, "Call now: {$lead->company_name} opened the quotation",
            "{$lead->contact_name} opened quotation {$quotation->quotation_number}. Call while it is fresh and ask if anything needs changing.");

        $this->mark($lead, $key, 'Owner told — the client opened the quotation. A call is on their list.');
    }

    /**
     * The client wrote back on WhatsApp: tell the owner, unless they were told a moment ago.
     */
    public function clientReplied(MarketingWhatsAppConversation $conversation, ?string $body): void
    {
        $lead = $this->openLeadFor($conversation);

        if (! $lead || ! $lead->assigned_user_id) {
            return;
        }

        $recent = $lead->activities()
            ->where('properties->automation', 'client_replied')
            ->where('created_at', '>=', now()->subMinutes(self::REPLY_QUIET_MINUTES))
            ->exists();

        if ($recent) {
            return;
        }

        $this->workspace->notifyUser(
            $lead->assigned_user_id,
            'Client replied on WhatsApp',
            "{$lead->company_name}: ".str((string) $body)->squish()->limit(90)->toString(),
            NotificationPriority::HIGH,
            ['type' => 'client_replied', 'lead_id' => $lead->id],
        );

        $this->mark($lead, 'client_replied', 'Owner told — the client replied on WhatsApp.');
    }

    /**
     * Money came in: tell the owner and the managers.
     */
    public function paymentReceived(Payment $payment): void
    {
        $lead = $payment->lead;

        if (! $lead || $payment->status !== 'successful') {
            return;
        }

        $key = "payment_{$payment->id}_received";

        if ($this->hasRun($lead, $key)) {
            return;
        }

        $amount = '₹'.number_format((float) $payment->amount);

        $this->tell(
            $lead,
            'Payment received',
            "{$amount} from {$lead->company_name}.",
            NotificationPriority::HIGH,
            ['type' => 'payment_received', 'lead_id' => $lead->id, 'payment_id' => $payment->id],
        );

        $this->mark($lead, $key, "Team told — {$amount} received.");
    }

    /**
     * The deal closed: tell the owner and the managers.
     */
    public function dealWon(Lead $lead): void
    {
        if ($this->hasRun($lead, 'deal_won')) {
            return;
        }

        $this->tell(
            $lead,
            'Deal won',
            "{$lead->company_name} is now a customer.",
            NotificationPriority::HIGH,
            ['type' => 'deal_won', 'lead_id' => $lead->id],
        );

        $this->mark($lead, 'deal_won', 'Team told — the deal was won.');
    }

    /**
     * A client was unhappy with the demo: the managers hear it too, not only the owner.
     */
    public function demoRatedLow(Lead $lead, Demo $demo): void
    {
        $key = "demo_{$demo->id}_rated_low";

        if ($this->hasRun($lead, $key)) {
            return;
        }

        foreach ($this->managersOf($lead->organization_id)->pluck('id')->reject(fn ($id) => $id === $lead->assigned_user_id) as $managerId) {
            $this->workspace->notifyUser(
                (int) $managerId,
                'A client was not happy with the demo',
                "{$lead->company_name} rated the demo \"Needs improvement\"".($lead->assignedUser ? " (owner: {$lead->assignedUser->name})" : '').'.',
                NotificationPriority::HIGH,
                ['type' => 'demo_rated_low', 'lead_id' => $lead->id, 'demo_id' => $demo->id],
            );
        }

        $this->mark($lead, $key, 'Managers told — the client rated the demo "Needs improvement".');
    }

    /**
     * A live trial where nobody has signed in for two days: tell the owner, once a week at most,
     * and put a call on their list. A quiet trial is the one that ends without a sale.
     *
     * @param  array{last_login_at?: mixed, is_inactive?: bool}  $telemetry
     */
    public function trialGoneQuiet(Trial $trial, array $telemetry): void
    {
        $lead = $trial->lead;

        if (! $lead || ! $trial->assigned_user_id || ! ($telemetry['is_inactive'] ?? false) || $this->isClosed($lead)) {
            return;
        }

        /* Give a new trial its first days before calling it quiet. */
        if ($trial->start_date === null || $trial->start_date->gt(now()->subDays(3))) {
            return;
        }

        $key = "trial_{$trial->id}_quiet_".now()->format('o-W');

        if ($this->hasRun($lead, $key)) {
            return;
        }

        $this->workspace->notifyUser(
            $trial->assigned_user_id,
            'Trial has gone quiet',
            "Nobody at {$lead->company_name} has signed in for over two days. A call now may save this trial.",
            NotificationPriority::HIGH,
            ['type' => 'trial_quiet', 'lead_id' => $lead->id, 'trial_id' => $trial->id],
        );

        Task::create([
            'organization_id' => $lead->organization_id,
            'title' => "Call {$lead->company_name}: trial has gone quiet",
            'description' => 'No sign-in for over two days. Ask if they are stuck on setup and offer a walkthrough.',
            'type' => TaskType::FollowUp,
            'status' => TaskStatus::Pending,
            'priority' => TaskPriority::High,
            'due_at' => now()->addHours(4),
            'assigned_user_id' => $trial->assigned_user_id,
            'taskable_type' => $lead->getMorphClass(),
            'taskable_id' => $lead->id,
        ]);

        $this->mark($lead, $key, 'Owner told — the trial has gone quiet. A call is on their list.');
    }

    /**
     * The day the rep expected to close has gone by: ask them for a new date or
     * an ending. Once per date, so a date that is moved and missed again is told again.
     */
    public function closeDatePassed(Lead $lead): bool
    {
        if (! $lead->expected_close_date || ! $lead->assigned_user_id || $this->isClosed($lead)) {
            return false;
        }

        $key = 'close_date_passed_'.$lead->expected_close_date->format('Ymd');

        if ($this->hasRun($lead, $key)) {
            return false;
        }

        $date = $lead->expected_close_date->format('d M Y');

        $this->workspace->notifyUser(
            $lead->assigned_user_id,
            'Close date has passed',
            "{$lead->company_name} was expected to close by {$date}. Set a new date or close the deal.",
            NotificationPriority::HIGH,
            ['type' => 'close_date_passed', 'lead_id' => $lead->id],
        );

        $this->callNow($lead, "Follow up: {$lead->company_name} missed its close date",
            "It was expected to close by {$date}. Call them, then move the date or mark the deal lost.");

        $this->mark($lead, $key, "Owner told — the expected close date ({$date}) has passed.");

        return true;
    }

    /* ───────────────────────── Helpers ───────────────────────── */

    /** The owner and every manager of the organisation, each told once. */
    protected function tell(Lead $lead, string $title, string $message, NotificationPriority $priority, array $metadata): void
    {
        $people = $this->managersOf($lead->organization_id)->pluck('id');

        if ($lead->assigned_user_id) {
            $people->push($lead->assigned_user_id);
        }

        foreach ($people->unique() as $userId) {
            $this->workspace->notifyUser((int) $userId, $title, $message, $priority, $metadata);
        }
    }

    protected function callNow(Lead $lead, string $title, string $description): void
    {
        Task::create([
            'organization_id' => $lead->organization_id,
            'title' => $title,
            'description' => $description,
            'type' => TaskType::FollowUp,
            'status' => TaskStatus::Pending,
            'priority' => TaskPriority::High,
            'due_at' => now()->addHour(),
            'assigned_user_id' => $lead->assigned_user_id,
            'taskable_type' => $lead->getMorphClass(),
            'taskable_id' => $lead->id,
        ]);
    }

    protected function hasRun(Lead $lead, string $key): bool
    {
        return $lead->activities()->where('properties->automation', $key)->exists();
    }

    protected function mark(Lead $lead, string $key, string $description): void
    {
        $lead->activities()->create([
            'user_id' => null,
            'type' => ActivityType::SystemUpdate,
            'description' => $description,
            'properties' => ['automation' => $key, 'automated' => true],
        ]);
    }

    protected function isClosed(Lead $lead): bool
    {
        $status = $lead->status instanceof LeadStatus ? $lead->status : LeadStatus::tryFrom((string) $lead->status);

        return in_array($status, [LeadStatus::Won, LeadStatus::Lost], true);
    }

    protected function openLeadFor(MarketingWhatsAppConversation $conversation): ?Lead
    {
        $open = Lead::withoutOrganizationScope()
            ->where('organization_id', $conversation->organization_id)
            ->whereNotIn('status', [LeadStatus::Won->value, LeadStatus::Lost->value]);

        if ($conversation->crm_lead_id) {
            return $open->find($conversation->crm_lead_id);
        }

        $digits = (string) preg_replace('/\D+/', '', (string) $conversation->normalized_phone);

        if (strlen($digits) < 10) {
            return null;
        }

        $tail = '%'.substr($digits, -10);

        return $open->where(fn ($query) => $query->where('normalized_phone', 'like', $tail)
            ->orWhereRaw("REPLACE(REPLACE(phone, ' ', ''), '-', '') like ?", [$tail]))
            ->latest('id')
            ->first();
    }

    /**
     * @return Collection<int, User>
     */
    protected function managersOf(?int $organizationId): Collection
    {
        if (! $organizationId) {
            return collect();
        }

        return User::query()
            ->where('organization_id', $organizationId)
            ->where('user_type', '!=', UserType::ClinicUser)
            ->get()
            ->filter(fn (User $user) => CrmScope::isManager($user))
            ->values();
    }
}
