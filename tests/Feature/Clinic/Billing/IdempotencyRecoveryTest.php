<?php

use App\ClinicRole;
use App\Models\PatientBillingPayment;
use App\Services\BillingService;
use App\Services\Reception\IntakeSubmissions;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Support\TreatmentFixture;

/**
 * A money request whose process died after claiming its key but before saving
 * anything leaves a claim with no result. The same user's retry takes that
 * claim over once it has been silent long enough; it is never deleted, never
 * taken by anyone else, and never produces a second payment.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-21 10:00', 'Asia/Kolkata'));
    $this->t = TreatmentFixture::make();
    $this->f = $this->t->f;
    $this->me = $this->f->doctor('Dr. Owner', $this->f->owner);
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session));
    $this->patient = $this->f->patient('Asha', 'Rao');
    $this->bill = app(BillingService::class)->createBill($this->f->clinic, $this->patient, $this->f->branch,
        [['description' => 'Consultation', 'quantity' => 1, 'unit_price' => 500]], doctor: $this->me);
    $this->pay = fn (string $key) => ($this->asOwner)()->post(route('clinic.billing.payments.store', $this->bill), ['method' => 'cash', 'amount' => 200, 'idempotency_key' => $key]);
    $this->orphan = function (string $key, string $action, ?int $userId = null, int $ageSeconds = 600): int {
        $at = now()->subSeconds($ageSeconds);

        return DB::table('intake_submissions')->insertGetId([
            'clinic_id' => $this->f->clinic->id, 'user_id' => $userId ?? $this->f->owner->id, 'idempotency_key' => $key, 'action' => $action,
            'created_at' => $at, 'updated_at' => $at,
        ]);
    };
    $this->payments = fn () => PatientBillingPayment::query()->withoutGlobalScopes()->count();
});

test('a stale claim with no result is taken over by the same user\'s retry: one payment, the same claim row', function () {
    $id = ($this->orphan)('crashed-key-0001', "payform:{$this->bill->id}");
    Log::spy();

    ($this->pay)('crashed-key-0001')->assertSessionHasNoErrors()->assertSessionHas('success', fn (string $m) => str_starts_with($m, 'Payment received'));

    $claim = DB::table('intake_submissions')->where('idempotency_key', 'crashed-key-0001')->sole();
    expect(($this->payments)())->toBe(1)
        ->and((int) $claim->id)->toBe($id)
        ->and($claim->status)->not->toBeNull();
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'stale idempotency claim'))->once();

    // The retry of the retry is a replay, not a third attempt.
    ($this->pay)('crashed-key-0001')->assertSessionHas('success', 'This payment was already recorded; it was not taken twice.');
    expect(($this->payments)())->toBe(1);
});

test('a claim that is not yet stale is still being saved: the retry is refused and nothing is taken', function () {
    ($this->orphan)('fresh-key-0001', "payform:{$this->bill->id}", ageSeconds: 30);

    ($this->pay)('fresh-key-0001')->assertSessionHasErrors();

    expect(($this->payments)())->toBe(0)
        ->and(DB::table('intake_submissions')->where('idempotency_key', 'fresh-key-0001')->value('status'))->toBeNull();
});

test('a stale claim of another user or another bill is never taken over, and is kept', function () {
    $other = $this->f->memberWithRole(ClinicRole::BillingStaff)[0];
    ($this->orphan)('foreign-key-0001', "payform:{$this->bill->id}", userId: $other->id);
    ($this->orphan)('elsewhere-key-0001', 'payform:999999');

    ($this->pay)('foreign-key-0001')->assertSessionHasErrors();
    ($this->pay)('elsewhere-key-0001')->assertSessionHasErrors();

    expect(($this->payments)())->toBe(0)
        ->and(DB::table('intake_submissions')->whereIn('idempotency_key', ['foreign-key-0001', 'elsewhere-key-0001'])->whereNull('status')->count())->toBe(2);
});

test('a stale claim of work that is not saved with its result is never repeated automatically', function () {
    ($this->orphan)('plain-key-0001', 'register:1');
    $ran = false;

    $response = app(IntakeSubmissions::class)->once($this->f->clinic, $this->f->owner, 'plain-key-0001', 'register:1', function () use (&$ran) {
        $ran = true;

        return response()->json(['ok' => true], 201);
    });

    expect($ran)->toBeFalse()->and($response->getStatusCode())->toBe(409)
        ->and(DB::table('intake_submissions')->where('idempotency_key', 'plain-key-0001')->exists())->toBeTrue();
});

test('an owner whose claim was changed under it is rolled back whole, and answered as still being saved', function () {
    ($this->orphan)('alive-key-0001', 'payment:1');

    // Inside the first owner's transaction its work is done, and then its claim turns out to belong to someone else now.
    $result = app(IntakeSubmissions::class)->once($this->f->clinic, $this->f->owner, 'alive-key-0001', 'payment:1', function () {
        DB::table('intake_submissions')->insert(['clinic_id' => $this->f->clinic->id, 'user_id' => $this->f->owner->id, 'idempotency_key' => 'its-work', 'action' => 'work', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('intake_submissions')->where('idempotency_key', 'alive-key-0001')->update(['updated_at' => now()->addSecond()]);

        return new JsonResponse(['message' => 'first owner'], 201);
    }, atomic: true);

    expect($result->getStatusCode())->toBe(409)
        ->and(DB::table('intake_submissions')->where('idempotency_key', 'its-work')->exists())->toBeFalse()
        ->and(DB::table('intake_submissions')->where('idempotency_key', 'alive-key-0001')->whereNull('status')->exists())->toBeTrue();
});
