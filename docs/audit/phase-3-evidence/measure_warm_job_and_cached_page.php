<?php
use App\Models\User;
use App\Services\CommandCenter\ApprovalsInboxService;
use App\Services\CommandCenter\ActivityFeedService;
use App\Services\CommandCenter\CommandCenterService;
use App\Services\CommandCenter\SchedulerHeartbeat;
use App\Services\CommandCenter\SystemHealthService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
if (DB::connection()->getDatabaseName() !== 'oralcares_p3_qa') { throw new RuntimeException('not the QA database'); }
config(['command_center.cache_seconds' => 60]);
$admin = User::query()->where('email', 'qa-master@p3.localhost')->firstOrFail();
Auth::login($admin); setPermissionsTeamId(0);
SchedulerHeartbeat::beat();
$center = app(CommandCenterService::class);
Cache::forget($center->cacheKey($admin, 'month'));
$t = hrtime(true);
$done = $center->warm(['month'], $admin, true);
$warmMs = (int) round((hrtime(true) - $t) / 1e6);
$peakAfterWarm = round(memory_get_peak_usage(true) / 1048576);
$q = 0; DB::listen(function () use (&$q) { $q++; });
$timeit = function (callable $f) use (&$q) { $q = 0; $t = hrtime(true); $f(); return ['ms' => (int) round((hrtime(true) - $t) / 1e6), 'queries' => $q]; };
$result = [
  'warm_job_month' => ['status' => $done[0]['status'] ?? null, 'ms' => $warmMs, 'peak_memory_mb_after' => $peakAfterWarm],
  'page_read_after_warm' => $timeit(fn () => $center->build($admin, 'month')),
  'page_read_after_warm_again' => $timeit(fn () => $center->build($admin, 'month')),
  'approvals' => $timeit(fn () => app(ApprovalsInboxService::class)->build($admin)),
  'health' => $timeit(fn () => app(SystemHealthService::class)->build($admin)),
  'activity' => $timeit(fn () => app(ActivityFeedService::class)->build()),
];
echo json_encode($result, JSON_PRETTY_PRINT)."\n";
