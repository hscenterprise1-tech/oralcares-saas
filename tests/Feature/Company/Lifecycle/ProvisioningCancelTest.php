<?php

use App\Jobs\ProvisionClinicFromDeal;
use App\Models\ClinicProvisioningRun;
use App\Models\Lead;
use App\ProvisioningRunStatus;
use App\Services\Provisioning\ClinicProvisioning;
use App\Services\Provisioning\ClinicProvisioningOrchestrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

function provisioningRunWith(ProvisioningRunStatus $status): ClinicProvisioningRun
{
    $lead = Lead::factory()->create();

    return ClinicProvisioningRun::create([
        'idempotency_key' => 'lead:'.$lead->id,
        'source' => ClinicProvisioningRun::SOURCE_DEAL_WON,
        'lead_id' => $lead->id,
        'status' => $status,
        'queued_at' => now(),
        'completed_stages' => [],
    ]);
}

test('a queued run can be cancelled and is stamped finished', function () {
    $run = provisioningRunWith(ProvisioningRunStatus::Queued);

    $cancelled = app(ClinicProvisioning::class)->cancel($run);

    expect($cancelled->status)->toBe(ProvisioningRunStatus::Cancelled)
        ->and($cancelled->finished_at)->not->toBeNull();
});

test('cancelling twice is harmless and keeps the first finish time', function () {
    $run = provisioningRunWith(ProvisioningRunStatus::Queued);
    $first = app(ClinicProvisioning::class)->cancel($run);

    $this->travel(5)->minutes();
    $second = app(ClinicProvisioning::class)->cancel($run);

    expect($second->status)->toBe(ProvisioningRunStatus::Cancelled)
        ->and($second->finished_at->equalTo($first->finished_at))->toBeTrue();
});

test('a run that is running, failed or succeeded is refused and left as it was', function (ProvisioningRunStatus $status) {
    $run = provisioningRunWith($status);

    expect(fn () => app(ClinicProvisioning::class)->cancel($run))
        ->toThrow(DomainException::class, 'Only a queued provisioning run can be cancelled');

    expect($run->fresh()->status)->toBe($status);
})->with([
    'running' => ProvisioningRunStatus::Running,
    'failed' => ProvisioningRunStatus::Failed,
    'succeeded' => ProvisioningRunStatus::Succeeded,
]);

test('a job still queued for a cancelled run does nothing', function () {
    Mail::fake();
    $run = provisioningRunWith(ProvisioningRunStatus::Queued);
    app(ClinicProvisioning::class)->cancel($run);

    $this->mock(ClinicProvisioningOrchestrator::class)->shouldNotReceive('run');
    Bus::fake();

    (new ProvisionClinicFromDeal($run->id))->handle(app(ClinicProvisioningOrchestrator::class));

    Bus::assertNothingDispatched();
    Mail::assertNothingSent();
    expect($run->fresh()->status)->toBe(ProvisioningRunStatus::Cancelled)
        ->and($run->fresh()->clinic_id)->toBeNull();
});

test('winning the deal again does not revive a cancelled run', function () {
    Bus::fake();
    $run = provisioningRunWith(ProvisioningRunStatus::Queued);
    app(ClinicProvisioning::class)->cancel($run);

    app(ClinicProvisioning::class)->requestForWonDeal($run->lead);

    Bus::assertNotDispatched(ProvisionClinicFromDeal::class);
    expect($run->fresh()->status)->toBe(ProvisioningRunStatus::Cancelled);
});

test('the console command cancels a queued run and refuses a running one', function () {
    $queued = provisioningRunWith(ProvisioningRunStatus::Queued);
    $running = provisioningRunWith(ProvisioningRunStatus::Running);

    $this->artisan('clinic:provisioning-runs', ['--cancel' => $queued->id])->assertSuccessful();
    $this->artisan('clinic:provisioning-runs', ['--cancel' => $running->id])->assertFailed();
    $this->artisan('clinic:provisioning-runs', ['--cancel' => 999999])->assertFailed();

    expect($queued->fresh()->status)->toBe(ProvisioningRunStatus::Cancelled)
        ->and($running->fresh()->status)->toBe(ProvisioningRunStatus::Running);
});
