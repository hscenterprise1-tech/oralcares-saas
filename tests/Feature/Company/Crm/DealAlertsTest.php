<?php

use App\LeadStatus;
use App\LeaveDayPortion;
use App\LeaveRequestStatus;
use App\Models\CompanyEmployee;
use App\Models\CompanyLeaveRequest;
use App\Models\CompanyLeaveType;
use App\Models\Demo;
use App\Models\Lead;
use App\Models\MarketingWhatsAppConversation;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Task;
use App\Models\Trial;
use App\Models\User;
use App\QuotationStatus;
use App\Services\CRM\DealAlerts;
use App\Services\CRM\LeadAutomationService;
use App\Services\LeadWorkspaceService;
use App\Shared\Notification\Models\EnterpriseNotification;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seller = Organization::factory()->provider()->create(['state' => 'Maharashtra']);

    $this->rep = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $this->seller->id,
    ]), ['view-crm', 'view-quotations', 'view-leads', 'edit own leads', 'manage-quotations']);

    $this->lead = Lead::factory()->create([
        'organization_id' => $this->seller->id,
        'assigned_user_id' => $this->rep->id,
        'company_name' => 'Apex Dental',
        'contact_name' => 'Dr. Sharma',
        'phone' => '+919876543210',
        'status' => LeadStatus::QuotationSent,
    ]);

    $this->inbox = fn (User $user) => EnterpriseNotification::query()->where('notifiable_id', $user->id)->pluck('title')->all();
});

it('tells the owner and puts a call on their list when the client opens the quotation, once', function () {
    $quotation = app(LeadWorkspaceService::class)->createQuotation($this->lead, [], [
        ['title' => 'Plan', 'quantity' => 1, 'unit_price' => 10000, 'discount' => 0],
    ], $this->rep);
    $quotation->forceFill(['status' => QuotationStatus::Sent, 'sent_at' => now()])->save();

    $link = URL::temporarySignedRoute('quotations.shared', now()->addDay(), ['quotation' => $quotation->id]);

    $this->get($link)->assertOk();
    $this->get($link)->assertOk();

    expect(($this->inbox)($this->rep))->toContain('Client opened the quotation')
        ->and(array_count_values(($this->inbox)($this->rep))['Client opened the quotation'])->toBe(1)
        ->and(Task::query()->where('assigned_user_id', $this->rep->id)->where('title', 'like', 'Call now: Apex Dental%')->count())->toBe(1);
});

it('tells the owner when the client replies on WhatsApp, but not twice in a row', function () {
    $conversation = new MarketingWhatsAppConversation([
        'organization_id' => $this->seller->id,
        'crm_lead_id' => $this->lead->id,
    ]);

    app(DealAlerts::class)->clientReplied($conversation, 'Can we start next week?');
    app(DealAlerts::class)->clientReplied($conversation, 'Also what about training?');

    expect(array_count_values(($this->inbox)($this->rep))['Client replied on WhatsApp'])->toBe(1);
});

it('tells the owner when money comes in, and only for settled money', function () {
    $pending = Payment::factory()->create(['lead_id' => $this->lead->id, 'status' => 'pending']);
    app(DealAlerts::class)->paymentReceived($pending);

    expect(($this->inbox)($this->rep))->not->toContain('Payment received');

    $paid = Payment::factory()->create(['lead_id' => $this->lead->id, 'status' => 'successful']);
    app(DealAlerts::class)->paymentReceived($paid->fresh());
    app(DealAlerts::class)->paymentReceived($paid->fresh());

    expect(array_count_values(($this->inbox)($this->rep))['Payment received'])->toBe(1);
});

it('tells the owner when the deal is won, once', function () {
    app(DealAlerts::class)->dealWon($this->lead);
    app(DealAlerts::class)->dealWon($this->lead);

    expect(array_count_values(($this->inbox)($this->rep))['Deal won'])->toBe(1);
});

it('does not hand a new lead to a rep who is on approved leave today', function () {
    setPermissionsTeamId(0);
    Role::firstOrCreate(['name' => 'Sales Representative', 'guard_name' => 'web']);

    $away = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->seller->id]);
    $here = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->seller->id]);
    $this->rep->delete();
    $away->assignRole('Sales Representative');
    $here->assignRole('Sales Representative');

    $employee = CompanyEmployee::factory()->create(['user_id' => $away->id, 'joining_date' => null]);
    $type = CompanyLeaveType::firstOrCreate(['code' => 'ANN'], ['name' => 'Annual leave']);
    CompanyLeaveRequest::create([
        'employee_id' => $employee->id, 'leave_type_id' => $type->id,
        'start_date' => today(), 'end_date' => today(), 'total_days' => 1,
        'status' => LeaveRequestStatus::Approved,
    ])->days()->create(['leave_date' => today(), 'portion' => LeaveDayPortion::Full, 'day_value' => 1]);

    $lead = Lead::factory()->create(['organization_id' => $this->seller->id, 'assigned_user_id' => null]);

    expect($lead->fresh()->assigned_user_id)->toBe($here->id);
});

it('tells the managers, not only the owner, when a client rates a demo badly, once', function () {
    $manager = User::factory()->masterAdmin()->create(['organization_id' => $this->seller->id]);
    $demo = Demo::factory()->create(['lead_id' => $this->lead->id]);

    app(DealAlerts::class)->demoRatedLow($this->lead, $demo);
    app(DealAlerts::class)->demoRatedLow($this->lead, $demo);

    expect(array_count_values(($this->inbox)($manager))['A client was not happy with the demo'])->toBe(1);
});

it('calls a trial quiet only after its first days, once a week, and puts a call on the owner list', function () {
    $fresh = Trial::factory()->create(['lead_id' => $this->lead->id, 'assigned_user_id' => $this->rep->id, 'start_date' => now()->subDay()]);
    app(DealAlerts::class)->trialGoneQuiet($fresh, ['is_inactive' => true]);

    expect(($this->inbox)($this->rep))->not->toContain('Trial has gone quiet');

    $running = Trial::factory()->create(['lead_id' => $this->lead->id, 'assigned_user_id' => $this->rep->id, 'start_date' => now()->subDays(5)]);
    app(DealAlerts::class)->trialGoneQuiet($running, ['is_inactive' => false]);
    app(DealAlerts::class)->trialGoneQuiet($running, ['is_inactive' => true]);
    app(DealAlerts::class)->trialGoneQuiet($running, ['is_inactive' => true]);

    expect(array_count_values(($this->inbox)($this->rep))['Trial has gone quiet'])->toBe(1)
        ->and(Task::query()->where('title', 'like', 'Call Apex Dental: trial has gone quiet')->count())->toBe(1);
});

it('skips a rep on a half day off only for the half that is happening now', function () {
    setPermissionsTeamId(0);
    Role::firstOrCreate(['name' => 'Sales Representative', 'guard_name' => 'web']);
    $this->travelTo(now()->setTime(10, 0));

    $this->rep->delete();
    $morningOff = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->seller->id]);
    $afternoonOff = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->seller->id]);
    $morningOff->assignRole('Sales Representative');
    $afternoonOff->assignRole('Sales Representative');

    $type = CompanyLeaveType::firstOrCreate(['code' => 'ANN'], ['name' => 'Annual leave']);

    foreach ([[$morningOff, 'first_half'], [$afternoonOff, 'second_half']] as [$user, $half]) {
        $employee = CompanyEmployee::factory()->create(['user_id' => $user->id, 'joining_date' => null]);
        CompanyLeaveRequest::create([
            'employee_id' => $employee->id, 'leave_type_id' => $type->id,
            'start_date' => today(), 'end_date' => today(), 'total_days' => 0.5,
            'status' => LeaveRequestStatus::Approved,
        ])->days()->create(['leave_date' => today(), 'portion' => LeaveDayPortion::Half, 'half_period' => $half, 'day_value' => 0.5]);
    }

    $lead = Lead::factory()->create(['organization_id' => $this->seller->id, 'assigned_user_id' => null]);

    expect($lead->fresh()->assigned_user_id)->toBe($afternoonOff->id);
});

it('tells the owner once, and puts a call on their list, when the expected close date passes', function () {
    $this->lead->update(['expected_close_date' => now()->subDay()->toDateString()]);

    app(LeadAutomationService::class)->flagPassedCloseDates();
    app(LeadAutomationService::class)->flagPassedCloseDates();

    expect(array_count_values(($this->inbox)($this->rep))['Close date has passed'])->toBe(1)
        ->and(Task::query()->where('title', 'like', 'Follow up: Apex Dental missed%')->count())->toBe(1);
});

it('says nothing about a close date that is still ahead or belongs to a finished deal', function (int $daysFromNow, LeadStatus $status) {
    $this->lead->forceFill(['expected_close_date' => now()->addDays($daysFromNow), 'status' => $status])->saveQuietly();

    app(LeadAutomationService::class)->flagPassedCloseDates();

    expect(($this->inbox)($this->rep))->not->toContain('Close date has passed');
})->with([
    'still ahead' => [3, LeadStatus::QuotationSent],
    'already won' => [-3, LeadStatus::Won],
]);
