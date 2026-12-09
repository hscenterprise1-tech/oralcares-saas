<?php

use App\Models\Branch;
use App\Models\CompanySubscription;
use App\Models\CompanySubscriptionAddon;
use Tests\Support\ReceptionFixture;

/**
 * The plan's branch limit on Branch management. The race between two requests
 * is proved on MySQL in `tests/Concurrency/BranchRaceTest.php`.
 */
beforeEach(function () {
    $this->f = ReceptionFixture::make('branch-limit');
    $this->subscribe = fn (int $maxBranches) => CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'max_branches' => $maxBranches]);
    $this->add = fn (string $slug, array $data = []) => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session))
        ->from('/clinic/admin/branches')
        ->post('/clinic/admin/branches', ['name' => str($slug)->headline()->toString(), 'slug' => $slug, 'status' => 'active', ...$data]);
    $this->count = fn () => Branch::query()->withoutGlobalScopes()->where('clinic_id', $this->f->clinic->id)->count();
});

it('adds branches up to the limit and refuses the next one', function () {
    ($this->subscribe)(2);

    ($this->add)('second')->assertSessionHasNoErrors()->assertSessionHas('success');
    ($this->add)('third')->assertSessionHas('error', 'Your plan allows up to 2 branches. Contact your account manager to add more.');

    expect(($this->count)())->toBe(2);
});

it('counts bought extra branches', function () {
    $subscription = ($this->subscribe)(1);
    CompanySubscriptionAddon::create(['company_subscription_id' => $subscription->id, 'addon_type' => 'extra_branch', 'quantity' => 1, 'price' => 0, 'is_active' => true]);

    ($this->add)('second')->assertSessionHas('success');
    ($this->add)('third')->assertSessionHas('error');

    expect(($this->count)())->toBe(2);
});

it('refuses a branch when there is no active subscription', function () {
    ($this->add)('second')->assertSessionHas('error', 'No active subscription found. Contact your account manager.');

    expect(($this->count)())->toBe(1);
});

it('leaves the main branch as it was when the new one is refused', function () {
    ($this->subscribe)(1);

    ($this->add)('second', ['is_main' => true])->assertSessionHas('error');

    expect($this->f->branch->fresh()->is_main)->toBeTrue();
});

it('rolls back the main branch change when creating the branch fails', function () {
    ($this->subscribe)(3);
    Branch::creating(fn () => throw new RuntimeException('disk full'));

    ($this->add)('second', ['is_main' => true])->assertServerError();

    expect(($this->count)())->toBe(1)->and($this->f->branch->fresh()->is_main)->toBeTrue();
});
