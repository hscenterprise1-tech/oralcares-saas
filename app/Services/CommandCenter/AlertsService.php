<?php

declare(strict_types=1);

namespace App\Services\CommandCenter;

use App\Models\CompanyEmployee;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\Services\People\WorkplaceNotifier;
use App\Services\Security\SecurityAudit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Alerts: conditions the business should know about, and what the people who
 * run it did about each.
 *
 * An alert is never stored. It is derived, on every request, from the same
 * blocks the page already shows — a late bill, a failed provisioning run, a
 * check that has gone amber — so an alert cannot outlive its cause or claim a
 * number the page does not show. Each carries a stable reference (`payments.
 * late_bills`, `provisioning.run:12`) that is the same on every request.
 *
 * What people do with an alert — acknowledge, assign an owner, resolve with a
 * note, reopen — is written to the append-only, hash-chained security trail as
 * `command_center.alert.*` events, and an alert's current state is whatever its
 * latest events say. That is also its history, in order, with who and when.
 * Nothing new has to be stored for this, and nothing can be edited afterwards.
 *
 * A resolution holds while the cause is the same cause: an alert with a known
 * start (a failed run, the last failed job) comes back the moment something
 * newer than the resolution happens, and one without a start (a standing
 * condition) comes back after {@see self::RESOLUTION_HOLD_DAYS} days if it is
 * still true. A dedicated alerts table would remove that second rule; it is a
 * schema change and has not been asked for.
 */
class AlertsService
{
    public const EVENT_PREFIX = 'command_center.alert.';

    public const ACTIONS = ['acknowledged', 'assigned', 'resolved', 'reopened'];

    /** A standing condition that is still true this many days after it was resolved is raised again. */
    public const RESOLUTION_HOLD_DAYS = 7;

    /** Refused actions in a day before the security alert is raised. */
    public const SECURITY_REFUSALS_WARNING = 10;

    /** A request left waiting longer than this makes the approvals alert a warning rather than a notice. */
    public const APPROVAL_AGED_DAYS = 3;

    public const SEVERITIES = ['critical' => 0, 'warning' => 1, 'info' => 2];

    /**
     * @param  array<string, mixed>  $blocks  The blocks already built for this viewer: overview, operations, health, approvals.
     * @return array<string, mixed>
     */
    public function build(User $user, array $blocks): array
    {
        $derived = $this->derive($blocks);
        $events = $this->events(array_column($derived, 'ref'));
        $alerts = array_map(fn (array $alert) => $this->withState($alert, $events[$alert['ref']] ?? []), $derived);

        usort($alerts, fn (array $a, array $b) => [self::SEVERITIES[$a['severity']], $a['title']] <=> [self::SEVERITIES[$b['severity']], $b['title']]);

        $active = array_values(array_filter($alerts, fn (array $alert) => $alert['state'] !== 'resolved'));
        $silenced = array_values(array_filter($alerts, fn (array $alert) => $alert['state'] === 'resolved'));

        return [
            'active' => $active,
            'silenced' => $silenced,
            'counts' => [
                'open' => count(array_filter($active, fn (array $alert) => $alert['state'] === 'open')),
                'acknowledged' => count(array_filter($active, fn (array $alert) => $alert['state'] === 'acknowledged')),
                'critical' => count(array_filter($active, fn (array $alert) => $alert['severity'] === 'critical')),
                'silenced' => count($silenced),
            ],
            'history' => $this->recentHistory(),
            'assignees' => $this->assignees(),
        ];
    }

    /**
     * Whether this reference is one of the alerts the viewer can currently see.
     *
     * @param  array<string, mixed>  $blocks
     */
    public function find(array $blocks, string $ref): ?array
    {
        foreach ($this->derive($blocks) as $alert) {
            if ($alert['ref'] === $ref) {
                return $alert;
            }
        }

        return null;
    }

    public function acknowledge(User $actor, array $alert, ?string $note): void
    {
        $this->record($actor, 'acknowledged', $alert, ['note' => $this->clean($note)]);
    }

    public function assign(User $actor, array $alert, int $assigneeId, ?string $note): void
    {
        $assignee = collect($this->assignees())->firstWhere('id', $assigneeId);

        if ($assignee === null) {
            throw new InvalidArgumentException('That person is not active Company staff.');
        }

        $this->record($actor, 'assigned', $alert, ['assignee_id' => $assigneeId, 'assignee_name' => $assignee['name'], 'note' => $this->clean($note)]);

        $person = User::query()->find($assigneeId);

        if ($person !== null && $person->id !== $actor->id) {
            app(WorkplaceNotifier::class)->send($person, 'An alert was assigned to you', $alert['title'], route('company.command-center.index'));
        }
    }

    public function resolve(User $actor, array $alert, string $note): void
    {
        $note = $this->clean($note);

        if ($note === null) {
            throw new InvalidArgumentException('Say what was done, so the next person can see it.');
        }

        $this->record($actor, 'resolved', $alert, ['note' => $note]);
    }

    public function reopen(User $actor, array $alert, ?string $note): void
    {
        $this->record($actor, 'reopened', $alert, ['note' => $this->clean($note)]);
    }

    /**
     * Every condition that is true now, from blocks the viewer is allowed to
     * see. A block that was withheld produces no alerts, so an alert never
     * leaks a figure its viewer could not have opened.
     *
     * @param  array<string, mixed>  $blocks
     * @return list<array<string, mixed>>
     */
    public function derive(array $blocks): array
    {
        $overview = $blocks['overview'] ?? [];
        $operations = $blocks['operations'] ?? [];
        $health = $blocks['health'] ?? [];
        $approvals = $blocks['approvals'] ?? [];
        $alerts = [];

        $add = function (string $ref, string $category, string $severity, string $title, string $detail, ?string $href, ?string $since = null) use (&$alerts): void {
            $alerts[] = compact('ref', 'category', 'severity', 'title', 'detail', 'href', 'since');
        };
        $money = fn (float $amount): string => '₹'.number_format($amount, 0);

        $receivables = $overview['receivables'] ?? null;
        if ($receivables && $receivables['late'] > 0) {
            $add('payments.late_bills', 'payments', 'warning', "{$receivables['late']} bill(s) are past their due date", $money($receivables['late_amount']).' is owed on bills past their date.', route('company.finance.payments.index'));
        }
        $oldest = $receivables['ageing'][2]['value'] ?? 0;
        if ($oldest > 0) {
            $add('payments.over_60_days', 'payments', 'critical', 'Money has been owed for over 60 days', $money((float) $oldest).' has been outstanding longer than 60 days and is getting hard to collect.', route('company.finance.payments.index'));
        }

        $subscriptions = $overview['subscriptions'] ?? null;
        if ($subscriptions) {
            if ($subscriptions['renewals_due']['d30'] > 0) {
                $add('renewals.due_30', 'payments', 'info', "{$subscriptions['renewals_due']['d30']} contract(s) renew within 30 days", 'Renewals need a bill raised and a conversation before the end date.', route('company.customer-success.renewals.index'));
            }
            if ($subscriptions['past_end_date'] > 0) {
                $add('business.past_end_date', 'business', 'warning', "{$subscriptions['past_end_date']} active contract(s) are past their end date", 'The customer is still using the product on a contract that has ended.', route('company.customer-success.renewals.index'));
            }
            if ($subscriptions['may_leave'] > 0) {
                $add('business.may_leave', 'business', 'warning', "{$subscriptions['may_leave']} customer(s) are at high risk of leaving", 'Customer Success rates their churn risk high or critical.', route('company.customer-success.accounts.index'));
            }
        }

        $trials = $operations['trials'] ?? null;
        if ($trials && $trials['ending_soon'] > 0) {
            $add('renewals.trials_ending', 'payments', 'warning', "{$trials['ending_soon']} trial(s) end within ".SaasOperationsService::ENDING_SOON_DAYS.' days', 'A trial that ends without a decision loses the customer by default.', route('company.crm.trials.index'));
        }

        foreach (($operations['provisioning']['worklist'] ?? []) as $run) {
            $add('provisioning.run:'.$run['id'], 'provisioning', 'critical', 'Provisioning failed'.($run['organization'] ? " for {$run['organization']}" : ''), trim(($run['stage'] ? "At the {$run['stage']} stage after {$run['attempts']} attempt(s). " : '').($run['error'] ?? '')), $run['href'], $run['failed_at']);
        }

        $health_checks = $health['checks'] ?? [];
        foreach ($health_checks as $check) {
            if (! in_array($check['status'], [SystemHealthService::WARNING, SystemHealthService::CRITICAL], true)) {
                continue;
            }

            $integration = in_array($check['key'], ['whatsapp', 'email'], true);
            $add('system.'.$check['key'], $integration ? 'integrations' : 'operations', $check['status'] === SystemHealthService::CRITICAL ? 'critical' : 'warning', $check['label'].': '.($check['status'] === SystemHealthService::CRITICAL ? 'needs attention now' : 'needs a look'), $check['summary'], $integration ? route('company.integrations.index') : null, $check['key'] === 'failed_jobs' ? $this->latestFailedJob() : null);
        }

        $refused = (int) ($health['incidents']['refused_actions'] ?? 0);
        if ($refused >= self::SECURITY_REFUSALS_WARNING) {
            $add('security.refused_actions', 'security', 'warning', "{$refused} actions were refused in the last day", 'Sign-ins or privileged actions were turned down. A burst can mean someone is probing an account.', route('company.audit.index'), $this->latestRefusal());
        }

        if (($approvals['total'] ?? 0) > 0) {
            $aged = collect($approvals['items'] ?? [])->contains(fn (array $item) => $item['requested_at'] !== '' && CarbonImmutable::parse($item['requested_at'])->lt(now()->subDays(self::APPROVAL_AGED_DAYS)));
            $add('approvals.pending', 'approvals', $aged ? 'warning' : 'info', "{$approvals['total']} request(s) are waiting for a decision", $aged ? 'At least one has waited more than '.self::APPROVAL_AGED_DAYS.' days.' : 'Open the approvals inbox to decide them.', null);
        }

        $entitlements = $operations['entitlements'] ?? null;
        if ($entitlements && ($entitlements['seats_over'] > 0 || $entitlements['branches_over'] > 0)) {
            $add('operations.over_entitlement', 'operations', 'warning', ($entitlements['seats_over'] + $entitlements['branches_over']).' customer(s) are over what they bought', "{$entitlements['seats_over']} over their seats and {$entitlements['branches_over']} over their branches: an upgrade conversation or a limit that is not enforced.", route('company.customer-success.accounts.index'));
        }

        $customerHealth = $operations['customer_health'] ?? null;
        if ($customerHealth && $customerHealth['accounts'] > 0 && $customerHealth['snapshot_is_stale']) {
            $add('operations.snapshot_stale', 'operations', 'warning', 'Customer health figures are out of date', 'The Customer Success snapshot that health, renewals and onboarding counts are read from was last computed more than a day ago.', null, null);
        }

        return $alerts;
    }

    /**
     * @param  array<string, mixed>  $alert
     * @param  list<array<string, mixed>>  $events  Oldest first.
     * @return array<string, mixed>
     */
    protected function withState(array $alert, array $events): array
    {
        $state = 'open';
        $acknowledged = null;
        $owner = null;
        $resolution = null;

        foreach ($events as $event) {
            switch ($event['action']) {
                case 'acknowledged':
                    $state = 'acknowledged';
                    $acknowledged = $event;
                    break;
                case 'assigned':
                    $owner = ['id' => $event['assignee_id'], 'name' => $event['assignee_name'], 'by' => $event['actor'], 'at' => $event['at']->toIso8601String()];
                    if ($state === 'open') {
                        $state = 'acknowledged';
                        $acknowledged = $event;
                    }
                    break;
                case 'resolved':
                    $state = 'resolved';
                    $resolution = $event;
                    break;
                case 'reopened':
                    $state = 'open';
                    $acknowledged = null;
                    $resolution = null;
                    break;
            }
        }

        $returned = false;

        if ($state === 'resolved' && $resolution !== null) {
            $since = $alert['since'] ? CarbonImmutable::parse($alert['since']) : null;
            $stale = $since !== null ? $since->gt($resolution['at']) : $resolution['at']->lt(now()->subDays(self::RESOLUTION_HOLD_DAYS));

            if ($stale) {
                $state = 'open';
                $returned = true;
                $acknowledged = null;
            }
        }

        return $alert + [
            'state' => $state,
            'returned' => $returned,
            'acknowledged' => $acknowledged ? ['by' => $acknowledged['actor'], 'at' => $acknowledged['at']->toIso8601String(), 'note' => $acknowledged['note']] : null,
            'owner' => $owner,
            'resolution' => $resolution && $state === 'resolved' ? ['by' => $resolution['actor'], 'at' => $resolution['at']->toIso8601String(), 'note' => $resolution['note']] : null,
            'history' => array_map(fn (array $event) => [
                'action' => $event['action'],
                'actor' => $event['actor'],
                'at' => $event['at']->toIso8601String(),
                'note' => $event['note'],
                'assignee' => $event['assignee_name'],
            ], array_slice(array_reverse($events), 0, 8)),
        ];
    }

    /**
     * The alert events for these references, oldest first.
     *
     * @param  list<string>  $refs
     * @return array<string, list<array<string, mixed>>>
     */
    protected function events(array $refs): array
    {
        if ($refs === []) {
            return [];
        }

        $rows = SecurityAuditLog::query()
            ->where('event', 'like', self::EVENT_PREFIX.'%')
            ->where('occurred_at', '>=', now()->subDays(90))
            ->orderBy('id')
            ->get(['id', 'event', 'actor_user_id', 'context', 'occurred_at']);

        $names = User::query()->whereIn('id', $rows->pluck('actor_user_id')->filter()->unique())->pluck('name', 'id');
        $byRef = [];

        foreach ($rows as $row) {
            $ref = (string) ($row->context['alert_ref'] ?? '');

            if (! in_array($ref, $refs, true)) {
                continue;
            }

            $byRef[$ref][] = $this->shape($row, $names);
        }

        return $byRef;
    }

    /**
     * The latest alert actions of any alert, for the activity strip.
     *
     * @return list<array<string, mixed>>
     */
    protected function recentHistory(): array
    {
        $rows = SecurityAuditLog::query()
            ->where('event', 'like', self::EVENT_PREFIX.'%')
            ->orderByDesc('id')
            ->limit(15)
            ->get(['id', 'event', 'actor_user_id', 'context', 'occurred_at']);

        $names = User::query()->whereIn('id', $rows->pluck('actor_user_id')->filter()->unique())->pluck('name', 'id');

        return $rows->map(fn ($row) => $this->shape($row, $names) + ['title' => (string) ($row->context['title'] ?? $row->context['alert_ref'] ?? '')])
            ->map(fn (array $event) => ['action' => $event['action'], 'actor' => $event['actor'], 'at' => $event['at']->toIso8601String(), 'note' => $event['note'], 'assignee' => $event['assignee_name'], 'title' => $event['title']])
            ->all();
    }

    /**
     * @param  Collection<int, string>  $names
     * @return array<string, mixed>
     */
    protected function shape(SecurityAuditLog $row, $names): array
    {
        return [
            'action' => substr($row->event, strlen(self::EVENT_PREFIX)),
            'actor' => $row->actor_user_id ? ($names[$row->actor_user_id] ?? 'Someone') : 'System',
            'at' => CarbonImmutable::instance($row->occurred_at),
            'note' => $row->context['note'] ?? null,
            'assignee_id' => isset($row->context['assignee_id']) ? (int) $row->context['assignee_id'] : null,
            'assignee_name' => $row->context['assignee_name'] ?? null,
        ];
    }

    /**
     * Active Company staff who can be given an alert to look into.
     *
     * @return list<array{id: int, name: string}>
     */
    public function assignees(): array
    {
        return CompanyEmployee::query()
            ->where('employment_status', 'active')
            ->whereNotNull('user_id')
            ->join('users', 'users.id', '=', 'company_employees.user_id')
            ->orderBy('users.name')
            ->limit(200)
            ->get(['users.id as id', 'users.name as name'])
            ->map(fn ($row) => ['id' => (int) $row->id, 'name' => (string) $row->name])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $alert
     * @param  array<string, mixed>  $context
     */
    protected function record(User $actor, string $action, array $alert, array $context): void
    {
        app(SecurityAudit::class)->record(self::EVENT_PREFIX.$action, null, $context + [
            'alert_ref' => $alert['ref'],
            'title' => $alert['title'],
            'category' => $alert['category'],
            'severity' => $alert['severity'],
        ], ['actor_user_id' => $actor->id]);
    }

    protected function clean(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : mb_substr($note, 0, 1000);
    }

    protected function latestFailedJob(): ?string
    {
        $latest = DB::table('failed_jobs')->max('failed_at');

        return $latest ? CarbonImmutable::parse($latest)->toIso8601String() : null;
    }

    protected function latestRefusal(): ?string
    {
        $latest = DB::table('security_audit_logs')->whereIn('event', ['auth.refused', 'owner_mode.action_refused'])->max('occurred_at');

        return $latest ? CarbonImmutable::parse($latest)->toIso8601String() : null;
    }
}
