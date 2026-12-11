<?php

use App\BranchStatus;
use App\ClinicRole;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\InventoryBatch;
use App\Models\InventoryPurchaseOrder;
use App\Models\InventoryTransaction;
use App\Models\InventoryVendor;
use App\PurchaseOrderStatus;
use App\Services\Inventory\ClinicInventory;
use App\Services\Inventory\ClinicPurchasing;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;
use Tests\Support\ReceptionFixture;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('buying-clinic');
    $plan = CompanyPlan::factory()->create();
    $plan->features()->sync(collect(['patients', 'appointments', 'billing', 'inventory'])->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id)->all());
    CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'company_plan_id' => $plan->id]);

    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);
    $this->buying = app(ClinicPurchasing::class);
    $this->item = app(ClinicInventory::class)->createItem($this->f->clinic, $this->f->owner, ['name' => 'Composite A2', 'category' => 'dental_materials', 'unit' => 'syringe']);
    $this->supplier = $this->buying->saveSupplier($this->f->clinic, $this->f->owner, ['name' => 'Dental Depot', 'phone' => null]);
    $this->order = fn (float $quantity = 10) => $this->buying->order($this->f->clinic, $this->f->branch, $this->f->owner, $this->supplier->id, [['item_id' => $this->item->id, 'quantity' => $quantity, 'unit_cost' => 450]]);
});

test('an order adds nothing to stock until the goods arrive, and can arrive in parts', function () {
    ($this->asOwner)()->post(route('clinic.inventory.orders.store'), [
        'vendor_id' => $this->supplier->id,
        'lines' => [['item_id' => $this->item->id, 'quantity' => 10, 'unit_cost' => 450]],
    ])->assertSessionHasNoErrors();

    $order = InventoryPurchaseOrder::sole();
    $line = $order->items()->sole();
    expect($order->status)->toBe(PurchaseOrderStatus::Ordered)->and(InventoryBatch::count())->toBe(0);

    $receive = fn (float $quantity) => ($this->asOwner)()->post(route('clinic.inventory.orders.receive', $order->id), [
        'lines' => [['line_id' => $line->id, 'quantity' => $quantity, 'batch_number' => 'B1']],
        'invoice_reference' => 'INV-9',
    ]);

    $receive(4)->assertSessionHasNoErrors();
    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::PartiallyReceived)
        ->and((float) InventoryBatch::sole()->current_quantity)->toBe(4.0)
        ->and(InventoryTransaction::sole())->vendor_id->toBe($this->supplier->id)->invoice_reference->toBe('INV-9');

    $receive(6)->assertSessionHasNoErrors();
    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Received)
        ->and((float) InventoryBatch::sole()->current_quantity)->toBe(10.0);

    $receive(1)->assertSessionHasErrors('inventory');
    expect((float) InventoryBatch::sole()->current_quantity)->toBe(10.0);
});

test('more than was ordered is refused and nothing is saved', function () {
    $order = ($this->order)(10);

    ($this->asOwner)()->post(route('clinic.inventory.orders.receive', $order->id), [
        'lines' => [['line_id' => $order->items()->sole()->id, 'quantity' => 11]],
    ])->assertSessionHasErrors('inventory');

    expect(InventoryBatch::count())->toBe(0)->and($order->fresh()->status)->toBe(PurchaseOrderStatus::Ordered);
});

test('a cancelled order takes no goods', function () {
    $order = ($this->order)();

    ($this->asOwner)()->post(route('clinic.inventory.orders.cancel', $order->id))->assertSessionHasNoErrors();
    ($this->asOwner)()->post(route('clinic.inventory.orders.receive', $order->id), [
        'lines' => [['line_id' => $order->items()->sole()->id, 'quantity' => 1]],
    ])->assertSessionHasErrors('inventory');

    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Cancelled)->and(InventoryBatch::count())->toBe(0);
});

test('reception can see orders but cannot make, receive or add anything', function () {
    $order = ($this->order)();
    [$desk, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $asDesk = fn () => $this->actingAs($desk)->withSession($session);

    $asDesk()->get(route('clinic.inventory.index', ['tab' => 'orders']))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('orders', 1)->where('can.manage', false));
    $asDesk()->post(route('clinic.inventory.suppliers.store'), ['name' => 'Other'])->assertForbidden();
    $asDesk()->post(route('clinic.inventory.orders.store'), ['vendor_id' => $this->supplier->id, 'lines' => [['item_id' => $this->item->id, 'quantity' => 1]]])->assertForbidden();
    $asDesk()->post(route('clinic.inventory.orders.receive', $order->id), ['lines' => [['line_id' => $order->items()->sole()->id, 'quantity' => 1]]])->assertForbidden();
    $asDesk()->post(route('clinic.inventory.orders.cancel', $order->id))->assertForbidden();
});

test('another clinic\'s supplier cannot be changed or ordered from', function () {
    $theirs = InventoryVendor::create(['clinic_id' => Clinic::factory()->create()->id, 'name' => 'Their supplier', 'is_active' => true]);

    ($this->asOwner)()->put(route('clinic.inventory.suppliers.update', $theirs->id), ['name' => 'Mine now'])->assertNotFound();
    ($this->asOwner)()->post(route('clinic.inventory.orders.store'), ['vendor_id' => $theirs->id, 'lines' => [['item_id' => $this->item->id, 'quantity' => 1]]])
        ->assertSessionHasErrors('inventory');

    expect($theirs->fresh()->name)->toBe('Their supplier')->and(InventoryPurchaseOrder::count())->toBe(0);
});

test('stock sent to another branch leaves this one and arrives there with its expiry date', function () {
    $second = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Second', 'status' => BranchStatus::Active]);
    app(ClinicInventory::class)->receive($this->f->clinic, $this->f->branch, $this->f->owner, $this->item, 10, ['batch_number' => 'B1', 'expiry_date' => '2027-03-31']);
    $send = fn (float $quantity, int $to) => ($this->asOwner)()->post(route('clinic.inventory.send', $this->item->id), ['to_branch_id' => $to, 'quantity' => $quantity]);

    $send(4, $second->id)->assertSessionHasNoErrors();
    $there = InventoryBatch::where('branch_id', $second->id)->sole();
    expect((float) InventoryBatch::where('branch_id', $this->f->branch->id)->sole()->current_quantity)->toBe(6.0)
        ->and((float) $there->current_quantity)->toBe(4.0)
        ->and($there->expiry_date->toDateString())->toBe('2027-03-31');

    $send(7, $second->id)->assertSessionHasErrors('inventory');
    $send(1, $this->f->branch->id)->assertSessionHasErrors('inventory');
    expect((float) $there->fresh()->current_quantity)->toBe(4.0);
});

test('stock cannot be sent to another clinic\'s branch, or by reception', function () {
    app(ClinicInventory::class)->receive($this->f->clinic, $this->f->branch, $this->f->owner, $this->item, 10);
    $theirs = Branch::factory()->create(['clinic_id' => Clinic::factory()->create()->id, 'status' => BranchStatus::Active]);
    $second = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'status' => BranchStatus::Active]);
    [$desk, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);

    ($this->asOwner)()->post(route('clinic.inventory.send', $this->item->id), ['to_branch_id' => $theirs->id, 'quantity' => 1])->assertNotFound();
    $this->actingAs($desk)->withSession($session)->post(route('clinic.inventory.send', $this->item->id), ['to_branch_id' => $second->id, 'quantity' => 1])->assertForbidden();

    expect((float) InventoryBatch::sole()->current_quantity)->toBe(10.0);
});

test('the suppliers tab shows what was bought from each, and two cannot share a name', function () {
    $order = ($this->order)();
    $this->buying->receive($this->f->clinic, $this->f->branch, $this->f->owner, $order, [['line_id' => $order->items()->sole()->id, 'quantity' => 2]]);

    ($this->asOwner)()->get(route('clinic.inventory.index', ['tab' => 'suppliers']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('suppliers.0.name', 'Dental Depot')->where('suppliers.0.bought', 900));
    ($this->asOwner)()->post(route('clinic.inventory.suppliers.store'), ['name' => 'Dental Depot'])->assertSessionHasErrors('inventory');
});

test('what is owed to a supplier goes down as the owner records payments, and never below nothing', function () {
    $order = ($this->order)();
    $this->buying->receive($this->f->clinic, $this->f->branch, $this->f->owner, $order, [['line_id' => $order->items()->sole()->id, 'quantity' => 2]]);
    $pay = fn (float $amount) => ($this->asOwner)()->post(route('clinic.inventory.suppliers.pay', $this->supplier->id), ['amount' => $amount, 'paid_on' => '2026-10-15', 'payment_method' => 'upi']);

    $pay(1000)->assertSessionHasErrors('inventory');
    $pay(600)->assertSessionHasNoErrors();

    ($this->asOwner)()->get(route('clinic.inventory.index', ['tab' => 'suppliers']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('suppliers.0.bought', 900)->where('suppliers.0.paid', 600)->where('suppliers.0.due', 300));
});

test('when the owner asks for it, a staff order waits for their yes before goods can come in', function () {
    $this->f->clinic->update(['billing_config' => ['purchase_approval' => true]]);
    [$admin, $session] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    $asAdmin = fn () => $this->actingAs($admin)->withSession($session);

    $asAdmin()->post(route('clinic.inventory.orders.store'), ['vendor_id' => $this->supplier->id, 'lines' => [['item_id' => $this->item->id, 'quantity' => 3, 'unit_cost' => 450]]])->assertSessionHasNoErrors();
    $order = InventoryPurchaseOrder::sole();
    $receive = ['lines' => [['line_id' => $order->items()->sole()->id, 'quantity' => 1]]];
    expect($order->status)->toBe(PurchaseOrderStatus::Requested);

    $asAdmin()->post(route('clinic.inventory.orders.receive', $order->id), $receive)->assertSessionHasErrors('inventory');
    $asAdmin()->post(route('clinic.inventory.orders.approve', $order->id))->assertSessionHasErrors('inventory');
    ($this->asOwner)()->post(route('clinic.inventory.orders.approve', $order->id))->assertSessionHasNoErrors();
    $asAdmin()->post(route('clinic.inventory.orders.receive', $order->id), $receive)->assertSessionHasNoErrors();

    // The owner's own order never waits.
    expect(($this->order)(1)->status)->toBe(PurchaseOrderStatus::Ordered);
});
