<?php
use App\Models\User;
use App\Services\CommandCenter\ExecutiveOverviewService;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable;
if (DB::connection()->getDatabaseName() !== 'oralcares_p3_qa') { throw new RuntimeException('not the QA database'); }
$admin = User::query()->where('email', 'qa-master@p3.localhost')->firstOrFail();
Auth::login($admin); setPermissionsTeamId(0);
$o = app(ExecutiveOverviewService::class);
$from = CarbonImmutable::now()->startOfMonth(); $to = CarbonImmutable::now()->endOfMonth();
$steps = [
  'organizations' => fn () => $o->organizations($from, $to),
  'footprint' => fn () => $o->footprint(true),
  'pipeline' => fn () => $o->pipeline($from, $to),
  'subscriptions' => fn () => $o->subscriptions($admin, $from, $to, true),
  'revenueBlock' => fn () => $o->revenueBlock($from, $to),
  'receivables' => fn () => $o->receivables(),
  'products' => fn () => $o->products(),
];
foreach ($steps as $name => $f) { $t = hrtime(true); $f(); echo sprintf("%-14s %6d ms   peak %d MB\n", $name, (int) round((hrtime(true) - $t) / 1e6), round(memory_get_peak_usage(true) / 1048576)); }
