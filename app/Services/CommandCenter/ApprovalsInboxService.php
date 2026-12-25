<?php

declare(strict_types=1);

namespace App\Services\CommandCenter;

use App\Models\CompanyExpense;
use App\Models\CompanyLeaveRequest;
use App\Models\CompanyQuotation;
use App\Models\CompanySupportTicket;
use App\Models\PayrollPeriod;
use App\Models\TrialExtensionRequest;
use App\Models\User;
use App\PayrollPeriodStatus;
use App\Services\CRM\TrialExtensionApprovalService;
use App\Services\QuotationApprovalService;
use App\Support\PeopleScope;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Gate;

/**
 * Everything that is waiting for a signature, in one list.
 *
 * The inbox decides nothing. Each item is read through the module that owns the
 * request — the same scope, service or rule that module uses to say "this needs
 * approval" — and every button posts to that module's own route, which applies
 * its own authorization, its own separation-of-duties rule and its own audit.
 * So an approval made here is indistinguishable from one made on the module's
 * page, and an item the viewer could not decide there is shown here without
 * buttons and with the reason.
 *
 * A request type the viewer may not read is not counted and not named: a count
 * of expenses is itself a figure, and it goes only to someone who may open
 * expenses.
 *
 * What does not exist is listed rather than faked. There is no approval
 * workflow for organizations, plan changes or refunds in this application; a
 * refund is recorded directly by `manage-refunds`, and the inbox says so.
 */
class ApprovalsInboxService
{
    /** Newest requests are cut off here; the count above the list stays the true total. */
    public const PER_TYPE_LIMIT = 50;

    public function __construct(
        protected QuotationApprovalService $quotations,
        protected TrialExtensionApprovalService $trials,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $user): array
    {
        $gate = Gate::forUser($user);
        $types = [];
        $items = [];

        if ($gate->allows('view-expenses') || $gate->allows('approve-expenses')) {
            [$count, $list] = $this->expenses($user);
            $types['expense'] = ['label' => 'Expenses', 'count' => $count];
            $items = [...$items, ...$list];
        }

        if ($gate->allows('view-payroll') || $gate->allows('approve-payroll')) {
            [$count, $list] = $this->payroll($user);
            $types['payroll'] = ['label' => 'Payroll runs', 'count' => $count];
            $items = [...$items, ...$list];
        }

        if ($gate->allows('view-leave') || $gate->allows('approve-leave') || $gate->allows('manage-leave')) {
            [$count, $list] = $this->leave($user);
            $types['leave'] = ['label' => 'Leave requests', 'count' => $count];
            $items = [...$items, ...$list];
        }

        if ($gate->allows('crm.quotations.approve')) {
            [$count, $list] = $this->discounts($user);
            $types['discount'] = ['label' => 'Quotation discounts', 'count' => $count];
            $items = [...$items, ...$list];
        }

        if ($gate->allows('crm.trials.approve-extension')) {
            [$count, $list] = $this->trialExtensions($user);
            $types['trial_extension'] = ['label' => 'Trial extensions', 'count' => $count];
            $items = [...$items, ...$list];
        }

        if ($gate->allows('view-support')) {
            [$count, $list] = $this->escalations();
            $types['escalation'] = ['label' => 'Support escalations', 'count' => $count];
            $items = [...$items, ...$list];
        }

        /* Longest waiting first: the oldest request is the one somebody is already late on. */
        usort($items, fn (array $a, array $b) => strcmp((string) $a['requested_at'], (string) $b['requested_at']));

        $decisions = array_diff_key($types, ['escalation' => true]);

        return [
            /* Waiting for a decision: tickets are worked, not decided, so they are counted beside it and never in it. */
            'total' => array_sum(array_column($decisions, 'count')),
            'escalations' => $types['escalation']['count'] ?? 0,
            'attention' => array_sum(array_column($types, 'count')),
            'decidable' => count(array_filter($items, fn (array $item) => $item['can_decide'])),
            'types' => $types,
            'items' => $items,
            'limit' => self::PER_TYPE_LIMIT,
            'unavailable' => $this->unavailable(),
        ];
    }

    /**
     * @return array{0: int, 1: list<array<string, mixed>>}
     */
    protected function expenses(User $user): array
    {
        $query = CompanyExpense::query()->awaitingApproval();
        $count = (clone $query)->count();
        $canApprove = Gate::forUser($user)->allows('approve-expenses');

        $items = $query->with('submitter:id,name')->orderBy('submitted_at')->orderBy('id')->limit(self::PER_TYPE_LIMIT)->get()
            ->map(function (CompanyExpense $expense) use ($user, $canApprove) {
                $own = (int) $expense->submitted_by === (int) $user->id;
                $blocked = $own ? 'You raised this claim, so someone else has to decide it.' : null;
                $can = $canApprove && ! $own;

                return $this->item('expense', $expense->id, $expense->expense_number.' · '.$expense->description, [
                    'requester' => $expense->submitter?->name,
                    'requested_at' => $expense->submitted_at ?? $expense->created_at,
                    'amount' => (float) $expense->amount,
                    'impact' => 'Money out of the company once paid.',
                    'facts' => [
                        ['label' => 'Category', 'value' => $expense->category],
                        ['label' => 'Expense date', 'value' => $expense->expense_date?->format('d M Y')],
                        ['label' => 'Status', 'value' => $expense->status->label()],
                    ],
                    'permission' => 'approve-expenses',
                    'can_decide' => $can,
                    'blocked_reason' => $can ? null : ($blocked ?? 'You may read this claim but not approve it.'),
                    'history' => [
                        ['at' => $expense->created_at, 'actor' => $expense->submitter?->name, 'event' => 'Claim recorded'],
                        ['at' => $expense->submitted_at, 'actor' => $expense->submitter?->name, 'event' => 'Submitted for approval'],
                    ],
                    'actions' => $can ? [
                        $this->action('approve', 'Approve', route('company.finance.expenses.transition', $expense), ['status' => 'approved']),
                        $this->action('reject', 'Reject', route('company.finance.expenses.transition', $expense), ['status' => 'rejected'], 'reason', true),
                    ] : [],
                    'href' => route('company.finance.expenses.index'),
                ]);
            })->all();

        return [$count, $items];
    }

    /**
     * @return array{0: int, 1: list<array<string, mixed>>}
     */
    protected function payroll(User $user): array
    {
        $query = PayrollPeriod::query()->where('status', PayrollPeriodStatus::PendingApproval->value);
        $count = (clone $query)->count();
        $canApprove = Gate::forUser($user)->allows('approve-payroll');

        $items = $query->with('creator:id,name')->orderBy('submitted_at')->orderBy('id')->limit(self::PER_TYPE_LIMIT)->get()
            ->map(function (PayrollPeriod $period) use ($user, $canApprove) {
                $preparers = array_filter([$period->created_by, $period->calculated_by, $period->submitted_by]);
                $prepared = in_array($user->id, $preparers, true);
                $can = $canApprove && ! $prepared;

                return $this->item('payroll', $period->id, 'Payroll · '.$period->label, [
                    'requester' => $period->creator?->name,
                    'requested_at' => $period->submitted_at ?? $period->created_at,
                    'amount' => (float) $period->total_net,
                    'impact' => $period->entry_count.' '.($period->entry_count === 1 ? 'person' : 'people').' paid; net pay for the run.',
                    'facts' => [
                        ['label' => 'Period', 'value' => $period->period_start?->format('d M').' to '.$period->period_end?->format('d M Y')],
                        ['label' => 'Gross', 'value' => number_format((float) $period->total_gross, 2)],
                        ['label' => 'Deductions', 'value' => number_format((float) $period->total_deductions, 2)],
                    ],
                    'permission' => 'approve-payroll',
                    'can_decide' => $can,
                    'blocked_reason' => $can ? null : ($prepared ? 'You prepared this run, so someone else has to approve it.' : 'You may read this run but not approve it.'),
                    'history' => [
                        ['at' => $period->created_at, 'actor' => $period->creator?->name, 'event' => 'Run created'],
                        ['at' => $period->calculated_at, 'actor' => null, 'event' => 'Calculated'],
                        ['at' => $period->submitted_at, 'actor' => null, 'event' => 'Submitted for approval'],
                    ],
                    'actions' => $can ? [
                        $this->action('approve', 'Approve', route('company.people.payroll.transition', $period), ['status' => PayrollPeriodStatus::Approved->value]),
                    ] : [],
                    'href' => route('company.people.payroll.show', $period),
                ]);
            })->all();

        return [$count, $items];
    }

    /**
     * @return array{0: int, 1: list<array<string, mixed>>}
     */
    protected function leave(User $user): array
    {
        $query = CompanyLeaveRequest::query()->pending();
        $count = (clone $query)->count();

        $items = $query->with(['employee.user:id,name', 'leaveType:id,name'])->orderBy('submitted_at')->orderBy('id')->limit(self::PER_TYPE_LIMIT)->get()
            ->map(function (CompanyLeaveRequest $leave) use ($user) {
                $via = PeopleScope::approvalRouteFor($user, $leave);
                $name = $leave->employee?->user?->name;

                return $this->item('leave', $leave->id, ($name ?? 'Employee').' · '.($leave->leaveType?->name ?? 'Leave'), [
                    'requester' => $name,
                    'requested_at' => $leave->submitted_at ?? $leave->created_at,
                    'amount' => null,
                    'impact' => rtrim(rtrim(number_format((float) $leave->total_days, 1), '0'), '.').' day(s) away from work.',
                    'facts' => [
                        ['label' => 'From', 'value' => $leave->start_date?->format('d M Y')],
                        ['label' => 'To', 'value' => $leave->end_date?->format('d M Y')],
                        ['label' => 'Reason', 'value' => $leave->reason],
                    ],
                    'permission' => 'approve-leave',
                    'can_decide' => $via !== null,
                    'blocked_reason' => $via !== null ? null : 'You may not decide this request: it is your own, or you are neither the manager nor in HR.',
                    'history' => [
                        ['at' => $leave->submitted_at ?? $leave->created_at, 'actor' => $name, 'event' => 'Requested'],
                    ],
                    'actions' => $via !== null ? [
                        $this->action('approve', 'Approve', route('company.people.leave.decide', $leave), ['decision' => 'approved'], 'note', false, false),
                        $this->action('reject', 'Reject', route('company.people.leave.decide', $leave), ['decision' => 'rejected'], 'note', true, false),
                    ] : [],
                    'href' => route('company.people.leave.index'),
                ]);
            })->all();

        return [$count, $items];
    }

    /**
     * @return array{0: int, 1: list<array<string, mixed>>}
     */
    protected function discounts(User $user): array
    {
        $pending = $this->quotations->pendingForUser($user);
        /* The service gives only "3 days ago"; the real moment is needed to put the longest wait first. */
        $since = CompanyQuotation::query()->whereIn('id', array_column($pending, 'quotation_id'))->pluck('updated_at', 'id');

        $items = array_map(fn (array $row) => $this->item('discount', $row['quotation_id'], $row['quotation_number'].' · '.$row['company_name'], [
            'requester' => $row['requested_by'],
            'requested_at' => $since[$row['quotation_id']] ?? null,
            'requested_label' => $row['time_ago'],
            'amount' => $row['discount'],
            'impact' => ($row['discount_percent'] !== null ? $row['discount_percent'].'% ' : '').'discount on a quotation to '.$row['company_name'].'.',
            'facts' => array_values(array_filter([
                ['label' => 'Contact', 'value' => $row['contact_name'] ?: null],
                ['label' => 'City', 'value' => $row['city']],
            ], fn (array $fact) => $fact['value'] !== null)),
            'permission' => 'approve-discounts',
            'can_decide' => true,
            'blocked_reason' => null,
            'history' => [['at' => null, 'actor' => $row['requested_by'], 'event' => 'Discount requested '.$row['time_ago']]],
            'actions' => [
                $this->action('approve', 'Approve', route('company.crm.quotations.approve', $row['quotation_id']), [], 'notes', false, false),
                $this->action('reject', 'Reject', route('company.crm.quotations.reject', $row['quotation_id']), [], 'reason', true),
            ],
            'href' => route('company.crm.quotations.show', $row['quotation_id']),
        ]), $pending);

        return [count($items), $items];
    }

    /**
     * @return array{0: int, 1: list<array<string, mixed>>}
     */
    protected function trialExtensions(User $user): array
    {
        $pending = $this->trials->pendingForUser($user);
        $since = TrialExtensionRequest::query()->whereIn('id', array_column($pending, 'id'))->pluck('created_at', 'id');

        $items = array_map(fn (array $row) => $this->item('trial_extension', $row['id'], $row['company_name'].' · +'.$row['additional_days'].' trial days', [
            'requester' => $row['requested_by'],
            'requested_at' => $since[$row['id']] ?? null,
            'requested_label' => $row['time_ago'],
            'amount' => null,
            'impact' => 'Keeps '.$row['company_name'].' on a free trial for '.$row['additional_days'].' more day(s).',
            'facts' => array_values(array_filter([
                ['label' => 'Reason', 'value' => $row['reason']],
                ['label' => 'City', 'value' => $row['city']],
            ], fn (array $fact) => $fact['value'] !== null && $fact['value'] !== '')),
            'permission' => 'approve-trial-extensions',
            'can_decide' => true,
            'blocked_reason' => null,
            'history' => [['at' => null, 'actor' => $row['requested_by'], 'event' => 'Extension requested '.$row['time_ago']]],
            'actions' => [
                $this->action('approve', 'Approve', route('company.crm.trials.extension-requests.approve', [$row['trial_id'], $row['id']]), [], null, false, false),
                $this->action('reject', 'Reject', route('company.crm.trials.extension-requests.reject', [$row['trial_id'], $row['id']]), [], 'rejection_reason', true),
            ],
            'href' => route('company.crm.trials.show', $row['trial_id']),
        ]), $pending);

        return [count($items), $items];
    }

    /**
     * Open tickets that are urgent or have run past an SLA target.
     *
     * The ticket model has no escalation level, so "needs escalating" is read
     * from the two facts it does have: an urgent priority, and a target that
     * has been missed. There is nothing to decide on a ticket, so these carry no
     * approve or reject — only the way to open it.
     *
     * @return array{0: int, 1: list<array<string, mixed>>}
     */
    protected function escalations(): array
    {
        $query = CompanySupportTicket::query()->open()->where(function ($query) {
            $query->where('priority', 'urgent')
                ->orWhere(fn ($due) => $due->whereNull('first_responded_at')->where('first_response_due_at', '<', now()))
                ->orWhere('resolution_due_at', '<', now());
        });
        $count = (clone $query)->count();

        $items = $query->with(['events' => fn ($events) => $events->with('actor:id,name')->latest('id')->limit(5)])->orderBy('created_at')->limit(self::PER_TYPE_LIMIT)->get()
            ->map(function (CompanySupportTicket $ticket) {
                $reasons = array_values(array_filter([
                    $ticket->priority?->value === 'urgent' ? 'Urgent priority' : null,
                    $ticket->first_responded_at === null && $ticket->first_response_due_at?->isPast() ? 'First reply overdue' : null,
                    $ticket->resolution_due_at?->isPast() ? 'Resolution overdue' : null,
                ]));

                return $this->item('escalation', $ticket->id, $ticket->reference.' · '.$ticket->subject, [
                    'requester' => $ticket->reporter_name,
                    'requested_at' => $ticket->created_at,
                    'amount' => null,
                    'impact' => implode(' · ', $reasons),
                    'facts' => [
                        ['label' => 'Status', 'value' => $ticket->status?->label()],
                        ['label' => 'Category', 'value' => $ticket->category],
                    ],
                    'permission' => 'manage-support',
                    'can_decide' => false,
                    'blocked_reason' => 'A ticket is worked, not approved. Open it to reply or reassign.',
                    'history' => $ticket->events->reverse()->map(fn ($event) => [
                        'at' => $event->created_at,
                        'actor' => $event->actor?->name,
                        'event' => ucfirst(str_replace('_', ' ', (string) ($event->event_type ?: 'updated'))),
                    ])->values()->all(),
                    'actions' => [],
                    'href' => route('company.support.show', $ticket),
                ]);
            })->all();

        return [$count, $items];
    }

    /**
     * What this application has no approval workflow for, and where the same
     * decision is made instead.
     *
     * @return list<array{key: string, label: string, reason: string}>
     */
    public function unavailable(): array
    {
        return [
            ['key' => 'organization', 'label' => 'Organization approvals', 'reason' => 'No approval step exists for creating or activating a customer organization; a won deal provisions it directly.'],
            ['key' => 'plan', 'label' => 'Subscription and plan approvals', 'reason' => 'Plan changes and renewals are made by Customer Success with no approval step in between. Only the discount on a quotation needs one, and it is listed above.'],
            ['key' => 'refund', 'label' => 'Refund approvals', 'reason' => 'A refund is recorded directly by someone holding the refund permission and is audited, but it is not requested and then approved, so there is nothing to wait on.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    protected function item(string $type, int|string $id, string $title, array $fields): array
    {
        $requestedAt = $fields['requested_at'] ?? null;

        return [
            'id' => $type.':'.$id,
            'type' => $type,
            'title' => $title,
            'requester' => $fields['requester'] ?? null,
            'requested_at' => $requestedAt instanceof CarbonInterface ? $requestedAt->toIso8601String() : '',
            'requested_label' => $requestedAt instanceof CarbonInterface ? $requestedAt->diffForHumans() : ($fields['requested_label'] ?? null),
            'amount' => $fields['amount'] ?? null,
            'impact' => $fields['impact'] ?? null,
            'facts' => $fields['facts'] ?? [],
            'permission' => $fields['permission'] ?? null,
            'can_decide' => (bool) ($fields['can_decide'] ?? false),
            'blocked_reason' => $fields['blocked_reason'] ?? null,
            'history' => array_map(fn (array $event) => [
                'at' => $event['at'] instanceof CarbonInterface ? $event['at']->toIso8601String() : null,
                'actor' => $event['actor'],
                'event' => $event['event'],
            ], array_values(array_filter($fields['history'] ?? [], fn (array $event) => $event['at'] !== null || ($event['actor'] ?? null) !== null))),
            'actions' => $fields['actions'] ?? [],
            'href' => $fields['href'] ?? null,
        ];
    }

    /**
     * One button: where it posts, what it sends, and what extra the module asks for.
     *
     * @param  array<string, string>  $payload
     * @return array<string, mixed>
     */
    protected function action(string $key, string $label, string $url, array $payload, ?string $noteField = null, bool $destructive = false, bool $noteRequired = true): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'url' => $url,
            'payload' => $payload,
            'note_field' => $noteField,
            /* A reject must say why; an approve may add a note but never has to. */
            'note_required' => $noteField !== null && $destructive && $noteRequired,
            'destructive' => $destructive,
        ];
    }
}
