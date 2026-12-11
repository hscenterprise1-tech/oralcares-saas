<?php

use App\Models\PatientFamilyLink;
use App\Services\Patient\PatientFamily;
use Carbon\CarbonImmutable;
use Tests\Support\ReceptionFixture;

/**
 * Joining patients of one clinic into a family.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('family');
    $this->father = $this->f->patient();
    $this->child = $this->f->patient();
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session));
});

test('a family link reads the right way round from both records and can be removed', function () {
    ($this->asOwner)()->post("/clinic/patients/{$this->father->id}/family", ['relative_id' => $this->child->id, 'relation' => 'child'])
        ->assertSessionHasNoErrors()->assertRedirect();

    $family = app(PatientFamily::class);
    expect($family->members($this->father, $this->f->owner)[0])->toMatchArray(['patient_id' => $this->child->id, 'relation' => 'Child'])
        ->and($family->members($this->child, $this->f->owner)[0])->toMatchArray(['patient_id' => $this->father->id, 'relation' => 'Parent']);

    // The same pair cannot be added twice, from either side.
    ($this->asOwner)()->post("/clinic/patients/{$this->child->id}/family", ['relative_id' => $this->father->id, 'relation' => 'parent'])
        ->assertSessionHasErrors('relative_id');

    $link = PatientFamilyLink::query()->withoutGlobalScopes()->sole();
    ($this->asOwner)()->delete("/clinic/patients/{$this->child->id}/family/{$link->id}")->assertRedirect();
    expect($family->members($this->father, $this->f->owner))->toBe([]);
});

test('a patient of another clinic cannot be added', function () {
    $stranger = ReceptionFixture::make('family-other')->patient();

    ($this->asOwner)()->post("/clinic/patients/{$this->father->id}/family", ['relative_id' => $stranger->id, 'relation' => 'sibling'])
        ->assertNotFound();

    expect(PatientFamilyLink::query()->withoutGlobalScopes()->count())->toBe(0);
});
