<?php

declare(strict_types=1);

namespace App\Services\CommandCenter;

use App\Models\Lead;
use App\Models\Organization;
use App\Models\Trial;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * The shortcuts on the Command Center.
 *
 * Every shortcut opens a page that already exists, and is offered only to a
 * viewer who passes the very check that page's route applies — the same
 * ability, not an approximation of it — so no shortcut leads to a 403.
 * A shortcut never changes anything. Acting on an alert or an approval happens
 * inside their own cards, with a confirmation where the action cannot be
 * taken back, and each of those is authorized and audited on the server.
 */
class QuickActionsService
{
    /**
     * @return list<array{key: string, label: string, hint: string, href: string, group: string}>
     */
    public function build(User $user): array
    {
        $gate = Gate::forUser($user);

        /* [key, label, hint, group, route, ability, argument] — the ability is the one on the route. */
        $catalogue = [
            ['open_customer', 'Open a customer', 'Find an account and open its page', 'Customers', 'company.customer-success.accounts.index', 'viewAny', Organization::class],
            ['view_subscription', 'View subscriptions', 'Contracts, plans and their status', 'Customers', 'company.customer-success.subscriptions.index', 'view-subscriptions', null],
            ['renewals', 'Open the renewals queue', 'Contracts coming up for renewal', 'Customers', 'company.customer-success.renewals.index', 'cs.renewals.view', null],
            ['review_payment', 'Review payments', 'Payments received and money still owed', 'Money', 'company.finance.payments.index', 'view-payments', null],
            ['review_expenses', 'Review expenses', 'Claims and what has been paid', 'Money', 'company.finance.expenses.index', 'view-expenses', null],
            ['open_escalation', 'Open the support queue', 'Tickets, urgent ones first', 'Support', 'company.support.index', 'view-support', null],
            ['open_crm_record', 'Open the deals board', 'Leads and deals in the pipeline', 'Sales', 'company.crm.deals.index', 'viewAny', Lead::class],
            ['open_trials', 'Open trials', 'Trials running and ending', 'Sales', 'company.crm.trials.index', 'viewAny', Trial::class],
            ['integrations', 'Check integrations', 'WhatsApp and other connections', 'System', 'company.integrations.index', 'view-integrations', null],
            ['audit', 'Open the audit trail', 'Who did what, and when', 'System', 'company.audit.index', 'view-audit-logs', null],
        ];

        $actions = [];

        foreach ($catalogue as [$key, $label, $hint, $group, $route, $ability, $argument]) {
            $allowed = $argument === null ? $gate->allows($ability) : $gate->allows($ability, $argument);

            if ($allowed) {
                $actions[] = ['key' => $key, 'label' => $label, 'hint' => $hint, 'href' => route($route), 'group' => $group];
            }
        }

        return $actions;
    }
}
