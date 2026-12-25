<?php

use App\Models\User;
use App\Services\CommandCenter\ActivityFeedService;
use App\Services\CommandCenter\ApprovalsInboxService;
use App\Services\CommandCenter\CommandCenterService;
use App\Services\CommandCenter\ExecutiveOverviewService;
use App\Services\CommandCenter\SaasOperationsService;
use App\Services\CommandCenter\SystemHealthService;
use Illuminate\Support\Facades\DB;

if (DB::connection()->getDatabaseName() !== 'oralcares_p3_qa') {
    throw new RuntimeException('Refusing to run: not the QA database.');
}

$admin = User::query()->where('email', 'qa-master@p3.localhost')->firstOrFail();
Auth::login($admin);
setPermissionsTeamId(0);

$measure = function (string $name, callable $fn): array {
    $queries = 0;
    $slow = [];
    DB::listen(function ($q) use (&$queries, &$slow) {
        $queries++;
        if ($q->time > 100) {
            $slow[] = round($q->time).'ms '.substr(preg_replace('/\s+/', ' ', $q->sql), 0, 110);
        }
    });
    $startMemory = memory_get_peak_usage(true);
    $t = hrtime(true);
    $fn();

    return ['block' => $name, 'ms' => (int) round((hrtime(true) - $t) / 1e6), 'queries' => $queries, 'slow_over_100ms' => $slow];
};

$rows = [];
foreach ([
    'overview' => fn () => app(ExecutiveOverviewService::class)->build($admin, 'month'),
    'approvals' => fn () => app(ApprovalsInboxService::class)->build($admin),
    'operations' => fn () => app(SaasOperationsService::class)->build($admin),
    'health' => fn () => app(SystemHealthService::class)->build($admin),
    'activity' => fn () => app(ActivityFeedService::class)->build(),
] as $name => $fn) {
    $rows[] = $measure($name, $fn);
}
$rows[] = $measure('whole page', fn () => app(CommandCenterService::class)->build($admin, 'month'));
$rows[] = $measure('whole page (second run)', fn () => app(CommandCenterService::class)->build($admin, 'month'));

echo json_encode(['customers' => DB::table('organizations')->where('role', 'customer')->count(), 'peak_memory_mb' => round(memory_get_peak_usage(true) / 1048576, 1), 'rows' => $rows], JSON_PRETTY_PRINT)."\n";
