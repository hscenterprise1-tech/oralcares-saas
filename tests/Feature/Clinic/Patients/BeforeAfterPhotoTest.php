<?php

use App\ClinicRole;
use App\Models\AttachedDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ReceptionFixture;

/**
 * Before and after treatment photos, shown side by side to clinical staff.
 */
test('uploaded before and after photos are paired, and the front desk does not see them', function () {
    Storage::fake();
    $f = ReceptionFixture::make('photos');
    $patient = $f->patient();
    $asOwner = fn () => $this->actingAs($f->owner)->withSession(withOwnerMode($f->session));

    // A real one-pixel PNG: the fake image helper needs the GD extension.
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    foreach (['before_photo', 'after_photo'] as $type) {
        $asOwner()->post("/clinic/patients/{$patient->id}/documents", ['document' => UploadedFile::fake()->createWithContent("{$type}.png", $png), 'document_type' => $type])
            ->assertSessionHasNoErrors();
    }
    expect(AttachedDocument::query()->withoutGlobalScopes()->count())->toBe(2);

    $asOwner()->get("/clinic/patients/{$patient->id}")->assertInertia(fn ($page) => $page
        ->has('overview.before_after.before', 1)
        ->has('overview.before_after.after', 1));

    [$desk, $session] = $f->memberWithRole(ClinicRole::Receptionist);
    $this->actingAs($desk)->withSession($session)->get("/clinic/patients/{$patient->id}")
        ->assertInertia(fn ($page) => $page->where('overview.before_after', null));
});
