<?php

use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Seeing Marketing is not the same as running it. Each of these changes what
 * the company sends, or how it is connected, and takes its own permission.
 */
dataset('marketing writes', [
    'connect a WhatsApp number' => ['post', 'company.marketing.whatsapp.store', 'manage-marketing-settings'],
    'change sending settings' => ['put', 'company.marketing.settings.update', 'manage-marketing-settings'],
    'freeze all sending' => ['post', 'company.marketing.settings.emergency-freeze', 'emergency-marketing-killswitch'],
    'connect Instagram' => ['post', 'company.marketing.instagram.settings.store', 'manage-marketing-settings'],
    'draft an Instagram post' => ['post', 'company.marketing.instagram.generate', 'send-marketing-campaigns'],
    'create an automation' => ['post', 'company.marketing.automations.store', 'send-marketing-campaigns'],
    'create a segment' => ['post', 'company.marketing.audiences.store', 'manage-marketing-contacts'],
    'sync templates' => ['post', 'company.marketing.templates.sync', 'manage-marketing-templates'],
]);

it('refuses somebody who may only look at Marketing', function (string $method, string $route) {
    $viewer = User::factory()->create(['user_type' => UserType::CompanyUser]);
    grantMarketingPermissions($viewer, ['view-marketing']);

    $this->actingAs($viewer)->{$method}(route($route))->assertForbidden();
})->with('marketing writes');

it('lets through somebody who holds the permission for it', function (string $method, string $route, string $permission) {
    $user = User::factory()->create(['user_type' => UserType::CompanyUser]);
    grantMarketingPermissions($user, ['view-marketing', $permission]);

    expect($this->actingAs($user)->{$method}(route($route))->status())->not->toBe(403);
})->with('marketing writes');
