<?php

use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/** A new clinic's owner is walked to the first patient in numbered steps on Home. */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-22 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('owner-setup-steps');
    $this->steps = function (): ?array {
        $sections = [];
        $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session))->get('/clinic/dashboard')->assertOk()
            ->assertInertia(function (Assert $page) use (&$sections) {
                $sections = $page->toArray()['props']['sections'];
            });

        return $sections['setup']['steps'] ?? null;
    };
});

test('a new clinic sees its steps, each ticked once it is true', function () {
    $before = collect(($this->steps)())->keyBy('id');

    // The fixture has doctors, but no opening hours, services or patients yet.
    expect($before->get('doctor')['done'])->toBeTrue()
        ->and($before->get('branch')['done'])->toBeFalse()
        ->and($before->get('prices')['done'])->toBeFalse()
        ->and($before->get('patient')['done'])->toBeFalse();

    $this->f->patient('First', 'Patient');

    expect(collect(($this->steps)())->keyBy('id')->get('patient')['done'])->toBeTrue();
});

test('a clinic past its first two months is not shown the steps', function () {
    $this->f->clinic->forceFill(['created_at' => now()->subDays(61)])->save();

    expect(($this->steps)())->toBeNull();
});
