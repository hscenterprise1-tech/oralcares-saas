<?php

/*
 * Load shape for the Command Center: many customers, contracts, clinics, branches and open bills.
 * Throwaway QA database only. The size is read from SCALE (customers); everything else follows it.
 */

use Illuminate\Support\Facades\DB;

if (DB::connection()->getDatabaseName() !== 'oralcares_p3_qa') {
    throw new RuntimeException('Refusing to run: not the QA database.');
}

$n = (int) (getenv('SCALE') ?: 20000);
$now = now()->toDateTimeString();
$started = microtime(true);
$chunk = 1000;

for ($offset = 0; $offset < $n; $offset += $chunk) {
    $size = min($chunk, $n - $offset);
    $orgs = [];
    for ($i = 0; $i < $size; $i++) {
        $k = $offset + $i;
        $orgs[] = ['name' => "Scale Customer {$k}", 'type' => 'clinic', 'role' => 'customer', 'created_at' => now()->subDays($k % 200)->toDateTimeString(), 'updated_at' => $now];
    }
    DB::table('organizations')->insert($orgs);
    $firstId = (int) DB::table('organizations')->orderByDesc('id')->limit(1)->value('id') - $size + 1;

    $subs = $snaps = $clinics = [];
    for ($i = 0; $i < $size; $i++) {
        $id = $firstId + $i;
        $k = $offset + $i;
        $status = match (true) {
            $k % 25 === 0 => 'suspended',
            $k % 17 === 0 => 'expired',
            $k % 31 === 0 => 'cancelled',
            default => 'active',
        };
        $days = ($k % 150) - 20;
        $subs[] = ['organization_id' => $id, 'status' => $status, 'starts_at' => now()->subMonths(6)->toDateTimeString(), 'ends_at' => now()->addDays($days)->toDateTimeString(), 'trial_ends_at' => $k % 11 === 0 ? now()->addDays(5)->toDateTimeString() : null, 'mrr' => 1000 + ($k % 9) * 500, 'created_at' => $now, 'updated_at' => $now];
        $snaps[] = ['organization_id' => $id, 'has_subscription' => 1, 'mrr' => 1000, 'days_to_expiry' => $days, 'churn_risk' => ['Low', 'Medium', 'High'][$k % 3], 'health_score' => 40 + $k % 60, 'onboarding_status' => $k % 13 === 0 ? 'in_progress' : 'completed', 'seat_utilization_pct' => 50 + $k % 70, 'branch_utilization_pct' => 40 + $k % 80, 'stage' => 'live', 'computed_at' => $now, 'created_at' => $now, 'updated_at' => $now];
        $clinics[] = ['organization_id' => $id, 'name' => "Scale Clinic {$k}", 'slug' => "scale-clinic-{$k}", 'status' => $k % 40 === 0 ? 'suspended' : 'active', 'created_at' => $now, 'updated_at' => $now];
    }
    DB::table('company_subscriptions')->insert($subs);
    DB::statement('DELETE FROM customer_success_snapshots WHERE organization_id BETWEEN ? AND ?', [$firstId, $firstId + $size - 1]);
    DB::table('customer_success_snapshots')->insert($snaps);
    DB::table('clinics')->insert($clinics);

    $firstClinic = (int) DB::table('clinics')->orderByDesc('id')->limit(1)->value('id') - $size + 1;
    $branches = $specialties = [];
    for ($i = 0; $i < $size; $i++) {
        $clinicId = $firstClinic + $i;
        $k = $offset + $i;
        foreach ([0, 1] as $b) {
            $branches[] = ['clinic_id' => $clinicId, 'organization_id' => $firstId + $i, 'name' => "Branch {$k}-{$b}", 'slug' => "scale-branch-{$k}-{$b}", 'status' => $b === 1 && $k % 5 === 0 ? 'inactive' : 'active', 'created_at' => $now, 'updated_at' => $now];
        }
        $specialties[] = ['clinic_id' => $clinicId, 'specialty_key' => $k % 3 === 0 ? 'physiotherapy' : 'dental', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now];
    }
    DB::table('branches')->insert($branches);
    DB::table('clinic_specialties')->insert($specialties);
}

/* Open bills: approved quotations with nothing paid, a share of them late. */
$bills = max((int) ($n / 5), 100);
for ($offset = 0; $offset < $bills; $offset += $chunk) {
    $rows = [];
    for ($i = 0; $i < min($chunk, $bills - $offset); $i++) {
        $k = $offset + $i;
        $rows[] = ['quotation_number' => "QT-SCALE-{$k}", 'version' => 1, 'status' => 'approved', 'valid_until' => now()->addDays(($k % 90) - 30)->toDateString(), 'grand_total' => 12000 + ($k % 7) * 1000, 'subtotal' => 10000, 'discount' => 0, 'tax' => 0, 'created_at' => now()->subDays($k % 120)->toDateTimeString(), 'updated_at' => $now];
    }
    DB::table('company_quotations')->insert($rows);
}

echo json_encode(['customers' => $n, 'bills' => $bills, 'seconds' => round(microtime(true) - $started, 1), 'orgs_total' => DB::table('organizations')->count(), 'subs_total' => DB::table('company_subscriptions')->count(), 'clinics_total' => DB::table('clinics')->count(), 'branches_total' => DB::table('branches')->count()])."\n";
