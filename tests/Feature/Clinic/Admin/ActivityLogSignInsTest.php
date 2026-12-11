<?php

use App\Models\LoginHistory;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

beforeEach(function () {
    $this->fx = ReceptionFixture::make('sign-ins');
});

it('shows the owner when each of their own people last signed in, without the IP address', function () {
    $outsider = User::factory()->create(['name' => 'Someone Else']);
    foreach ([$this->fx->owner, $outsider] as $user) {
        LoginHistory::create([
            'user_id' => $user->id, 'browser' => 'Mozilla/5.0 (iPhone) Safari/604.1',
            'ip_address' => '203.0.113.7', 'login_time' => now()->subDay(), 'status' => 'success',
        ]);
    }

    $this->actingAs($this->fx->owner)->withSession($this->fx->session)
        ->get(route('clinic.activity.index', ['area' => 'signins']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('signins', 1)
            ->where('signins.0.id', $this->fx->owner->id)
            ->where('signins.0.device', 'Phone or tablet · Safari')
            ->missing('signins.0.ip_address'));
});
