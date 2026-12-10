<?php

namespace App\Services\Calendar;

use App\LeadStatus;
use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyExpense;
use App\Models\CompanyQuotation;
use App\Models\CompanySupportTicket;
use App\Models\Lead;
use App\Models\MarketingCampaign;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\PaymentMethod;
use App\QuotationStatus;
use App\Support\CrmScope;
use App\SupportTicketStatus;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Everything else the business has put a date on: lead dates, quotations,
 * invoices, money in and out, payroll, support deadlines and campaigns.
 *
 * Each source asks the same permission its own list page asks, and CRM records
 * go through the same row scope, so the calendar never shows more than the page
 * behind it would.
 */
class BusinessCalendarEvents
{
    /**
     * @return list<string>
     */
    public function kinds(User $user): array
    {
        return array_keys(array_filter($this->sources($user)));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function between(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return collect(array_filter($this->sources($user)))
            ->reduce(fn (Collection $events, Closure $source) => $events->merge($source($from, $to)), collect());
    }

    /**
     * Each kind this user may see, with the query behind it; null where they may not.
     *
     * @return array<string, Closure|null>
     */
    private function sources(User $user): array
    {
        $gate = Gate::forUser($user);

        return [
            'lead' => $gate->allows('viewAny', Lead::class) ? fn ($from, $to) => $this->leadDates($user, $from, $to) : null,
            'quotation' => $gate->allows('viewAny', CompanyQuotation::class) ? fn ($from, $to) => $this->quotations($user, $from, $to) : null,
            'invoice' => $gate->allows('view-invoices') ? $this->invoices(...) : null,
            'payment' => $gate->allows('view-payments') ? $this->payments(...) : null,
            'expense' => $gate->allows('view-expenses') ? $this->expenses(...) : null,
            'payroll' => $gate->allows('view-payroll') ? $this->payroll(...) : null,
            'ticket' => $gate->allows('view-support') ? $this->tickets(...) : null,
            'campaign' => $gate->allows('view-marketing') ? fn ($from, $to) => $this->campaigns($user, $from, $to) : null,
        ];
    }

    /**
     * The day a lead was added, the day it is expected to close, its win-back call and its expected go-live day.
     * Follow-ups are not read from here: a lead's follow-up date is derived from
     * its tasks, which are already on the calendar.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function leadDates(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $dated = fn (string $column) => CrmScope::leads($user)
            ->with('assignedUser:id,name')
            ->whereDate($column, '>=', $from->toDateString())
            ->whereDate($column, '<=', $to->toDateString())
            ->orderBy($column)
            ->limit(CalendarEvent::LIMIT);

        $event = fn (Lead $lead, string $key, string $title, CarbonInterface $at) => CalendarEvent::make(
            id: "{$key}-{$lead->id}",
            kind: 'lead',
            title: "{$title} — {$lead->company_name}",
            at: $at,
            href: route('company.crm.leads.show', $lead),
            detail: $title,
            facts: [$lead->assignedUser ? "Owner: {$lead->assignedUser->name}" : 'No owner'],
            owner: $lead->assignedUser,
        );

        $added = CrmScope::leads($user)
            ->with('assignedUser:id,name')
            ->whereBetween('created_at', [$from, $to])
            ->latest()
            ->limit(CalendarEvent::LIMIT)
            ->get()
            ->map(fn (Lead $lead) => CalendarEvent::make(
                id: "newlead-{$lead->id}",
                kind: 'lead',
                title: "New lead — {$lead->company_name}",
                at: $lead->created_at,
                allDay: false,
                href: route('company.crm.leads.show', $lead),
                detail: 'New lead',
                facts: [$lead->assignedUser ? "Owner: {$lead->assignedUser->name}" : 'No owner'],
                owner: $lead->assignedUser,
                happened: true,
            ));

        return collect()
            ->merge($added)
            ->merge($dated('expected_close_date')->whereNotIn('status', [LeadStatus::Won->value, LeadStatus::Lost->value])->get()
                ->map(fn (Lead $lead) => $event($lead, 'close', 'Expected to close', $lead->expected_close_date)))
            ->merge($dated('winback_scheduled_at')->get()
                ->map(fn (Lead $lead) => $event($lead, 'winback', 'Win back', $lead->winback_scheduled_at)))
            ->merge($dated('expected_go_live_date')->whereNull('lost_at')->get()
                ->map(fn (Lead $lead) => $event($lead, 'golive', 'Go-live', $lead->expected_go_live_date)));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function quotations(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return CrmScope::quotations($user)
            ->with(['lead:id,company_name,assigned_user_id', 'lead.assignedUser:id,name'])
            ->whereIn('status', [QuotationStatus::Draft->value, QuotationStatus::Sent->value, QuotationStatus::Negotiation->value])
            ->whereDate('valid_until', '>=', $from->toDateString())
            ->whereDate('valid_until', '<=', $to->toDateString())
            ->orderBy('valid_until')
            ->limit(CalendarEvent::LIMIT)
            ->get()
            ->map(fn (CompanyQuotation $quotation) => CalendarEvent::make(
                id: "quotation-{$quotation->id}",
                kind: 'quotation',
                title: 'Quote expires — '.($quotation->lead?->company_name ?? $quotation->quotation_number),
                at: $quotation->valid_until,
                href: route('company.crm.quotations.show', $quotation),
                detail: $quotation->quotation_number,
                facts: [$quotation->quotation_number, CalendarEvent::label($quotation->status)],
                amount: $quotation->grand_total,
                owner: $quotation->lead?->assignedUser,
                flag: $quotation->valid_until->toDateString() < now()->toDateString() ? 'overdue' : null,
            ));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function invoices(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return CommercialInvoice::query()
            ->with(['clinic' => $this->unscoped('id', 'name'), 'quotation.lead' => $this->unscoped('id', 'company_name')])
            ->whereNotIn('status', ['cancelled', 'void'])
            ->whereDate('due_date', '>=', $from->toDateString())
            ->whereDate('due_date', '<=', $to->toDateString())
            ->orderBy('due_date')
            ->limit(CalendarEvent::LIMIT)
            ->get()
            ->map(function (CommercialInvoice $invoice) {
                $settled = in_array($invoice->status, CommercialInvoice::NOT_RECEIVABLE, true);

                return CalendarEvent::make(
                    id: "invoice-{$invoice->id}",
                    kind: 'invoice',
                    title: 'Invoice due — '.$this->payer($invoice),
                    at: $invoice->due_date,
                    href: route('company.finance.invoices.index', ['search' => $invoice->invoice_number]),
                    detail: $invoice->invoice_number,
                    facts: [$invoice->invoice_number, CalendarEvent::label($invoice->status)],
                    amount: $invoice->final_amount,
                    flag: ! $settled && $invoice->due_date->toDateString() < now()->toDateString() ? 'overdue' : null,
                    done: $settled,
                );
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function payments(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return CommercialPayment::query()
            ->with([
                'clinic' => $this->unscoped('id', 'name'),
                'commercialInvoice.clinic' => $this->unscoped('id', 'name'),
                'commercialInvoice.quotation.lead' => $this->unscoped('id', 'company_name'),
            ])
            ->whereBetween('paid_at', [$from, $to])
            ->orderBy('paid_at')
            ->limit(CalendarEvent::LIMIT)
            ->get()
            ->map(function (CommercialPayment $payment) {
                $what = match ($payment->payment_type) {
                    CommercialPayment::TYPE_REFUND => 'Refund paid',
                    CommercialPayment::TYPE_CREDIT_NOTE => 'Credit note',
                    CommercialPayment::TYPE_VOID => 'Payment voided',
                    default => 'Payment received',
                };
                $method = (string) $payment->payment_method;

                return CalendarEvent::make(
                    id: "payment-{$payment->id}",
                    kind: 'payment',
                    title: "{$what} — ".($payment->clinic?->name ?? $this->payer($payment->commercialInvoice)),
                    at: $payment->paid_at,
                    allDay: false,
                    href: route('company.finance.payments.index'),
                    detail: $what,
                    facts: [
                        $payment->payment_type === CommercialPayment::TYPE_CREDIT_NOTE ? null : (PaymentMethod::tryFrom($method)?->label() ?? Str::headline($method)),
                        $payment->receipt_number ?? $payment->document_number,
                        $payment->commercialInvoice?->invoice_number,
                    ],
                    notes: $payment->reason,
                    amount: $payment->amount,
                    happened: true,
                );
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function expenses(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return CompanyExpense::query()
            ->whereDate('expense_date', '>=', $from->toDateString())
            ->whereDate('expense_date', '<=', $to->toDateString())
            ->orderBy('expense_date')
            ->limit(CalendarEvent::LIMIT)
            ->get()
            ->map(fn (CompanyExpense $expense) => CalendarEvent::make(
                id: "expense-{$expense->id}",
                kind: 'expense',
                title: "Expense — {$expense->description}",
                at: $expense->expense_date,
                href: route('company.finance.expenses.index'),
                detail: CalendarEvent::label($expense->category),
                facts: [CalendarEvent::label($expense->category), CalendarEvent::label($expense->status)],
                notes: $expense->notes,
                amount: $expense->amount,
            ));
    }

    /**
     * The day a pay period closes, and the day it was paid.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function payroll(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $event = fn (PayrollPeriod $period, string $key, string $title, CarbonInterface $at) => CalendarEvent::make(
            id: "{$key}-{$period->id}",
            kind: 'payroll',
            title: "{$title} — {$period->label}",
            at: $at,
            href: route('company.people.payroll.show', $period),
            detail: $title,
            facts: [CalendarEvent::label($period->status), "{$period->entry_count} on the run"],
            amount: $period->total_net,
        );

        return collect()
            ->merge(PayrollPeriod::query()
                ->whereDate('period_end', '>=', $from->toDateString())
                ->whereDate('period_end', '<=', $to->toDateString())
                ->limit(CalendarEvent::LIMIT)
                ->get()
                ->map(fn (PayrollPeriod $period) => $event($period, 'payroll-end', 'Pay period ends', $period->period_end)))
            ->merge(PayrollPeriod::query()
                ->whereBetween('paid_at', [$from, $to])
                ->limit(CalendarEvent::LIMIT)
                ->get()
                ->map(fn (PayrollPeriod $period) => $event($period, 'payroll-paid', 'Salaries paid', $period->paid_at)));
    }

    /**
     * A ticket sits on the day it is due. Until a response time has been set it
     * has no due date, so it sits on the day it was opened instead.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function tickets(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return CompanySupportTicket::query()
            ->with(['organization:id,name', 'assignee.user:id,name'])
            ->where(fn ($query) => $query
                ->whereBetween('resolution_due_at', [$from, $to])
                ->orWhere(fn ($undated) => $undated->whereNull('resolution_due_at')->whereBetween('created_at', [$from, $to])))
            ->orderBy('created_at')
            ->limit(CalendarEvent::LIMIT)
            ->get()
            ->map(function (CompanySupportTicket $ticket) {
                $settled = in_array($ticket->status, [SupportTicketStatus::Resolved, SupportTicketStatus::Closed], true);
                $agent = $ticket->assignee?->user?->name;
                $due = $ticket->resolution_due_at;

                return CalendarEvent::make(
                    id: "ticket-{$ticket->id}",
                    kind: 'ticket',
                    title: ($due ? 'Ticket due — ' : 'Ticket opened — ').$ticket->subject,
                    at: $due ?? $ticket->created_at,
                    allDay: false,
                    href: route('company.support.show', $ticket),
                    detail: $ticket->reference,
                    facts: [
                        $ticket->organization?->name,
                        $ticket->reference,
                        CalendarEvent::label($ticket->priority).' priority',
                        CalendarEvent::label($ticket->status),
                        $agent ? "Assigned to {$agent}" : 'Not assigned',
                    ],
                    notes: $ticket->body,
                    owner: $ticket->assignee?->user,
                    flag: ! $settled && $due?->isPast() ? 'overdue' : null,
                    done: $settled,
                    happened: $due === null,
                );
            });
    }

    /**
     * A campaign sits on the day it is scheduled for, or the day it went out.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function campaigns(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return MarketingCampaign::query()
            ->when($user->organization_id, fn ($query, $organizationId) => $query->where('organization_id', $organizationId))
            ->where(fn ($query) => $query
                ->whereBetween('scheduled_at', [$from, $to])
                ->orWhere(fn ($unscheduled) => $unscheduled->whereNull('scheduled_at')->whereBetween('started_at', [$from, $to])))
            ->limit(CalendarEvent::LIMIT)
            ->get()
            ->map(fn (MarketingCampaign $campaign) => CalendarEvent::make(
                id: "campaign-{$campaign->id}",
                kind: 'campaign',
                title: "Campaign — {$campaign->name}",
                at: $campaign->scheduled_at ?? $campaign->started_at,
                allDay: false,
                href: route('company.marketing.campaigns.show', $campaign),
                detail: CalendarEvent::label($campaign->status),
                facts: [CalendarEvent::label($campaign->status)],
                notes: $campaign->description,
                done: in_array($campaign->status, ['completed', 'cancelled'], true),
            ));
    }

    /** Money taken before a clinic exists still belongs to a named company: the deal's. */
    private function payer(?CommercialInvoice $invoice): string
    {
        return $invoice?->clinic?->name ?? $invoice?->quotation?->lead?->company_name ?? 'Customer';
    }

    private function unscoped(string ...$columns): Closure
    {
        return fn ($query) => $query->withoutGlobalScopes()->select($columns);
    }
}
