<?php

namespace App\Http\Controllers\Clinic;

use App\BillingStatus;
use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Services\Billing\BillingRegister;
use App\Services\ClinicContext;
use App\Support\BillingTabs;
use App\Support\ClinicAccess\ClinicAccess;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Money still due: one row per patient, the largest first, split by how old the
 * bill is (days since it was issued). The same bills and the same branches as
 * the Billing list, so the totals agree with it.
 */
class OutstandingController extends Controller
{
    /** Age bands in days: [youngest, oldest]; null means no limit. */
    private const BANDS = ['d0' => [0, 30], 'd31' => [31, 60], 'd61' => [61, 90], 'd90' => [91, null]];

    public function __construct(
        protected ClinicContext $clinicContext,
        protected BillingRegister $register,
        protected ClinicAccess $access,
    ) {}

    public function index(Request $request): Response
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $reach = $this->register->reach(ClinicPermission::BillingView);
        $filters = $this->register->filters($request);
        $band = array_key_exists((string) $request->query('age'), self::BANDS) ? (string) $request->query('age') : null;

        $open = fn (?string $of = null): Builder => $this->inBand(
            $this->register->bills($clinic->id, $reach, ['q' => $filters['q'], 'status' => null, 'from' => null, 'to' => null] + $filters)
                ->where('patient_billings.status', '!=', BillingStatus::Cancelled->value)
                ->where('patient_billings.outstanding_balance', '>', 0),
            $of,
        );

        $bands = collect(self::BANDS)->map(function (array $range, string $key) use ($open) {
            $row = $open($key)->selectRaw('sum(outstanding_balance) as due, count(*) as bills')->first();

            return ['amount' => round((float) $row->due, 2), 'bills' => (int) $row->bills];
        });

        $page = $open($band)
            ->selectRaw('patient_billings.patient_id, sum(outstanding_balance) as due, count(*) as bills, min(issued_at) as oldest')
            ->groupBy('patient_billings.patient_id')
            ->orderByDesc('due')->orderBy('patient_billings.patient_id')
            ->paginate(BillingRegister::PAGE)->withQueryString();

        $patients = Patient::query()->where('clinic_id', $clinic->id)->whereIn('id', collect($page->items())->pluck('patient_id'))->get()->keyBy('id');
        $today = ClinicClock::today();

        return Inertia::render('ClinicPortal/Billing/Outstanding', [
            'patients' => $page->through(function ($row) use ($patients, $today) {
                $patient = $patients->get($row->patient_id);
                $oldest = $row->oldest ? CarbonImmutable::parse($row->oldest, config('app.timezone'))->setTimezone(ClinicClock::timezone())->startOfDay() : null;

                return [
                    'id' => (int) $row->patient_id,
                    'name' => $patient?->name ?? 'Patient',
                    'uhid' => $patient?->uhid,
                    'phone' => $patient?->phone,
                    'url' => route('clinic.patients.show', $row->patient_id),
                    'due' => round((float) $row->due, 2),
                    'bills' => (int) $row->bills,
                    'oldest_days' => $oldest ? max(0, (int) $oldest->diffInDays($today->startOfDay())) : 0,
                ];
            }),
            'bands' => $bands,
            'total' => round((float) $bands->sum('amount'), 2),
            'filters' => ['q' => $filters['q'], 'age' => $band, 'branch' => $filters['branch']],
            'clinic_name' => $clinic->name,
            'tabs' => BillingTabs::for($this->access, array_filter(['clinic' => $request->route('clinic')], fn ($value) => is_string($value))),
        ]);
    }

    /** Bills whose age in clinic days falls in the band. */
    private function inBand(Builder $bills, ?string $band): Builder
    {
        if ($band === null) {
            return $bills;
        }
        [$youngest, $oldest] = self::BANDS[$band];
        // The first moment of the clinic day `$daysAgo` days back, as stored.
        $startOf = fn (int $daysAgo) => ClinicClock::today()->startOfDay()->subDays($daysAgo)->setTimezone(config('app.timezone'))->toDateTimeString();

        if ($youngest > 0) {
            $bills->where('patient_billings.issued_at', '<', $startOf($youngest - 1));
        }
        if ($oldest !== null) {
            $bills->where('patient_billings.issued_at', '>=', $startOf($oldest));
        }

        return $bills;
    }
}
