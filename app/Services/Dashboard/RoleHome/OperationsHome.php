<?php

declare(strict_types=1);

namespace App\Services\Dashboard\RoleHome;

use App\Models\ClinicProvisioningRun;
use App\Models\CompanyEmployee;
use App\Models\OnboardingSession;
use App\Models\Trial;
use App\Models\User;
use App\ProvisioningRunStatus;
use App\Services\CommandCenter\ApprovalsInboxService;
use App\Services\CommandCenter\CommandCenterAccess;
use App\Services\CommandCenter\SaasOperationsService;
use App\Services\CommandCenter\SystemHealthService;
use App\Support\Company\HomePeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * The operations home (blueprint 5.3): customers in setup (K25), provisioning failures (K26), usage near limits, trials
 * ending, suspended customers, what waits for a decision (K28) and, for those who may read it, platform health (K31).
 *
 * It reads the same services as the Command Center's operations, approvals and health blocks, each under the same
 * permission, so a figure here is the figure there. Counts of the whole customer book are shown only to someone whose
 * scope reaches every customer.
 */
class OperationsHome extends RoleHomeDashboard
{
    /** Whoever holds any one of these has an operations home; each block still needs its own. */
    /** Approval kinds that are about the company's own people; they are not shown on this page. */
    private const PEOPLE_TYPES = ['leave', 'payroll'];

    public const ENTRY_PERMISSIONS = ['view-provisioning', 'view-onboarding', 'view-usage', 'view-platform'];

    public function __construct(
        protected SaasOperationsService $operations,
        protected ApprovalsInboxService $approvals,
        protected SystemHealthService $health,
    ) {}

    public static function opensFor(User $user): bool
    {
        foreach (self::ENTRY_PERMISSIONS as $permission) {
            if (Gate::forUser($user)->allows($permission)) {
                return true;
            }
        }

        return false;
    }

    public function build(User $user): array
    {
        $stats = [];
        $panels = [];
        $notes = [];
        $sees = fn (string $block): bool => CommandCenterAccess::canSee($user, $block);
        $wholeBook = $this->seesWholeBook($user);

        if ($sees('provisioning')) {
            $provisioning = $this->operations->provisioning();
            $failed = (int) $provisioning['failed_open'];
            $stats[] = $this->stat('provisioning_failed', 'Provisioning failures', $failed, $failed === 0 ? 'Every setup run is moving' : 'Customers whose setup did not finish', route('company.customer-success.setup.index'), $failed > 0 ? 'bad' : 'good');
            $panels[] = $this->panel(
                'provisioning',
                'Setups that failed',
                'The stage each stopped at, and why.',
                $failed,
                'No setup run has failed.',
                collect($provisioning['worklist'])->take(self::WORKLIST)->map(fn (array $run) => [
                    'title' => $run['organization'] ?? 'Customer',
                    'detail' => 'Stopped at '.str_replace('_', ' ', (string) $run['stage']).' after '.$run['attempts'].' attempt(s)',
                    'meta' => $run['error'],
                    'href' => $run['href'],
                ])->values()->all(),
                route('company.customer-success.setup.index'),
            );
        }

        if ($sees('onboarding') && $wholeBook) {
            $onboarding = $this->operations->onboarding();
            $stats[] = $this->stat('in_setup', 'Customers in setup', (int) $onboarding['in_progress'], $onboarding['completion_rate'] === null ? 'No paying customer yet' : "{$onboarding['completion_rate']}% of paying customers finished", route('company.customer-success.setup.index'), $onboarding['in_progress'] > 0 ? 'watch' : 'good');
        }

        if ($sees('usage') && $wholeBook) {
            $entitlements = $this->operations->entitlements();
            $over = (int) $entitlements['seats_over'] + (int) $entitlements['branches_over'];
            $near = (int) $entitlements['seats_near'] + (int) $entitlements['branches_near'];
            $stats[] = $this->stat('usage_limits', 'Usage over or near the limit', $over + $near, "{$over} over what they bought · {$near} within reach of it", route('company.customer-success.accounts.index'), $over > 0 ? 'watch' : 'neutral');
        }

        if ($sees('trials')) {
            $trials = $this->operations->trials();
            $stats[] = $this->stat('trials_ending', 'Trials ending soon', (int) $trials['ending_soon'], "{$trials['running']} running · {$trials['in_grace']} in grace", route('company.crm.trials.index'), $trials['ending_soon'] > 0 ? 'watch' : 'neutral');
            $panels[] = $this->panel(
                'trials',
                'Trials about to end',
                'Each ends without a decision unless someone acts.',
                (int) $trials['ending_soon'],
                'No trial is about to end.',
                collect($trials['worklist'])->take(self::WORKLIST)->map(fn (array $trial) => ['title' => $trial['name'], 'detail' => 'Ends '.$trial['ends'], 'meta' => null, 'href' => $trial['href']])->values()->all(),
                route('company.crm.trials.index'),
            );
        }

        if ($sees('organizations') && $wholeBook) {
            $suspended = $this->operations->suspended();
            $stats[] = $this->stat('suspended', 'Suspended clinics', (int) $suspended['clinics'], "{$suspended['contracts']} suspended contract(s)", route('company.customer-success.accounts.index'), $suspended['clinics'] > 0 ? 'watch' : 'neutral');
        }

        $approvals = $this->approvals->build($user);
        $decisions = collect($approvals['types'] ?? [])->except([...self::PEOPLE_TYPES, 'escalation']);
        $waiting = (int) $decisions->sum('count');
        $decidable = collect($approvals['items'] ?? [])->filter(fn (array $item) => ! empty($item['can_decide']) && ! in_array($item['type'] ?? '', self::PEOPLE_TYPES, true))->count();

        /* People matters (leave, payroll) are decided on the People pages: they are neither counted nor listed here, so the number equals the list below. */
        if ($waiting > 0 || $decidable > 0) {
            /* Decisions are made on each request's own module; the inbox that lists them all is the Command Center's, for whoever may open it. */
            $inbox = $this->can($user, 'company.command-center') ? route('company.command-center.index').'#approvals' : null;
            $stats[] = $this->stat('approvals', 'Waiting for a decision', $waiting, "{$decidable} you can decide now", $inbox, 'watch');
        }

        if ($sees('platform')) {
            $health = $this->health->build($user);

            if (! empty($health['overall'])) {
                $stats[] = $this->stat('health', 'Platform health', ucfirst((string) $health['overall']), (($health['counts']['unavailable'] ?? 0)).' check(s) cannot be read', null, in_array($health['overall'], ['critical'], true) ? 'bad' : ($health['overall'] === 'healthy' ? 'good' : 'watch'));
            }
        }

        if (! $wholeBook) {
            $notes[] = $this->note('scope', 'Whole-book counts', 'Your account scope covers some customers, not all of them, so counts of customers in setup, usage and suspensions are not shown here.');
        }

        return [
            'key' => 'operations',
            'title' => 'Operations',
            'intro' => 'Setups, trials and customers that need an operator today.',
            'stats' => $stats,
            'panels' => $panels,
            'notes' => $notes,
        ];
    }

    public function flow(User $user, HomePeriod $period): ?array
    {
        $stats = [];
        $notes = [];
        $bounds = [$period->start(), $period->end()];

        if (CommandCenterAccess::canSee($user, 'provisioning')) {
            $runs = ClinicProvisioningRun::query()->whereBetween('created_at', $bounds);
            $by = $runs->toBase()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
            $succeeded = (int) ($by[ProvisioningRunStatus::Succeeded->value] ?? 0);
            $failed = (int) ($by[ProvisioningRunStatus::Failed->value] ?? 0);

            $stats[] = $this->stat('runs_started', 'Setups started', (int) $by->sum(), "{$succeeded} finished · {$failed} failed", route('company.customer-success.setup.index'), $failed > 0 ? 'watch' : 'neutral');
        }

        if ($this->seesWholeBook($user) && CommandCenterAccess::canSee($user, 'onboarding')) {
            $stats[] = $this->stat('setups_completed', 'Customer setups completed', OnboardingSession::query()->whereBetween('completed_at', $bounds)->count(), 'Onboarding finished in the period', route('company.customer-success.setup.index'), 'good');
        } elseif (! $this->seesWholeBook($user)) {
            $notes[] = $this->note('scope', 'Customers set up', 'Your account scope covers some customers, not all of them, so counts of whole-book setups are not shown.');
        }

        if (CommandCenterAccess::canSee($user, 'trials')) {
            $stats[] = $this->stat('trials_started', 'Trials started', Trial::query()->whereBetween('created_at', $bounds)->count(), 'Begun in the period', route('company.crm.trials.index'));
        }

        return $this->section('In the period', 'What the platform did and what operators started.', $stats, $notes);
    }

    public function personal(User $user, HomePeriod $period): ?array
    {
        if (! CommandCenterAccess::canSee($user, 'provisioning')) {
            return null;
        }

        $mine = ClinicProvisioningRun::query()->where('requested_by', $user->id)->whereBetween('created_at', [$period->start(), $period->end()]);
        $by = $mine->toBase()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
        $failed = (int) ($by[ProvisioningRunStatus::Failed->value] ?? 0);

        return $this->section('Your work', 'Only setups you started yourself.', [
            $this->stat('my_runs', 'Setups you started', (int) $by->sum(), (int) ($by[ProvisioningRunStatus::Succeeded->value] ?? 0)." finished · {$failed} failed", route('company.customer-success.setup.index'), $failed > 0 ? 'watch' : 'neutral'),
        ]);
    }

    public function team(User $user, HomePeriod $period): ?array
    {
        if (! CommandCenterAccess::canSee($user, 'provisioning')) {
            return null;
        }

        $team = $this->teamOf($user, $this->can($user, 'company.command-center'), 'Everyone who started a setup');

        if ($team === null) {
            return null;
        }

        $bounds = [$period->start(), $period->end()];
        $people = CompanyEmployee::query()->with('user:id,name');

        if ($team['ids']->isNotEmpty()) {
            $people->whereIn('id', $team['ids']->all());
        } else {
            $requesters = ClinicProvisioningRun::query()->whereNotNull('requested_by')->whereBetween('created_at', $bounds)->distinct()->pluck('requested_by');
            $people->whereIn('user_id', $requesters->all());
        }

        $people = $people->get();
        $counts = ClinicProvisioningRun::query()->whereIn('requested_by', $people->pluck('user_id'))->whereBetween('created_at', $bounds)
            ->toBase()->selectRaw('requested_by, status, COUNT(*) AS n')->groupBy('requested_by', 'status')->get()->groupBy('requested_by')->map(fn ($rows) => $rows->pluck('n', 'status'));

        $rows = $people->map(function (CompanyEmployee $person) use ($counts) {
            $by = $counts[$person->user_id] ?? collect();
            $started = (int) $by->sum();

            return [
                'title' => $person->user?->name ?? $person->employee_code,
                'detail' => $person->designation,
                'href' => null,
                'started' => $started,
                'values' => [$started, (int) ($by[ProvisioningRunStatus::Succeeded->value] ?? 0), (int) ($by[ProvisioningRunStatus::Failed->value] ?? 0)],
            ];
        })->sortBy([['started', 'desc'], ['title', 'asc']])->take(self::TEAM_ROWS)->map(fn (array $row) => collect($row)->except('started')->all())->values()->all();

        return $this->teamTable('Setups by person', 'Most setups started in the period first.', $team['scope'], ['Started', 'Finished', 'Failed'], $rows, 'Nobody started a setup in this period.');
    }

    public function queues(User $user): array
    {
        $queues = parent::queues($user);
        $inbox = $this->approvals->build($user);
        /* People matters (leave, payroll) are decided on the People pages and are not listed on the Operations page. */
        $decide = collect($inbox['items'] ?? [])->filter(fn (array $item) => ! empty($item['can_decide']) && ! in_array($item['type'] ?? '', self::PEOPLE_TYPES, true));

        if ($decide->isNotEmpty() || ($inbox['total'] ?? 0) > 0) {
            $queues[] = $this->panel(
                'my_decisions',
                'Waiting on your decision',
                'Requests whose decision is yours, longest waiting first.',
                $decide->count(),
                'Nothing is waiting on your decision.',
                $decide->take(self::WORKLIST)->map(fn (array $item) => [
                    'title' => (string) ($item['title'] ?? 'Request'),
                    'detail' => isset($item['requester']) ? 'Raised by '.$item['requester'] : null,
                    'meta' => isset($item['requested_at']) ? Carbon::parse($item['requested_at'])->diffForHumans() : null,
                    'href' => $item['href'] ?? null,
                ])->values()->all(),
            );
        }

        return $queues;
    }
}
