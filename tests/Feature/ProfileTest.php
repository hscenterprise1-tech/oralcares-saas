<?php

use App\Models\User;
use App\UserType;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get('/profile');

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $user->refresh();

    $this->assertSame('Test User', $user->name);
    $this->assertSame('test@example.com', $user->email);
    $this->assertNull($user->email_verified_at);
});

test('profile phone number can be saved for WhatsApp reminders', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '+91 98765 43210',
        ]);

    $response->assertSessionHasNoErrors()->assertRedirect('/profile');

    $this->assertSame('+91 98765 43210', $user->refresh()->phone);
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $this->assertNotNull($user->refresh()->email_verified_at);
});

/*
 * Both tests below were inverted on purpose (2026-10-02): a user can no longer
 * delete their own account from the profile page. Accounts are closed
 * administratively (see ProfileController::destroy).
 */
test('user cannot delete their own account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete('/profile', [
            'password' => 'password',
        ]);

    $response->assertForbidden();

    $this->assertAuthenticatedAs($user);
    $this->assertNotNull($user->fresh());
});

test('account deletion is refused before the password is checked', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from('/profile')
        ->delete('/profile', [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertForbidden()
        ->assertSessionHasNoErrors();

    $this->assertNotNull($user->fresh());
});

/*
 * Company users get the profile and notification pages inside the Company
 * shell; every other user type keeps the Blade pages. The forms, routes and
 * notification API are the same for both.
 */
test('a company user gets the profile page in the Company shell', function () {
    $user = User::factory()->companyUser()->create(['phone' => '+91 98765 43210']);

    $this->actingAs($user)
        ->get('/profile')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Company/Account/Profile')
            ->where('profile.name', $user->name)
            ->where('profile.email', $user->email)
            ->where('profile.phone', '+91 98765 43210'));
});

test('a company user gets the notification pages in the Company shell', function () {
    $user = User::factory()->companyUser()->create();

    $this->actingAs($user)->get('/notifications')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Company/Account/Notifications'));

    $this->actingAs($user)->get('/notifications/preferences')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Company/Account/NotificationPreferences'));
});

test('a clinic user keeps the Blade profile and notification pages', function () {
    $user = User::factory()->create(['user_type' => UserType::ClinicUser]);

    $this->actingAs($user)->get('/profile')->assertOk()->assertViewIs('profile.edit');
    $this->actingAs($user)->get('/notifications')->assertOk()->assertViewIs('notifications.index');
});
