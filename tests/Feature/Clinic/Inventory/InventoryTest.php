<?php

use App\BranchStatus;
use App\ClinicRole;
use App\InventoryTransactionType;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Services\ClinicContext;
use App\Services\Inventory\ClinicInventory;
use App\Services\InventoryTransactionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\ReceptionFixture;

/*
 * Stock at a branch: items are the clinic's, batches belong to a branch, every movement is a row with who made it,
 * and the rules (no negative stock, no expired stock used or received, plan, permission, branch and clinic edges)
 * are decided on the server.
 */

function stockPlan(Clinic $clinic, array $features): void
{
    $plan = CompanyPlan::factory()->create();
    $plan->features()->sync(collect($features)->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id)->all());
    CompanySubscription::factory()->create(['clinic_id' => $clinic->id, 'company_plan_id' => $plan->id]);
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('stock-clinic');
    stockPlan($this->f->clinic, ['patients', 'appointments', 'billing', 'inventory']);
    [$this->dentist, $this->dentistSession] = $this->f->memberWithRole(ClinicRole::Doctor);
    [$this->desk, $this->deskSession] = $this->f->memberWithRole(ClinicRole::Receptionist);
    [$this->biller, $this->billerSession] = $this->f->memberWithRole(ClinicRole::BillingStaff);
    [$this->admin, $this->adminSession] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);
    $this->asAdmin = fn () => $this->actingAs($this->admin)->withSession($this->adminSession);
    $this->svc = app(ClinicInventory::class);
    $this->item = fn (string $name = 'Composite A2', float $min = 0, ?Clinic $clinic = null) => $this->svc->createItem($clinic ?? $this->f->clinic, $this->f->owner, ['name' => $name, 'category' => 'dental_materials', 'unit' => 'syringe', 'minimum_stock' => $min]);
    $this->receive = fn ($item, float $qty, array $d = []) => $this->svc->receive($this->f->clinic, $this->f->branch, $this->f->owner, $item, $qty, $d);
});

test('receiving stock makes a batch and a history row with who, from whom, at what cost and on which invoice', function () {
    $item = ($this->item)();
    $tx = ($this->receive)($item, 20, ['batch_number' => 'B-77', 'expiry_date' => '2027-03-31', 'unit_cost' => 450, 'vendor_name' => 'Dental Depot', 'invoice_reference' => 'INV-9']);

    $batch = InventoryBatch::sole();
    expect((float) $batch->current_quantity)->toBe(20.0)
        ->and($batch->branch_id)->toBe($this->f->branch->id)->and($batch->expiry_date->toDateString())->toBe('2027-03-31')->and((float) $batch->purchase_cost)->toBe(450.0)
        ->and($tx->created_by_user_id)->toBe($this->f->owner->id)->and($tx->vendor->name)->toBe('Dental Depot')->and($tx->invoice_reference)->toBe('INV-9')
        ->and($item->fresh()->sku)->toStartWith('ITM-');

    ($this->receive)($item, 5, ['batch_number' => 'B-77', 'expiry_date' => '2027-03-31']);
    expect((float) $batch->fresh()->current_quantity)->toBe(25.0)->and(InventoryTransaction::count())->toBe(2)->and(InventoryBatch::count())->toBe(1);
});

test('expired stock cannot be received, and a batch number cannot be reused with another expiry date', function () {
    $item = ($this->item)();
    expect(fn () => ($this->receive)($item, 5, ['batch_number' => 'OLD', 'expiry_date' => '2026-10-14']))->toThrow(DomainException::class, 'already expired');
    ($this->receive)($item, 5, ['batch_number' => 'B1', 'expiry_date' => '2027-01-01']);
    expect(fn () => ($this->receive)($item, 5, ['batch_number' => 'B1', 'expiry_date' => '2027-02-01']))->toThrow(DomainException::class, 'another expiry date')
        ->and(InventoryTransaction::count())->toBe(1);
});

test('using stock takes the batch that expires first, never an expired one, and never more than is held', function () {
    $item = ($this->item)();
    DB::table('inventory_batches')->insert(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'inventory_item_id' => $item->id, 'batch_number' => 'EXPIRED', 'expiry_date' => '2026-09-01', 'current_quantity' => 50, 'created_at' => now(), 'updated_at' => now()]);
    ($this->receive)($item, 10, ['batch_number' => 'LATE', 'expiry_date' => '2027-06-01']);
    ($this->receive)($item, 4, ['batch_number' => 'SOON', 'expiry_date' => '2026-12-01']);

    $written = $this->svc->consume($this->f->clinic, $this->f->branch, $this->f->owner, $item, 6);
    $by = InventoryBatch::pluck('current_quantity', 'batch_number')->map(fn ($q) => (float) $q);
    expect($written)->toHaveCount(2)->and($by['SOON'])->toBe(0.0)->and($by['LATE'])->toBe(8.0)->and($by['EXPIRED'])->toBe(50.0);

    expect(fn () => $this->svc->consume($this->f->clinic, $this->f->branch, $this->f->owner, $item, 9))->toThrow(DomainException::class, 'cannot be used')
        ->and(InventoryBatch::where('batch_number', 'LATE')->value('current_quantity'))->toEqual(8);
    $row = collect($this->svc->items($this->f->clinic, $this->f->branch))->first();
    expect($row['on_hand'])->toBe(8.0)->and($row['expired_quantity'])->toBe(50.0);
});

test('a movement can never take a batch below zero, even when called directly', function () {
    $item = ($this->item)();
    ($this->receive)($item, 3);
    $batch = InventoryBatch::sole();
    expect(fn () => app(InventoryTransactionService::class)->recordTransaction($this->f->branch, $item, $batch, InventoryTransactionType::Consumption, 5))->toThrow(DomainException::class, 'not enough stock')
        ->and((float) $batch->fresh()->current_quantity)->toBe(3.0);
});

test('a correction needs a reason, records who made it, and damaged or expired stock is written off', function () {
    $item = ($this->item)();
    ($this->receive)($item, 10, ['batch_number' => 'C1', 'expiry_date' => '2027-01-01']);
    $batch = InventoryBatch::sole();

    $this->svc->adjust($this->f->clinic, $this->f->branch, $this->f->owner, $batch, 'count', 7, 'Recount');
    expect((float) $batch->fresh()->current_quantity)->toBe(7.0);
    $this->svc->adjust($this->f->clinic, $this->f->branch, $this->f->owner, $batch, 'damaged', 2);
    expect((float) $batch->fresh()->current_quantity)->toBe(5.0)->and((float) $batch->fresh()->damaged_quantity)->toBe(2.0);
    expect(fn () => $this->svc->adjust($this->f->clinic, $this->f->branch, $this->f->owner, $batch, 'other', 1))->toThrow(DomainException::class, 'note')
        ->and(fn () => $this->svc->adjust($this->f->clinic, $this->f->branch, $this->f->owner, $batch, 'count', 5))->toThrow(DomainException::class, 'already the count')
        ->and(fn () => $this->svc->adjust($this->f->clinic, $this->f->branch, $this->f->owner, $batch, 'damaged', 99))->toThrow(DomainException::class, 'not enough stock');
    expect(InventoryTransaction::whereNotNull('reason')->pluck('created_by_user_id')->unique()->all())->toBe([$this->f->owner->id]);
});

test('an item is out, low or in stock by its alert level, and stock worth ignores expired batches', function () {
    $out = ($this->item)('Empty', 5);
    $low = ($this->item)('Low', 10);
    $ok = ($this->item)('Plenty', 2);
    ($this->receive)($low, 4, ['unit_cost' => 100]);
    ($this->receive)($ok, 9, ['unit_cost' => 10]);
    $status = collect($this->svc->items($this->f->clinic, $this->f->branch))->pluck('status', 'name');
    expect($status['Empty'])->toBe('out')->and($status['Low'])->toBe('low')->and($status['Plenty'])->toBe('ok');
    $report = $this->svc->report($this->f->clinic, $this->f->branch, $this->svc->items($this->f->clinic, $this->f->branch));
    expect($report['stock_value'])->toBe(490.0)->and($report['out'])->toBe(1)->and($report['low'])->toBe(1);
});

test('an item code is unique inside one clinic but another clinic may use the same code', function () {
    $this->svc->createItem($this->f->clinic, $this->f->owner, ['name' => 'Gloves', 'category' => 'consumables', 'unit' => 'box', 'sku' => 'GLV']);
    expect(fn () => $this->svc->createItem($this->f->clinic, $this->f->owner, ['name' => 'Gloves 2', 'category' => 'consumables', 'unit' => 'box', 'sku' => 'GLV']))->toThrow(DomainException::class, 'already uses that code');
    $other = Clinic::factory()->create();
    $this->svc->createItem($other, $this->f->owner, ['name' => 'Gloves', 'category' => 'consumables', 'unit' => 'box', 'sku' => 'GLV']);
    expect(InventoryItem::withoutGlobalScopes()->where('sku', 'GLV')->count())->toBe(2);
});

test('who may open and change stock follows the permissions, and billing staff have none', function () {
    $item = ($this->item)();
    $receive = ['quantity' => 5];

    foreach ([['owner', fn () => ($this->asOwner)(), 200, 302, 302], ['admin', fn () => ($this->asAdmin)(), 200, 302, 302]] as [$who, $as, $view]) {
        $as()->get('/clinic/inventory')->assertOk();
    }
    $dentist = fn () => $this->actingAs($this->dentist)->withSession($this->dentistSession);
    $desk = fn () => $this->actingAs($this->desk)->withSession($this->deskSession);
    $biller = fn () => $this->actingAs($this->biller)->withSession($this->billerSession);

    ($this->receive)($item, 10);
    // Doctor: sees stock and records use, but cannot receive, correct or add items.
    $dentist()->get('/clinic/inventory')->assertOk();
    $dentist()->post("/clinic/inventory/items/{$item->id}/use", ['quantity' => 2])->assertSessionHasNoErrors();
    $dentist()->post("/clinic/inventory/items/{$item->id}/receive", $receive)->assertForbidden();
    $dentist()->post('/clinic/inventory/items', ['name' => 'X', 'category' => 'other', 'unit' => 'pc'])->assertForbidden();
    $dentist()->post('/clinic/inventory/batches/'.InventoryBatch::sole()->id.'/adjust', ['reason' => 'count', 'quantity' => 1])->assertForbidden();
    // Reception: looks only.
    $desk()->get('/clinic/inventory')->assertOk();
    $desk()->post("/clinic/inventory/items/{$item->id}/use", ['quantity' => 1])->assertForbidden();
    $desk()->post("/clinic/inventory/items/{$item->id}/receive", $receive)->assertForbidden();
    // Billing: nothing.
    $biller()->get('/clinic/inventory')->assertForbidden();
    $biller()->post("/clinic/inventory/items/{$item->id}/use", ['quantity' => 1])->assertForbidden();

    expect((float) InventoryBatch::sole()->current_quantity)->toBe(8.0)
        ->and(InventoryTransaction::where('transaction_type', 'consumption')->sole()->created_by_user_id)->toBe($this->dentist->id);
});

test('a clinic whose plan does not include inventory is refused, whatever the role, and never sees it in the menu', function () {
    $f = ReceptionFixture::make('no-stock-clinic');
    stockPlan($f->clinic, ['patients', 'appointments', 'billing']);
    $asOwner = fn () => $this->actingAs($f->owner)->withSession($f->session);

    $asOwner()->get('/clinic/inventory')->assertForbidden();
    $asOwner()->post('/clinic/inventory/items', ['name' => 'X', 'category' => 'other', 'unit' => 'pc'])->assertForbidden();
    expect(InventoryItem::withoutGlobalScopes()->where('clinic_id', $f->clinic->id)->count())->toBe(0);
    $asOwner()->get('/clinic/patients')->assertInertia(fn ($page) => $page->where('clinic.navigation', fn ($nav) => ! collect($nav)->pluck('key')->contains('inventory')));
});

test('the menu offers Inventory to the roles that may open it and to nobody else', function () {
    $keys = fn ($as) => collect($as()->get('/clinic/patients')->viewData('page')['props']['clinic']['navigation'])->pluck('key');
    expect($keys(fn () => ($this->asOwner)()))->toContain('inventory')
        ->and($keys(fn () => $this->actingAs($this->desk)->withSession($this->deskSession)))->toContain('inventory')
        ->and($keys(fn () => $this->actingAs($this->biller)->withSession($this->billerSession)))->not->toContain('inventory');
});

test('stock is kept per branch: another branch sees none of it and cannot correct a batch held here', function () {
    $second = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Second', 'status' => BranchStatus::Active]);
    $item = ($this->item)();
    ($this->receive)($item, 10);
    $batch = InventoryBatch::sole();

    expect(collect($this->svc->items($this->f->clinic, $second))->first()['on_hand'])->toBe(0.0)
        ->and(fn () => $this->svc->consume($this->f->clinic, $second, $this->f->owner, $item, 1))->toThrow(DomainException::class)
        ->and(fn () => $this->svc->adjust($this->f->clinic, $second, $this->f->owner, $batch, 'count', 1))->toThrow(DomainException::class, 'not held at this branch');

    $atSecond = [...$this->f->session, ClinicContext::SESSION_BRANCH_ID => $second->id];
    $this->actingAs($this->f->owner)->withSession($atSecond)->post("/clinic/inventory/batches/{$batch->id}/adjust", ['reason' => 'count', 'quantity' => 1])->assertNotFound();
    expect((float) $batch->fresh()->current_quantity)->toBe(10.0);
});

test('another clinic\'s items and batches are not reachable by id', function () {
    $other = ReceptionFixture::make('other-stock-clinic');
    stockPlan($other->clinic, ['inventory']);
    $theirItem = app(ClinicInventory::class)->createItem($other->clinic, $other->owner, ['name' => 'Secret', 'category' => 'other', 'unit' => 'pc']);
    app(ClinicInventory::class)->receive($other->clinic, $other->branch, $other->owner, $theirItem, 5);
    $theirBatch = InventoryBatch::sole();

    ($this->asOwner)()->post("/clinic/inventory/items/{$theirItem->id}/receive", ['quantity' => 1])->assertNotFound();
    ($this->asOwner)()->post("/clinic/inventory/items/{$theirItem->id}/use", ['quantity' => 1])->assertNotFound();
    ($this->asOwner)()->put("/clinic/inventory/items/{$theirItem->id}", ['name' => 'Mine now'])->assertNotFound();
    ($this->asOwner)()->post("/clinic/inventory/batches/{$theirBatch->id}/adjust", ['reason' => 'count', 'quantity' => 0])->assertNotFound();
    ($this->asOwner)()->get('/clinic/inventory')->assertOk()->assertDontSee('Secret');
    expect($theirItem->fresh()->name)->toBe('Secret')->and((float) $theirBatch->fresh()->current_quantity)->toBe(5.0);
});

test('a delivery sent twice with the same request key is added once', function () {
    $item = ($this->item)();
    $body = ['quantity' => 12, 'batch_number' => 'DUP', 'idempotency_key' => 'stockin-test-1'];
    ($this->asOwner)()->post("/clinic/inventory/items/{$item->id}/receive", $body)->assertSessionHasNoErrors();
    ($this->asOwner)()->post("/clinic/inventory/items/{$item->id}/receive", $body);

    expect((float) InventoryBatch::sole()->current_quantity)->toBe(12.0)->and(InventoryTransaction::count())->toBe(1);
});

test('a refused request shows the reason on the page and saves nothing', function () {
    $item = ($this->item)();
    ($this->receive)($item, 2);
    ($this->asOwner)()->from('/clinic/inventory')->post("/clinic/inventory/items/{$item->id}/use", ['quantity' => 5])->assertSessionHasErrors('inventory');
    ($this->asOwner)()->post("/clinic/inventory/items/{$item->id}/use", ['quantity' => 0])->assertSessionHasErrors('quantity');
    expect((float) InventoryBatch::sole()->current_quantity)->toBe(2.0)->and(InventoryTransaction::count())->toBe(1);
});

test('the history page lists the movements of this branch only, newest first, with who made them', function () {
    $item = ($this->item)('Etchant');
    ($this->receive)($item, 3, ['vendor_name' => 'Depot']);
    $second = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Second', 'status' => BranchStatus::Active]);
    $this->svc->receive($this->f->clinic, $second, $this->f->owner, $item, 99);

    $page = ($this->asOwner)()->get('/clinic/inventory?tab=history')->assertOk()->viewData('page')['props'];
    expect($page['history']['total'])->toBe(1)->and($page['history']['data'][0]['by'])->toBe($this->f->owner->name)->and($page['history']['data'][0]['quantity'])->toBe(3.0);
});
