<?php

namespace App\Services\CRM;

use App\ActivityType;
use App\LeadPriority;
use App\LeadStatus;
use App\LostReason;
use App\Models\CompanyQuotation;
use App\Models\Demo;
use App\Models\Lead;
use App\Models\MarketingContact;
use App\Models\Task;
use App\Models\User;
use App\QuotationStatus;
use App\Services\LeadWorkspaceService;
use App\Shared\Notification\Enums\NotificationPriority;
use App\Support\CrmScope;
use App\TaskPriority;
use App\TaskStatus;
use App\TaskType;
use App\UserType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * The things the CRM does by itself so nobody has to remember them.
 *
 * Each one is a small, repeatable pass: find the leads that are due, do the one
 * thing, and write a marker on the lead's own timeline so the next pass knows it
 * has already been done. The marker is an activity with `properties.automation`
 * set to a key, which is also what makes the work visible to the rep — "Managers
 * told: no first contact after 2 hours" is on the deal, not in a log file.
 *
 * Nothing here talks to a customer unless the organisation's CRM settings say so,
 * and a message that cannot be delivered is recorded on the deal rather than
 * thrown, so one bad number never stops the pass for everyone else.
 */
class LeadAutomationService
{
    /** Sources where the person started the conversation themselves, so a welcome would be a second hello. */
    private const CHAT_SOURCES = ['whatsapp', 'whatsapp_ad'];

    /** Sources typed in by a person who is already in touch with the lead. */
    private const HANDLED_SOURCES = ['manual_entry', 'cold_call', 'exhibition', 'referral', 'partner'];

    public function __construct(
        protected CrmSettingsService $settings,
        protected DealConversationService $conversation,
        protected LeadWorkspaceService $workspace,
    ) {}

    /* ───────────────────────── Markers ───────────────────────── */

    public function hasRun(Lead $lead, string $key): bool
    {
        return $lead->activities()->where('properties->automation', $key)->exists();
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    protected function mark(Lead $lead, string $key, string $description, array $properties = []): void
    {
        $lead->activities()->create([
            'user_id' => null,
            'type' => ActivityType::SystemUpdate,
            'description' => $description,
            'properties' => ['automation' => $key, 'automated' => true] + $properties,
        ]);
    }

    /* ───────────────────────── Welcome ───────────────────────── */

    /**
     * Say hello to an enquiry that came in by itself, and ask for the address a demo will need.
     */
    public function welcome(Lead $lead): bool
    {
        if (! $this->settings->welcomesNewLeads($lead->organization_id)
            || blank($lead->phone)
            || in_array($lead->source, [...self::CHAT_SOURCES, ...self::HANDLED_SOURCES], true)
            || ! in_array($this->value($lead->status), ['new', 'assigned'], true)
            || ! $this->conversation->canSendWhatsApp($lead)
            || $this->hasRun($lead, 'welcome')) {
            return false;
        }

        $contact = $lead->marketing_contact_id ? MarketingContact::query()->find($lead->marketing_contact_id) : null;

        if ($contact && in_array($contact->marketing_status, MarketingContact::COMPLIANCE_STATUSES, true)) {
            return false;
        }

        $first = trim(explode(' ', trim((string) $lead->contact_name))[0] ?? '');
        $owner = $lead->assignedUser?->name;

        $who = $owner ? "{$owner} from our team" : 'Our team';
        $next = $lead->has_complete_address ? 'We look forward to speaking with you.' : 'To plan your demo, please reply with your clinic address.';

        $message = 'Namaste'.($first !== '' ? " {$first}" : '').', thank you for your interest in OralCares. '
            ."{$who} will call you shortly. {$next}";

        return $this->sendTemplateFirst($lead, 'lead_welcome', [$first !== '' ? $first : 'there', $who, $next], "lead:{$lead->id}:welcome", $message, 'welcome');
    }

    /**
     * Send through the approved template, and only when there is none fall back to plain text.
     *
     * A first message to somebody who has never written to us must be a template: WhatsApp
     * refuses free text outside the 24 hours after the client last wrote. Plain text stays as
     * the fallback because it does work inside that window and an organisation may not have
     * had the template approved yet.
     *
     * @param  list<string>  $variables
     */
    protected function sendTemplateFirst(Lead $lead, string $template, array $variables, string $idempotencyKey, string $plainText, string $automation): bool
    {
        $result = $this->workspace->sendCrmWhatsAppTemplate($lead->organization_id, $template, $lead->phone, $variables, $idempotencyKey);

        if ($result['success'] ?? false) {
            $lead->activities()->create([
                'user_id' => null,
                'type' => ActivityType::WhatsApp,
                'description' => "WhatsApp sent — {$plainText}",
                'properties' => ['template' => $template, 'automation' => $automation, 'automated' => true],
            ]);

            return true;
        }

        return $this->conversation->sendAutomated($lead, $plainText, $template, $automation);
    }

    /* ───────────────────────── Uncontacted leads ───────────────────────── */

    /**
     * Push the owner, then the managers, then keep a follow-up on the owner's list
     * while a lead still has not been spoken to.
     *
     * @return array{owner:int, managers:int, tasks:int}
     */
    public function chaseUncontacted(): array
    {
        $done = ['owner' => 0, 'managers' => 0, 'tasks' => 0];
        $config = config('crm.automation');
        $cadence = (array) $config['uncontacted_cadence_days'];
        $oldest = max($cadence) + 7;

        Lead::query()
            ->whereIn('status', [LeadStatus::New->value, LeadStatus::Assigned->value])
            ->where('created_at', '>=', now()->subDays($oldest))
            ->where('created_at', '<=', now()->subMinutes((int) $config['first_contact_owner_minutes']))
            ->with('assignedUser:id,name,organization_id')
            ->chunkById(200, function ($leads) use (&$done, $config, $cadence) {
                foreach ($leads as $lead) {
                    if (! $this->settings->chasesUncontactedLeads($lead->organization_id)) {
                        continue;
                    }

                    $age = $lead->created_at->diffInMinutes(now());

                    try {
                        $done['owner'] += (int) $this->pushOwner($lead);

                        if ($age >= (int) $config['first_contact_manager_minutes']) {
                            $done['managers'] += (int) $this->tellManagers($lead);
                        }

                        /* Only the latest step that is due: a lead found on day 8 gets one task, not three. */
                        $due = collect($cadence)->filter(fn ($day) => $age >= $day * 1440)->max();

                        if ($due) {
                            $done['tasks'] += (int) $this->cadenceTask($lead, (int) $due);
                        }
                    } catch (Throwable $e) {
                        Log::warning('Uncontacted-lead chase failed', ['lead_id' => $lead->id, 'reason' => $e->getMessage()]);
                    }
                }
            });

        return $done;
    }

    protected function pushOwner(Lead $lead): bool
    {
        if (! $lead->assigned_user_id || $this->hasRun($lead, 'first_contact_owner')) {
            return false;
        }

        $this->workspace->notifyUser(
            $lead->assigned_user_id,
            'New lead — call now',
            "{$lead->company_name} ({$lead->contact_name}) is waiting for a first call.",
            NotificationPriority::HIGH,
            ['type' => 'first_contact_owner', 'lead_id' => $lead->id],
        );

        $this->mark($lead, 'first_contact_owner', 'Owner pushed — no first contact yet.');

        return true;
    }

    protected function tellManagers(Lead $lead): bool
    {
        if ($this->hasRun($lead, 'first_contact_managers')) {
            return false;
        }

        foreach ($this->managersOf($lead->organization_id) as $manager) {
            $this->workspace->notifyUser(
                $manager->id,
                'Lead still not contacted',
                "{$lead->company_name} has had no first contact for over 2 hours".($lead->assignedUser ? " (owner: {$lead->assignedUser->name})" : ' and has no owner').'.',
                NotificationPriority::HIGH,
                ['type' => 'first_contact_managers', 'lead_id' => $lead->id],
            );
        }

        if ($lead->priority !== LeadPriority::High) {
            $lead->forceFill(['priority' => LeadPriority::High])->saveQuietly();
        }

        $this->mark($lead, 'first_contact_managers', 'Managers told — no first contact after 2 hours. Priority raised to High.');

        return true;
    }

    protected function cadenceTask(Lead $lead, int $day): bool
    {
        $key = "uncontacted_day_{$day}";

        if (! $lead->assigned_user_id || $this->hasRun($lead, $key)) {
            return false;
        }

        Task::create([
            'organization_id' => $lead->organization_id,
            'title' => "Still not contacted: {$lead->company_name} (day {$day})",
            'description' => "No call, message or note has been logged since this lead arrived {$day} ".($day === 1 ? 'day' : 'days')
                .' ago. Reach '.($lead->contact_name ?: 'them').($lead->phone ? " on {$lead->phone}" : '').' and log it.',
            'type' => TaskType::FollowUp,
            'status' => TaskStatus::Pending,
            'priority' => $day >= 3 ? TaskPriority::High : TaskPriority::Medium,
            'due_at' => now()->addHours(4),
            'assigned_user_id' => $lead->assigned_user_id,
            'taskable_type' => $lead->getMorphClass(),
            'taskable_id' => $lead->id,
        ]);

        $this->mark($lead, $key, "Follow-up task added — still not contacted on day {$day}.");

        return true;
    }

    /* ───────────────────────── Quotations ───────────────────────── */

    /**
     * Nudge the client, and the owner, when a quotation has gone unanswered.
     *
     * @return array{clients:int, tasks:int}
     */
    public function nudgeQuotations(): array
    {
        $done = ['clients' => 0, 'tasks' => 0];
        $days = (array) config('crm.automation.quotation_nudge_days');

        CompanyQuotation::query()
            ->where('status', QuotationStatus::Sent->value)
            ->whereNotNull('sent_at')
            ->where('sent_at', '<=', now()->subDays(min($days)))
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', now()->toDateString()))
            ->with('lead.assignedUser:id,name')
            ->chunkById(200, function ($quotations) use (&$done, $days) {
                foreach ($quotations as $quotation) {
                    $lead = $quotation->lead;

                    if (! $lead || in_array($this->value($lead->status), ['won', 'lost'], true)
                        || ! $this->settings->nudgesQuotations($lead->organization_id)) {
                        continue;
                    }

                    $age = $quotation->sent_at->diffInDays(now());

                    foreach ($days as $day) {
                        if ($age < $day) {
                            continue;
                        }

                        try {
                            $key = "quotation_{$quotation->id}_nudge_{$day}";

                            if ($this->hasRun($lead, $key)) {
                                continue;
                            }

                            $done['clients'] += (int) $this->nudgeClient($lead, $quotation, $key, (int) $day);
                            $done['tasks'] += (int) $this->nudgeOwner($lead, $quotation, (int) $day);
                        } catch (Throwable $e) {
                            Log::warning('Quotation nudge failed', ['quotation_id' => $quotation->id, 'reason' => $e->getMessage()]);
                        }
                    }
                }
            });

        return $done;
    }

    protected function nudgeClient(Lead $lead, CompanyQuotation $quotation, string $key, int $day): bool
    {
        $sent = false;

        if (filled($lead->phone)) {
            $url = URL::temporarySignedRoute('quotations.shared', now()->addDays(14), ['quotation' => $quotation->id]);
            $first = trim(explode(' ', trim((string) $lead->contact_name))[0] ?? '');

            $sent = $this->sendTemplateFirst(
                $lead,
                'quotation_nudge',
                [$first !== '' ? $first : 'there', (string) $quotation->quotation_number, $url],
                "lead:{$lead->id}:{$key}",
                'Namaste'.($first !== '' ? " {$first}" : '').", just checking you received our quotation {$quotation->quotation_number}. "
                    ."You can review it here: {$url} — reply here if you would like to go ahead or have any questions.",
                $key,
            );
        }

        /* The marker is written even when nothing could be sent, so a missing number is not retried every day. */
        $this->mark($lead, $key, $sent
            ? "Client reminded about quotation {$quotation->quotation_number} (day {$day})."
            : "Quotation {$quotation->quotation_number} reminder (day {$day}) could not go to the client.");

        return $sent;
    }

    protected function nudgeOwner(Lead $lead, CompanyQuotation $quotation, int $day): bool
    {
        if (! $lead->assigned_user_id) {
            return false;
        }

        Task::create([
            'organization_id' => $lead->organization_id,
            'title' => "Quotation unanswered: {$lead->company_name} (day {$day})",
            'description' => "Quotation {$quotation->quotation_number} was sent {$day} days ago with no answer. Call to find out what is holding it up.",
            'type' => TaskType::FollowUp,
            'status' => TaskStatus::Pending,
            'priority' => TaskPriority::High,
            'due_at' => now()->addHours(4),
            'assigned_user_id' => $lead->assigned_user_id,
            'taskable_type' => $lead->getMorphClass(),
            'taskable_id' => $lead->id,
        ]);

        return true;
    }

    /* ───────────────────────── Missed close dates ───────────────────────── */

    /** Tell the owner of every open deal whose expected close date has gone by. */
    public function flagPassedCloseDates(): int
    {
        $flagged = 0;

        Lead::query()
            ->whereNotNull('assigned_user_id')
            ->whereDate('expected_close_date', '<', now()->toDateString())
            ->whereNotIn('status', [LeadStatus::Won->value, LeadStatus::Lost->value])
            ->chunkById(200, function ($leads) use (&$flagged) {
                foreach ($leads as $lead) {
                    try {
                        $flagged += (int) app(DealAlerts::class)->closeDatePassed($lead);
                    } catch (Throwable $e) {
                        Log::warning('Missed close date not flagged', ['lead_id' => $lead->id, 'reason' => $e->getMessage()]);
                    }
                }
            });

        return $flagged;
    }

    /* ───────────────────────── Cold leads and win-backs ───────────────────────── */

    /**
     * Close early-stage leads nobody has touched for a long time, and make sure every
     * lost deal has a date to try again.
     *
     * @return array{closed:int, winbacks:int}
     */
    public function tidyColdLeads(): array
    {
        return ['closed' => $this->closeColdLeads(), 'winbacks' => $this->scheduleWinBacks()];
    }

    protected function closeColdLeads(): int
    {
        $closed = 0;
        $cutoff = now()->subDays((int) config('crm.automation.cold_lead_days'));

        Lead::query()
            ->whereIn('status', [LeadStatus::New->value, LeadStatus::Assigned->value, LeadStatus::Contacted->value])
            ->where('created_at', '<=', $cutoff)
            ->whereDoesntHave('activities', fn ($q) => $q->where('created_at', '>', $cutoff)->where('type', '!=', ActivityType::SystemUpdate->value))
            ->chunkById(200, function ($leads) use (&$closed) {
                foreach ($leads as $lead) {
                    if (! $this->settings->archivesColdLeads($lead->organization_id)) {
                        continue;
                    }

                    try {
                        $lead->forceFill(['lost_reason' => LostReason::Unresponsive, 'lost_at' => now()])->saveQuietly();
                        $this->workspace->transitionStage($lead, LeadStatus::Lost->value, null, LostReason::Unresponsive->value);
                        $this->mark($lead, 'cold_closed', 'Closed as Unresponsive — no activity for '.config('crm.automation.cold_lead_days').' days.');
                        $closed++;
                    } catch (Throwable $e) {
                        Log::warning('Cold lead not closed', ['lead_id' => $lead->id, 'reason' => $e->getMessage()]);
                    }
                }
            });

        return $closed;
    }

    protected function scheduleWinBacks(): int
    {
        $scheduled = 0;
        $reasons = (array) config('crm.automation.winback_days');

        Lead::query()
            ->where('status', LeadStatus::Lost->value)
            ->whereNull('winback_scheduled_at')
            ->whereNotNull('lost_reason')
            ->chunkById(200, function ($leads) use (&$scheduled, $reasons) {
                foreach ($leads as $lead) {
                    $reason = $lead->lost_reason instanceof LostReason ? $lead->lost_reason->value : (string) $lead->lost_reason;
                    $days = $reasons[$reason] ?? null;

                    if (! $days) {
                        continue;
                    }

                    try {
                        $when = ($lead->lost_at ?? now())->copy()->addDays((int) $days);

                        /* Never in the past: a deal lost long ago is tried again tomorrow, not never. */
                        $this->workspace->scheduleWinBack($lead, ($when->isPast() ? now()->addDay() : $when)->toDateString(), "Set automatically — lost as {$reason}.");
                        $scheduled++;
                    } catch (Throwable $e) {
                        Log::warning('Win-back not scheduled', ['lead_id' => $lead->id, 'reason' => $e->getMessage()]);
                    }
                }
            });

        return $scheduled;
    }

    /* ───────────────────────── Manager digest ───────────────────────── */

    /**
     * One message to each manager, every morning. On Mondays it also carries last week.
     *
     * @return int managers messaged
     */
    public function sendManagerDigest(?Carbon $now = null): int
    {
        $now ??= now();
        $sent = 0;

        $organizationIds = Lead::query()->whereNotNull('organization_id')->distinct()->pluck('organization_id');

        foreach ($organizationIds as $organizationId) {
            if (! $this->settings->sendsManagerDigest($organizationId)) {
                continue;
            }

            $managers = $this->managersOf($organizationId);

            if ($managers->isEmpty()) {
                continue;
            }

            $lines = $this->digestLines($organizationId, $now);

            if ($lines === []) {
                continue;
            }

            foreach ($managers as $manager) {
                $this->workspace->notifyUser(
                    $manager->id,
                    $now->isMonday() ? 'Sales — your day and last week' : 'Sales — your day',
                    implode("\n", $lines),
                    NotificationPriority::NORMAL,
                    ['type' => 'manager_digest'],
                );
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * @return list<string>
     */
    protected function digestLines(int $organizationId, Carbon $now): array
    {
        $open = fn () => Lead::query()->where('organization_id', $organizationId)
            ->whereNotIn('status', [LeadStatus::Won->value, LeadStatus::Lost->value]);

        $newYesterday = Lead::query()->where('organization_id', $organizationId)
            ->where('created_at', '>=', $now->copy()->subDay()->startOfDay())
            ->where('created_at', '<', $now->copy()->startOfDay())->count();

        $waiting = $open()->whereIn('status', [LeadStatus::New->value, LeadStatus::Assigned->value])
            ->where('created_at', '<=', $now->copy()->subHours(2))->count();

        $quiet = $open()->staleFor($this->settings->staleLeadDays($organizationId))->count();

        $unanswered = CompanyQuotation::query()
            ->whereHas('lead', fn ($q) => $q->where('organization_id', $organizationId))
            ->where('status', QuotationStatus::Sent->value)
            ->where('sent_at', '<=', $now->copy()->subDays(2))->count();

        $demos = Demo::query()
            ->whereHas('lead', fn ($q) => $q->where('organization_id', $organizationId))
            ->whereDate('scheduled_at', $now->toDateString())->count();

        $lines = [];

        if ($newYesterday) {
            $lines[] = "{$newYesterday} new ".($newYesterday === 1 ? 'lead' : 'leads').' yesterday.';
        }
        if ($waiting) {
            $lines[] = "{$waiting} ".($waiting === 1 ? 'lead is' : 'leads are').' still waiting for a first call.';
        }
        if ($demos) {
            $lines[] = "{$demos} ".($demos === 1 ? 'demo' : 'demos').' today.';
        }
        if ($quiet) {
            $lines[] = "{$quiet} ".($quiet === 1 ? 'deal has' : 'deals have').' gone quiet.';
        }
        if ($unanswered) {
            $lines[] = "{$unanswered} ".($unanswered === 1 ? 'quotation is' : 'quotations are').' waiting for an answer.';
        }

        if ($lines !== [] && $now->isMonday()) {
            $lines[] = $this->lastWeek($organizationId, $now);
        }

        return $lines;
    }

    protected function lastWeek(int $organizationId, Carbon $now): string
    {
        $from = $now->copy()->subWeek()->startOfWeek();
        $to = $from->copy()->endOfWeek();

        $won = Lead::query()->where('organization_id', $organizationId)
            ->where('status', LeadStatus::Won->value)->stageEnteredBetween($from, $to);
        $wonCount = (clone $won)->count();
        $wonValue = (float) (clone $won)->sum(Lead::annualValueExpression());

        $lost = Lead::query()->where('organization_id', $organizationId)
            ->where('status', LeadStatus::Lost->value)->whereBetween('lost_at', [$from, $to])->count();

        $arrived = Lead::query()->where('organization_id', $organizationId)->whereBetween('created_at', [$from, $to])->count();

        return "Last week: {$arrived} leads in, {$wonCount} won (₹".number_format($wonValue).' a year), '.$lost.' lost.';
    }

    /* ───────────────────────── Helpers ───────────────────────── */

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

    protected function value(mixed $status): string
    {
        return (string) ($status->value ?? $status);
    }
}
