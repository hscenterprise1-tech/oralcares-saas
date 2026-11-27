<?php

use App\Models\MarketingCannedReply;
use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->create();

    $this->rep = User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $this->org->id,
    ]);
    grantMarketingPermissions($this->rep, ['view-marketing']);

    $this->manager = User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $this->org->id,
    ]);
    grantMarketingPermissions($this->manager);
});

it('lets a rep keep replies of their own', function () {
    $this->actingAs($this->rep)
        ->post(route('company.marketing.canned-replies.store'), ['title' => 'Demo link', 'body' => 'Hi {{name}}, here is the demo link.'])
        ->assertSessionHasNoErrors();

    $reply = MarketingCannedReply::firstOrFail();

    expect($reply->user_id)->toBe($this->rep->id)
        ->and($reply->organization_id)->toBe($this->org->id);
});

it('lets only someone who manages settings share a reply with the team', function () {
    $this->actingAs($this->rep)
        ->post(route('company.marketing.canned-replies.store'), ['title' => 'Hours', 'body' => 'We are open 9 to 6.', 'shared' => true])
        ->assertForbidden();

    $this->actingAs($this->manager)
        ->post(route('company.marketing.canned-replies.store'), ['title' => 'Hours', 'body' => 'We are open 9 to 6.', 'shared' => true])
        ->assertSessionHasNoErrors();

    expect(MarketingCannedReply::firstOrFail()->user_id)->toBeNull();
});

it('shows a person the team\'s replies and their own, never someone else\'s', function () {
    MarketingCannedReply::factory()->create(['organization_id' => $this->org->id, 'title' => 'Team reply']);
    MarketingCannedReply::factory()->ownedBy($this->rep->id)->create(['organization_id' => $this->org->id, 'title' => 'My reply']);
    MarketingCannedReply::factory()->ownedBy($this->manager->id)->create(['organization_id' => $this->org->id, 'title' => 'Manager private']);
    MarketingCannedReply::factory()->create(['title' => 'Another organisation']);

    $titles = collect($this->actingAs($this->rep)->getJson(route('company.marketing.canned-replies.index'))->assertOk()->json())->pluck('title');

    expect($titles->all())->toContain('Team reply', 'My reply')
        ->and($titles->all())->not->toContain('Manager private')
        ->and($titles->all())->not->toContain('Another organisation');
});

it('puts the replies people use most first, and counts a use', function () {
    $quiet = MarketingCannedReply::factory()->create(['organization_id' => $this->org->id, 'title' => 'Aaa quiet']);
    $busy = MarketingCannedReply::factory()->create(['organization_id' => $this->org->id, 'title' => 'Zzz busy']);

    $this->actingAs($this->rep)->postJson(route('company.marketing.canned-replies.used', $busy->id))->assertOk()->assertJson(['uses' => 1]);

    $first = $this->actingAs($this->rep)->getJson(route('company.marketing.canned-replies.index'))->json('0.title');

    expect($first)->toBe('Zzz busy')->and($quiet->fresh()->uses)->toBe(0);
});

it('lets a rep change and remove their own reply but not the team\'s', function () {
    $mine = MarketingCannedReply::factory()->ownedBy($this->rep->id)->create(['organization_id' => $this->org->id]);
    $team = MarketingCannedReply::factory()->create(['organization_id' => $this->org->id]);

    $this->actingAs($this->rep)
        ->put(route('company.marketing.canned-replies.update', $mine->id), ['title' => 'Renamed', 'body' => 'New body'])
        ->assertSessionHasNoErrors();
    expect($mine->fresh()->title)->toBe('Renamed');

    $this->actingAs($this->rep)
        ->put(route('company.marketing.canned-replies.update', $team->id), ['title' => 'Hijack', 'body' => 'x'])
        ->assertForbidden();
    $this->actingAs($this->rep)->delete(route('company.marketing.canned-replies.destroy', $team->id))->assertForbidden();

    $this->actingAs($this->rep)->delete(route('company.marketing.canned-replies.destroy', $mine->id));
    expect(MarketingCannedReply::find($mine->id))->toBeNull()->and(MarketingCannedReply::find($team->id))->not->toBeNull();

    $this->actingAs($this->manager)->delete(route('company.marketing.canned-replies.destroy', $team->id));
    expect(MarketingCannedReply::find($team->id))->toBeNull();
});

it('cannot reach another person\'s private reply or another organisation\'s', function () {
    $private = MarketingCannedReply::factory()->ownedBy($this->manager->id)->create(['organization_id' => $this->org->id]);
    $foreign = MarketingCannedReply::factory()->create();

    $this->actingAs($this->rep)->postJson(route('company.marketing.canned-replies.used', $private->id))->assertNotFound();
    $this->actingAs($this->rep)->delete(route('company.marketing.canned-replies.destroy', $foreign->id))->assertNotFound();
});

it('refuses an empty reply', function () {
    $this->actingAs($this->rep)
        ->post(route('company.marketing.canned-replies.store'), ['title' => '', 'body' => ''])
        ->assertSessionHasErrors(['title', 'body']);
});

it('works for a head-office user who has no organisation of their own', function () {
    $provider = Organization::factory()->provider()->create();
    $hq = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => null]);
    grantMarketingPermissions($hq);

    $this->actingAs($hq)
        ->post(route('company.marketing.canned-replies.store'), ['title' => 'HQ reply', 'body' => 'Hello from head office', 'shared' => true])
        ->assertSessionHasNoErrors();

    $reply = MarketingCannedReply::where('title', 'HQ reply')->firstOrFail();
    expect($reply->organization_id)->toBe($provider->id);

    expect(collect($this->actingAs($hq)->getJson(route('company.marketing.canned-replies.index'))->json())->pluck('title')->all())
        ->toContain('HQ reply');
});
