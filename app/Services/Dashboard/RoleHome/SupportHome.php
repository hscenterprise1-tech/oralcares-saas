<?php

declare(strict_types=1);

namespace App\Services\Dashboard\RoleHome;

use App\Models\CompanyEmployee;
use App\Models\CompanySupportSlaTarget;
use App\Models\CompanySupportTicket;
use App\Models\User;
use App\Services\CommandCenter\SaasOperationsService;
use App\Services\Dashboard\CompanyDashboardService;
use App\Support\Company\HomePeriod;
use App\SupportTicketPriority;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The support and customer-success home (blueprint 5.3): open and overdue tickets (K22), first-response time (K23),
 * customers still in setup (K25), renewals (K21) and customer health.
 *
 * The ticket figures are the ones the support desk's own summary shows, counted with the same scopes. Satisfaction (K24)
 * is not collected anywhere yet and is said to be absent, not shown as a number.
 */
class SupportHome extends RoleHomeDashboard
{
    /** First response is measured over this many days of tickets. */
    public const RESPONSE_DAYS = 30;

    public function __construct(
        protected SaasOperationsService $operations,
        protected CompanyDashboardService $dashboard,
    ) {}

    public function build(User $user): array
    {
        $stats = [];
        $panels = [];
        $notes = [];

        if ($this->can($user, 'view-support')) {
            $open = CompanySupportTicket::query()->open();
            $count = (clone $open)->count();
            $unassigned = (clone $open)->whereNull('assigned_to')->count();
            $urgent = (clone $open)->where('priority', SupportTicketPriority::Urgent->value)->count();

            $stats[] = $this->stat('open_tickets', 'Open tickets', $count, "{$unassigned} unassigned · {$urgent} urgent", route('company.support.index'), $urgent > 0 ? 'bad' : ($count > 0 ? 'watch' : 'good'));

            if (CompanySupportSlaTarget::query()->exists()) {
                $overdue = (clone $open)->whereNotNull('resolution_due_at')->where('resolution_due_at', '<', now())->count();
                $stats[] = $this->stat('sla_overdue', 'Past their resolution time', $overdue, $overdue === 0 ? 'Every open ticket is within its target' : 'Open tickets that missed the target', route('company.support.index'), $overdue > 0 ? 'bad' : 'good');
            } else {
                $notes[] = $this->note('sla', 'Overdue tickets', 'No response or resolution target has been set, so no ticket has a due date to be overdue against. Set targets on the support desk.');
            }

            $responded = CompanySupportTicket::query()
                ->whereNotNull('first_responded_at')
                ->where('created_at', '>=', Carbon::now()->subDays(self::RESPONSE_DAYS))
                ->limit(5000)
                ->get(['created_at', 'first_responded_at'])
                ->map(fn (CompanySupportTicket $ticket) => (int) round($ticket->created_at->diffInSeconds($ticket->first_responded_at, false) / 60))
                ->filter(fn (int $minutes) => $minutes >= 0)
                ->sort()
                ->values();

            if ($responded->isNotEmpty()) {
                $middle = intdiv($responded->count(), 2);
                $median = $responded->count() % 2 === 1 ? $responded[$middle] : (int) round(($responded[$middle - 1] + $responded[$middle]) / 2);
                $stats[] = $this->stat('first_response', 'Median first reply', $this->duration($median), 'Over '.$responded->count().' ticket'.($responded->count() === 1 ? '' : 's').' in the last '.self::RESPONSE_DAYS.' days', route('company.support.index'));
            } else {
                $notes[] = $this->note('first_response', 'First-reply time', 'No ticket created in the last '.self::RESPONSE_DAYS.' days has been replied to yet, so there is nothing to take a median of.');
            }

            $notes[] = $this->note('csat', 'Customer satisfaction', 'Customers are not asked to rate a ticket yet, so no satisfaction figure exists. It arrives with the support rebuild.');

            $waiting = (clone $open)->with('organization:id,name')->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 ELSE 2 END")->orderBy('id');
            $waitingUnassigned = (clone $waiting)->whereNull('assigned_to');
            $panels[] = $this->panel(
                'unassigned',
                'Waiting for someone',
                'Open tickets nobody owns, most urgent and oldest first.',
                (clone $waitingUnassigned)->count(),
                'Every open ticket has an owner.',
                $waitingUnassigned->limit(self::WORKLIST)->get()->map(fn (CompanySupportTicket $ticket) => [
                    'title' => $ticket->subject,
                    'detail' => $ticket->organization?->name ?? 'Customer',
                    'meta' => ucfirst((string) ($ticket->priority instanceof \BackedEnum ? $ticket->priority->value : $ticket->priority)).' · '.$ticket->created_at?->diffForHumans(),
                    'href' => route('company.support.show', $ticket),
                ])->values()->all(),
                route('company.support.index', ['assigned_to' => '']),
            );

            /* A manager (who sets the support targets) sees how the desk's open work is spread; an executive does not. */
            if ($this->can($user, 'manage-support-targets')) {
                $load = CompanySupportTicket::query()->open()->whereNotNull('assigned_to')
                    ->selectRaw('assigned_to, COUNT(*) AS n')->groupBy('assigned_to')->orderByDesc('n')->orderBy('assigned_to')->limit(self::WORKLIST)->get();
                $names = CompanyEmployee::query()->with('user:id,name')->whereIn('id', $load->pluck('assigned_to'))->get()->keyBy('id');

                $panels[] = $this->panel(
                    'team_load',
                    'Open tickets by person',
                    'Who is carrying the desk, busiest first. Tickets nobody owns are in the list beside it.',
                    (int) $load->sum('n'),
                    'No open ticket is assigned to anyone.',
                    $load->map(fn ($row) => [
                        'title' => $names[$row->assigned_to]?->user?->name ?? 'Employee',
                        'detail' => null,
                        'meta' => $row->n.' open',
                        'href' => route('company.support.index', ['assigned_to' => $row->assigned_to]),
                    ])->values()->all(),
                    route('company.support.index'),
                );
            }

            $employee = CompanyEmployee::query()->where('user_id', $user->id)->first();

            if ($employee) {
                $mine = (clone $waiting)->where('assigned_to', $employee->id);
                $panels[] = $this->panel(
                    'mine',
                    'Assigned to you',
                    'Your open tickets, most urgent and oldest first.',
                    (clone $mine)->count(),
                    'No open ticket is assigned to you.',
                    $mine->limit(self::WORKLIST)->get()->map(fn (CompanySupportTicket $ticket) => [
                        'title' => $ticket->subject,
                        'detail' => $ticket->organization?->name ?? 'Customer',
                        'meta' => ucfirst((string) ($ticket->priority instanceof \BackedEnum ? $ticket->priority->value : $ticket->priority)).' · '.$ticket->created_at?->diffForHumans(),
                        'href' => route('company.support.show', $ticket),
                    ])->values()->all(),
                    route('company.support.index', ['assigned_to' => $employee->id]),
                );
            }
        }

        $wholeBook = $this->seesWholeBook($user);

        if ($wholeBook && $this->can($user, 'view-onboarding')) {
            $onboarding = $this->operations->onboarding();
            $stats[] = $this->stat('in_setup', 'Customers still in setup', (int) $onboarding['in_progress'], $onboarding['completion_rate'] === null ? 'No paying customer yet' : "{$onboarding['completion_rate']}% of paying customers finished", route('company.customer-success.setup.index'), $onboarding['in_progress'] > 0 ? 'watch' : 'good');
        }

        if ($this->can($user, 'view-renewals')) {
            $customers = $this->dashboard->customers($user);
            $stats[] = $this->stat('renewals_30', 'Renewals in 30 days', $customers['renewals_due_30'], "{$customers['renewals_overdue']} already past their end date", route('company.customer-success.renewals.index'), $customers['renewals_overdue'] > 0 ? 'watch' : 'neutral');
        }

        if (! $wholeBook && ($this->can($user, 'view-onboarding') || $this->can($user, 'view-organizations'))) {
            $notes[] = $this->note('scope', 'Customers in setup and at risk', 'Your account scope covers some customers, not all of them, so the whole-book counts are not shown. The Customers pages are already limited to your accounts.');
        }

        if ($wholeBook && $this->can($user, 'view-organizations')) {
            $health = $this->operations->customerHealth();
            $stats[] = $this->stat('at_risk', 'Customers at high risk', (int) $health['high_risk'], $health['snapshot_is_stale'] ? 'Health figures are out of date' : "{$health['accounts']} paying customers rated", route('company.customer-success.accounts.index'), $health['high_risk'] > 0 ? 'bad' : 'good');
        }

        return [
            'key' => 'support',
            'title' => 'Support and customers',
            'intro' => 'What customers are waiting for, and which customers need looking after.',
            'stats' => $stats,
            'panels' => $panels,
            'notes' => $notes,
        ];
    }

    public function flow(User $user, HomePeriod $period): ?array
    {
        if (! $this->can($user, 'view-support')) {
            return null;
        }

        $bounds = [$period->start(), $period->end()];
        $notes = [];
        $opened = CompanySupportTicket::query()->whereBetween('created_at', $bounds)->count();
        $resolved = CompanySupportTicket::query()->whereBetween('resolved_at', $bounds);
        $resolvedCount = (clone $resolved)->count();

        $stats = [
            $this->stat('tickets_opened', 'Tickets opened', $opened, 'Raised in the period', route('company.support.index')),
            $this->stat('tickets_resolved', 'Tickets resolved', $resolvedCount, 'Marked resolved in the period', route('company.support.index'), 'good'),
        ];

        $replies = $this->replyMinutes(CompanySupportTicket::query()->whereBetween('created_at', $bounds));
        $middle = $this->median($replies);

        if ($middle !== null) {
            $stats[] = $this->stat('first_reply_period', 'Median first reply', $this->duration($middle), 'Over '.$replies->count().' ticket'.($replies->count() === 1 ? '' : 's').' raised in the period', route('company.support.index'));
        } else {
            $notes[] = $this->note('first_reply_period', 'First-reply time', 'No ticket raised in this period has been replied to, so there is nothing to take a median of.');
        }

        if (CompanySupportSlaTarget::query()->exists()) {
            $targeted = (clone $resolved)->whereNotNull('resolution_due_at');
            $total = (clone $targeted)->count();
            $onTime = (clone $targeted)->whereColumn('resolved_at', '<=', 'resolution_due_at')->count();

            if ($total > 0) {
                $stats[] = $this->stat('resolved_on_time', 'Resolved within target', round(100 * $onTime / $total).'%', "{$onTime} of {$total} resolved ticket".($total === 1 ? '' : 's').' that had a target', route('company.support.index'), $onTime === $total ? 'good' : 'watch');
            } else {
                $notes[] = $this->note('resolved_on_time', 'Resolved within target', 'No ticket with a resolution target was resolved in this period.');
            }
        }

        return $this->section('In the period', 'Across the whole support desk.', $stats, $notes);
    }

    public function personal(User $user, HomePeriod $period): ?array
    {
        if (! $this->can($user, 'view-support')) {
            return null;
        }

        $bounds = [$period->start(), $period->end()];
        $employee = $this->employeeOf($user);
        $stats = [
            $this->stat('my_resolved', 'Tickets you resolved', CompanySupportTicket::query()->where('resolved_by', $user->id)->whereBetween('resolved_at', $bounds)->count(), 'Marked resolved by you in the period', route('company.support.index', $employee ? ['assigned_to' => $employee->id] : [])),
        ];
        $notes = [];

        if ($employee) {
            $mine = CompanySupportTicket::query()->where('assigned_to', $employee->id);
            $middle = $this->median($this->replyMinutes((clone $mine)->whereBetween('first_responded_at', $bounds)));

            if ($middle !== null) {
                $stats[] = $this->stat('my_first_reply', 'Your median first reply', $this->duration($middle), 'On tickets assigned to you that got a first reply in the period');
            }

            $open = (clone $mine)->open();
            $stats[] = $this->stat('my_open', 'Open with you now', (clone $open)->count(), 'Right now, whatever the period', route('company.support.index', ['assigned_to' => $employee->id]));
            $stats[] = $this->stat('my_overdue', 'Yours past their time', (clone $open)->whereNotNull('resolution_due_at')->where('resolution_due_at', '<', now())->count(), 'Open tickets of yours that missed the target', route('company.support.index', ['assigned_to' => $employee->id]), 'watch');
        } else {
            $notes[] = $this->note('my_tickets', 'Tickets assigned to you', 'No employee record is linked to your login, so no ticket can be assigned to you.');
        }

        return $this->section('Your work', 'Only tickets you resolved or that are assigned to you.', $stats, $notes);
    }

    public function team(User $user, HomePeriod $period): ?array
    {
        if (! $this->can($user, 'view-support')) {
            return null;
        }

        $team = $this->teamOf($user, $this->can($user, 'manage-support-targets'), 'The whole support desk');

        if ($team === null) {
            return null;
        }

        $bounds = [$period->start(), $period->end()];
        $people = CompanyEmployee::query()->with('user:id,name');

        if ($team['ids']->isNotEmpty()) {
            $people->whereIn('id', $team['ids']->all());
        } else {
            /* The whole desk is whoever holds a ticket or has resolved one in the period, not every employee in the company. */
            $holders = CompanySupportTicket::query()->whereNotNull('assigned_to')->where(fn ($query) => $query->open()->orWhereBetween('resolved_at', $bounds))->distinct()->pluck('assigned_to');
            $people->whereIn('id', $holders->all());
        }

        $people = $people->get();
        $users = $people->pluck('user_id');
        $resolved = CompanySupportTicket::query()->whereIn('resolved_by', $users)->whereBetween('resolved_at', $bounds)->toBase()->selectRaw('resolved_by, COUNT(*) AS n')->groupBy('resolved_by')->pluck('n', 'resolved_by');
        $open = CompanySupportTicket::query()->open()->whereIn('assigned_to', $people->pluck('id'))->toBase()->selectRaw('assigned_to, COUNT(*) AS n')->groupBy('assigned_to')->pluck('n', 'assigned_to');

        $rows = $people->map(function (CompanyEmployee $person) use ($resolved, $open, $bounds) {
            $middle = $this->median($this->replyMinutes(CompanySupportTicket::query()->where('assigned_to', $person->id)->whereBetween('first_responded_at', $bounds)));

            return [
                'title' => $person->user?->name ?? $person->employee_code,
                'detail' => $person->designation,
                'href' => route('company.support.index', ['assigned_to' => $person->id]),
                'resolved' => (int) ($resolved[$person->user_id] ?? 0),
                'values' => [(int) ($resolved[$person->user_id] ?? 0), (int) ($open[$person->id] ?? 0), $middle === null ? '—' : $this->duration($middle)],
            ];
        })->sortBy([['resolved', 'desc'], ['title', 'asc']])->take(self::TEAM_ROWS)->map(fn (array $row) => collect($row)->except('resolved')->all())->values()->all();

        return $this->teamTable('Desk by person', 'Most tickets resolved in the period first.', $team['scope'], ['Resolved', 'Open now', 'Median first reply'], $rows, 'Nobody holds or has resolved a ticket in this period.');
    }

    public function queues(User $user): array
    {
        $queues = parent::queues($user);
        $employee = $this->employeeOf($user);

        if ($employee && $this->can($user, 'view-support') && CompanySupportSlaTarget::query()->exists()) {
            $late = CompanySupportTicket::query()->with('organization:id,name')->open()->where('assigned_to', $employee->id)->whereNotNull('resolution_due_at')->where('resolution_due_at', '<', now())->orderBy('resolution_due_at');

            $queues[] = $this->panel(
                'my_overdue',
                'Yours past their time',
                'Your open tickets that missed their resolution target, longest late first.',
                (clone $late)->count(),
                'None of your tickets is past its target.',
                $late->limit(self::WORKLIST)->get()->map(fn (CompanySupportTicket $ticket) => [
                    'title' => $ticket->subject,
                    'detail' => $ticket->organization?->name ?? 'Customer',
                    'meta' => 'Due '.$ticket->resolution_due_at?->diffForHumans(),
                    'href' => route('company.support.show', $ticket),
                ])->values()->all(),
            );
        }

        return $queues;
    }

    /**
     * Minutes from a ticket being raised to its first reply, for the tickets in this query that have one.
     *
     * @param  Builder<CompanySupportTicket>  $tickets
     * @return Collection<int, int>
     */
    private function replyMinutes(Builder $tickets): Collection
    {
        return $tickets->whereNotNull('first_responded_at')->limit(5000)->get(['created_at', 'first_responded_at'])
            ->map(fn (CompanySupportTicket $ticket) => (int) round($ticket->created_at->diffInSeconds($ticket->first_responded_at, false) / 60))
            ->filter(fn (int $minutes) => $minutes >= 0)
            ->values();
    }
}
