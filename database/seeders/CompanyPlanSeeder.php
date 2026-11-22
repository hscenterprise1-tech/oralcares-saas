<?php

namespace Database\Seeders;

use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use Illuminate\Database\Seeder;

class CompanyPlanSeeder extends Seeder
{
    /**
     * Seed a starter catalog of packages so there's something to trial/quote
     * against on day one. All figures are placeholders — edit them (or add
     * more plans) from Sales Teams... err, Packages settings in the CRM.
     */
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Starter',
                'key' => 'starter',
                'description' => 'For single-branch clinics just getting started.',
                'price' => 4999,
                'billing_period' => 'monthly',
                'max_users' => 5,
                'max_doctors' => 2,
                'max_branches' => 1,
                'storage_limit_gb' => 10,
                'is_trial_available' => true,
                'trial_duration_days' => (int) config('crm.trial_default_days', 14),
            ],
            [
                'name' => 'Growth',
                'key' => 'growth',
                'description' => 'For growing practices with multiple doctors and branches.',
                'price' => 12999,
                'billing_period' => 'monthly',
                'max_users' => 20,
                'max_doctors' => 5,
                'max_branches' => 3,
                'storage_limit_gb' => 50,
                'is_trial_available' => true,
                'trial_duration_days' => (int) config('crm.trial_default_days', 14),
            ],
            [
                'name' => 'Enterprise',
                'key' => 'enterprise',
                'description' => 'For hospital chains and large multi-specialty groups.',
                'price' => 34999,
                'billing_period' => 'monthly',
                'max_users' => 100,
                'max_doctors' => 25,
                'max_branches' => 10,
                'storage_limit_gb' => 250,
                'is_trial_available' => true,
                'trial_duration_days' => (int) config('crm.trial_default_days', 14),
            ],
        ];

        foreach ($plans as $plan) {
            CompanyPlan::firstOrCreate(['key' => $plan['key']], $plan);
        }

        $this->seedStandardPlans();
    }

    /**
     * The approved commercial plans. Seat figures are caps on logins, not on
     * staff profiles: `max_doctors` is the doctor-seat cap, `max_staff` the
     * sub-cap for every other login (owner, reception, billing) and
     * `max_users` the ceiling over both.
     *
     * Created once and never overwritten, so a price or limit the sales team
     * later edits in Packages survives a re-seed.
     */
    private function seedStandardPlans(): void
    {
        $plans = [
            [
                'attributes' => [
                    'name' => 'Dental Standard',
                    'key' => 'dental-standard',
                    'description' => 'The full dental feature set for a single clinic: 2 doctor logins, 3 staff logins and unlimited staff profiles for payroll.',
                    'price' => 2500,
                    'billing_period' => 'monthly',
                    'max_users' => 5,
                    'max_doctors' => 2,
                    'max_staff' => 3,
                    'max_branches' => 1,
                    'storage_limit_gb' => 10,
                    'is_trial_available' => true,
                    'trial_duration_days' => (int) config('crm.trial_default_days', 14),
                ],
                'features' => ['appointments', 'patients', 'billing', 'emr', 'dental', 'whatsapp', 'inventory', 'lab', 'xray', 'analytics'],
            ],
            [
                'attributes' => [
                    'name' => 'Physio Standard',
                    'key' => 'physio-standard',
                    'description' => 'Physiotherapy for a single branch: 5 doctor logins, 1 reception login and 1 owner login.',
                    'price' => 1500,
                    'billing_period' => 'monthly',
                    'max_users' => 7,
                    'max_doctors' => 5,
                    'max_staff' => 2,
                    'max_branches' => 1,
                    'storage_limit_gb' => 10,
                    'is_trial_available' => true,
                    'trial_duration_days' => (int) config('crm.trial_default_days', 14),
                ],
                'features' => ['appointments', 'patients', 'billing', 'physiotherapy'],
            ],
        ];

        foreach ($plans as $definition) {
            $plan = CompanyPlan::firstOrCreate(['key' => $definition['attributes']['key']], $definition['attributes']);

            if ($plan->wasRecentlyCreated) {
                $plan->features()->sync(
                    CompanyFeature::query()->whereIn('key', $definition['features'])->pluck('id')->all()
                );
            }
        }
    }
}
