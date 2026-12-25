<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every bill keeps the UPI ID its payment link and printed QR pay into, set
 * when the bill is made, so changing the clinic's or a branch's UPI never
 * silently redirects an old unpaid link. A branch may carry its own UPI ID
 * and accepted payment methods; empty means "use the clinic's".
 *
 * Bills still unpaid today get the clinic's current UPI ID as their snapshot:
 * what their links and QR codes already pay into. Bills with nothing owing keep
 * none (no QR is shown for them). Re-running changes nothing already set.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('upi_id', 120)->nullable();
            $table->json('payment_methods')->nullable();
        });
        Schema::table('patient_billings', function (Blueprint $table) {
            $table->string('upi_snapshot', 120)->nullable();
        });

        foreach (DB::table('clinics')->get(['id', 'billing_config']) as $clinic) {
            $config = is_string($clinic->billing_config) ? json_decode($clinic->billing_config, true) : (array) $clinic->billing_config;
            $upi = $config['upi_id'] ?? null;
            if (! $upi) {
                continue;
            }
            DB::table('patient_billings')->where('clinic_id', $clinic->id)->whereNull('upi_snapshot')
                ->whereIn('status', ['pending', 'partially_paid'])->where('outstanding_balance', '>', 0)->update(['upi_snapshot' => $upi]);
        }
    }

    public function down(): void
    {
        Schema::table('patient_billings', fn (Blueprint $table) => $table->dropColumn('upi_snapshot'));
        Schema::table('branches', fn (Blueprint $table) => $table->dropColumn(['upi_id', 'payment_methods']));
    }
};
