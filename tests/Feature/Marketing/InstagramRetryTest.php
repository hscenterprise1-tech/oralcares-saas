<?php

use App\Models\MarketingInstagramPost;
use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();

    $this->org = Organization::factory()->create();
    $this->user = User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $this->org->id,
    ]);
    grantMarketingPermissions($this->user);
});

function instagramPost(array $attributes = []): MarketingInstagramPost
{
    return MarketingInstagramPost::create(array_merge([
        'organization_id' => test()->org->id,
        'topic' => 'Festival greeting',
        'caption' => 'A caption',
        'status' => 'pending_approval',
        'created_by_user_id' => test()->user->id,
    ], $attributes));
}

it('puts a failed post back in review with its error cleared, without publishing it', function () {
    $post = instagramPost(['status' => 'failed', 'error_message' => 'No Instagram account connected.']);

    $this->actingAs($this->user)
        ->post(route('company.marketing.instagram.retry', $post->id))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($post->fresh()->status)->toBe('pending_approval')
        ->and($post->fresh()->error_message)->toBeNull();

    Queue::assertNothingPushed();
});

it('only retries a failed post', function () {
    $post = instagramPost(['status' => 'published']);

    $this->actingAs($this->user)
        ->post(route('company.marketing.instagram.retry', $post->id))
        ->assertSessionHas('error');

    expect($post->fresh()->status)->toBe('published');
});

it('will not retry another organisation\'s post', function () {
    $other = Organization::factory()->create();
    $post = instagramPost(['organization_id' => $other->id, 'status' => 'failed']);

    $this->actingAs($this->user)
        ->post(route('company.marketing.instagram.retry', $post->id))
        ->assertNotFound();

    expect($post->fresh()->status)->toBe('failed');
});

it('counts only published posts as published, not rejected or failed ones', function () {
    instagramPost(['status' => 'published']);
    instagramPost(['status' => 'rejected']);
    instagramPost(['status' => 'failed']);

    $this->actingAs($this->user)
        ->get(route('company.marketing.instagram.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('counts.published', 1)
            ->where('counts.history', 3));
});
