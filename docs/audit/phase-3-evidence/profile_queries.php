<?php
use App\Models\User;
use App\Services\CommandCenter\ExecutiveOverviewService;
use App\Services\CommandCenter\SaasOperationsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
if (DB::connection()->getDatabaseName() !== 'oralcares_p3_qa') { throw new RuntimeException('not the QA database'); }
$admin = User::query()->where('email', 'qa-master@p3.localhost')->firstOrFail();
Auth::login($admin); setPermissionsTeamId(0);
$o = app(ExecutiveOverviewService::class);
$ops = app(SaasOperationsService::class);
$from = CarbonImmutable::now()->startOfMonth(); $to = CarbonImmutable::now()->endOfMonth();
$log = [];
DB::listen(function ($q) use (&$log) { $log[] = [$q->time, preg_replace('/\s+/', ' ', $q->sql)]; });
$steps = [
  'organizations' => fn () => $o->organizations($from, $to),
  'footprint' => fn () => $o->footprint(true),
  'pipeline' => fn () => $o->pipeline($from, $to),
  'subscriptions' => fn () => $o->subscriptions($admin, $from, $to, true),
  'revenueBlock' => fn () => $o->revenueBlock($from, $to),
  'receivables' => fn () => $o->receivables(),
  'products' => fn () => $o->products(),
  'OPERATIONS' => fn () => $ops->build($admin),
];
foreach ($steps as $name => $f) {
  $log = []; $t = hrtime(true); $m0 = memory_get_peak_usage(true); $f();
  $ms = (int) round((hrtime(true) - $t) / 1e6);
  usort($log, fn ($a, $b) => $b[0] <=> $a[0]);
  echo sprintf("\n== %-14s %6d ms  %3d queries  peak %d MB\n", $name, $ms, count($log), round(memory_get_peak_usage(true) / 1048576));
  foreach (array_slice($log, 0, 4) as [$tm, $sql]) { echo sprintf("   %8.0f ms  %s\n", $tm, substr($sql, 0, 190)); }
}
