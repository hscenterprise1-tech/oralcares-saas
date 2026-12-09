<?php

use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\InventoryBatch;
use App\Models\InventoryTransaction;
use App\Models\Lead;
use App\Services\Inventory\ClinicInventory;
use Tests\Concurrency\Support\ConcurrencyDatabase;
use Tests\Concurrency\Support\Race;
use Tests\Support\ReceptionFixture;
use Tests\TestCase;

/**
 * Stock raced on MySQL: separate worker processes, each on its own
 * connection, each sending the real request through the HTTP kernel
 * (`Race`). The parent holds the batch's row lock until the server shows
 * every worker blocked on it inside its own open transaction, so the
 * transactions provably overlap.
 */
uses(TestCase::class)->group('mysql-concurrency');

beforeEach(function () {
    ConcurrencyDatabase::truncateAll();
    Lead::forgetOrganizationRoles();

    $this->f = ReceptionFixture::make('stock-race-clinic');
    $plan = CompanyPlan::factory()->create();
    $plan->features()->sync(collect(['patients', 'inventory'])->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id)->all());
    CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'company_plan_id' => $plan->id]);

    $svc = app(ClinicInventory::class);
    $this->item = $svc->createItem($this->f->clinic, $this->f->owner, ['name' => 'Composite A2', 'category' => 'dental_materials', 'unit' => 'syringe']);
    $svc->receive($this->f->clinic, $this->f->branch, $this->f->owner, $this->item, 10, ['batch_number' => 'RACE-1', 'expiry_date' => '2099-01-01']);
    $this->batch = InventoryBatch::query()->sole();
    $this->ownerSession = withOwnerMode($this->f->session);
    $this->request = fn (string $action, array $data) => ['user_id' => $this->f->owner->id, 'session' => $this->ownerSession, 'method' => 'POST', 'uri' => "/clinic/inventory/items/{$this->item->id}/{$action}", 'data' => $data, 'json' => false];
});

function stockExpectGenuineRace(array $race, int $blocked): void
{
    $results = collect($race['results']);
    $ids = $results->pluck('connection.id')->map(fn ($id) => (int) $id)->all();

    expect($results->pluck('connection.db')->unique()->values()->all())->toBe([ConcurrencyDatabase::DATABASE])
        ->and($results->pluck('connection.account')->unique()->values()->all())->toBe([ConcurrencyDatabase::ACCOUNT])
        ->and(array_unique($ids))->toHaveCount(count($ids))
        ->and($race['blocked'])->toHaveCount($blocked);
}

test('two uses of stock at once that together exceed what is held take one and refuse the other, and the batch never goes negative', function () {
    $race = Race::run([
        ($this->request)('use', ['quantity' => 8, 'idempotency_key' => 'use-race-a']),
        ($this->request)('use', ['quantity' => 8, 'idempotency_key' => 'use-race-b']),
    ], holdingLock: ['inventory_batches', $this->batch->id]);

    stockExpectGenuineRace($race, 2);
    [$won, $lost] = collect($race['results'])->partition(fn (array $r) => $r['errors'] === [])->map->values()->all();
    expect($won)->toHaveCount(1)->and($lost)->toHaveCount(1)
        ->and((string) collect($lost[0]['errors'])->flatten()->first())->toContain('cannot be used')
        ->and((float) $this->batch->fresh()->current_quantity)->toBe(2.0)
        ->and(InventoryTransaction::where('transaction_type', 'consumption')->count())->toBe(1);
});

test('two uses that both fit are both recorded, and the batch holds exactly what is left', function () {
    $race = Race::run([
        ($this->request)('use', ['quantity' => 4, 'idempotency_key' => 'use-fit-a']),
        ($this->request)('use', ['quantity' => 5, 'idempotency_key' => 'use-fit-b']),
    ], holdingLock: ['inventory_batches', $this->batch->id]);

    stockExpectGenuineRace($race, 2);
    expect(collect($race['results'])->every(fn (array $r) => $r['errors'] === []))->toBeTrue()
        ->and((float) $this->batch->fresh()->current_quantity)->toBe(1.0)
        ->and(InventoryTransaction::where('transaction_type', 'consumption')->count())->toBe(2)
        ->and((float) InventoryTransaction::sum('quantity'))->toBe(1.0);
});

test('the same use request sent twice at once with one key takes the stock off once', function () {
    $race = Race::run([
        ($this->request)('use', ['quantity' => 3, 'idempotency_key' => 'use-same-key']),
        ($this->request)('use', ['quantity' => 3, 'idempotency_key' => 'use-same-key']),
    ], holdingLock: ['inventory_batches', $this->batch->id], expectBlocked: 1);

    expect((float) $this->batch->fresh()->current_quantity)->toBe(7.0)
        ->and(InventoryTransaction::where('transaction_type', 'consumption')->count())->toBe(1);
});

test('two deliveries into the same batch at once are both added', function () {
    $race = Race::run([
        ($this->request)('receive', ['quantity' => 5, 'batch_number' => 'RACE-1', 'expiry_date' => '2099-01-01', 'idempotency_key' => 'in-race-a']),
        ($this->request)('receive', ['quantity' => 7, 'batch_number' => 'RACE-1', 'expiry_date' => '2099-01-01', 'idempotency_key' => 'in-race-b']),
    ], holdingLock: ['inventory_batches', $this->batch->id]);

    stockExpectGenuineRace($race, 2);
    expect(collect($race['results'])->every(fn (array $r) => $r['errors'] === []))->toBeTrue()
        ->and((float) $this->batch->fresh()->current_quantity)->toBe(22.0)
        ->and(InventoryBatch::count())->toBe(1)
        ->and(InventoryTransaction::where('transaction_type', 'purchase')->count())->toBe(3);
});

test('a use and a correction at once leave the batch equal to the sum of its movements', function () {
    $race = Race::run([
        ($this->request)('use', ['quantity' => 4, 'idempotency_key' => 'mix-use']),
        ['user_id' => $this->f->owner->id, 'session' => $this->ownerSession, 'method' => 'POST', 'uri' => "/clinic/inventory/batches/{$this->batch->id}/adjust", 'data' => ['reason' => 'damaged', 'quantity' => 3, 'idempotency_key' => 'mix-fix'], 'json' => false],
    ], holdingLock: ['inventory_batches', $this->batch->id]);

    stockExpectGenuineRace($race, 2);
    expect(collect($race['results'])->every(fn (array $r) => $r['errors'] === []))->toBeTrue()
        ->and((float) $this->batch->fresh()->current_quantity)->toBe(3.0)
        ->and((float) InventoryTransaction::sum('quantity'))->toBe(3.0);
});
