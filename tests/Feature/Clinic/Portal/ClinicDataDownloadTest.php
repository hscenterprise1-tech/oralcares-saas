<?php

use App\ClinicRole;
use App\Models\BackupRun;
use App\Models\CompanySupportTicket;
use App\Models\SecurityAuditLog;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/**
 * The owner's own copy of the clinic's data, and the backup status.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('data');
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session));
});

test('the owner downloads only their own clinic and it is written to the activity log', function () {
    $mine = $this->f->patient();
    $theirs = ReceptionFixture::make('other')->patient();
    $theirs->forceFill(['phone' => '9000011111'])->save();

    $response = ($this->asOwner)()->get('/clinic/admin/settings/data/download')->assertOk()->assertDownload();

    $zip = new ZipArchive;
    $zip->open($response->baseResponse->getFile()->getPathname());
    $patients = (string) $zip->getFromName('patients.csv');
    $zip->close();

    expect($patients)->toContain((string) $mine->uhid)->not->toContain('9000011111')
        ->and(SecurityAuditLog::where('clinic_id', $this->f->clinic->id)->where('event', 'backup.clinic_data_downloaded')->exists())->toBeTrue();
});

test('nobody but the owner can see or download the clinic data', function () {
    [$admin, $session] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);

    $this->actingAs($admin)->withSession($session)->get('/clinic/admin/settings/data')->assertForbidden();
    $this->actingAs($admin)->withSession($session)->get('/clinic/admin/settings/data/download')->assertForbidden();
});

test('the backup status says whether a recent copy exists', function () {
    $state = function (): string {
        $found = '';
        ($this->asOwner)()->get('/clinic/admin/settings/data')->assertOk()->assertInertia(function (Assert $page) use (&$found) {
            $found = $page->toArray()['props']['backup']['state'];
        });

        return $found;
    };

    expect($state())->toBe('none');

    $run = BackupRun::create(['status' => BackupRun::SUCCEEDED, 'disk' => 'local', 'path' => 'backups/a.sql.gz', 'started_at' => now()->subDays(3), 'finished_at' => now()->subDays(3)]);
    expect($state())->toBe('late');

    $run->update(['finished_at' => now()->subHour()]);
    expect($state())->toBe('good');
});

test('the data page lists the clinic\'s own downloads, and the owner can ask for older data', function () {
    ($this->asOwner)()->get('/clinic/admin/settings/data/download')->assertOk();

    ($this->asOwner)()->get('/clinic/admin/settings/data')->assertInertia(fn (Assert $page) => $page
        ->has('history.downloads', 1)
        ->where('history.downloads.0.by', $this->f->owner->name));

    ($this->asOwner)()->post('/clinic/admin/settings/data/restore', ['from_date' => '2026-10-10', 'note' => 'Deleted a day by mistake'])
        ->assertRedirect()->assertSessionHasNoErrors();

    $ticket = CompanySupportTicket::query()->where('clinic_id', $this->f->clinic->id)->first();
    expect($ticket->subject)->toContain('10 Oct 2026')
        ->and($ticket->priority->value)->toBe('high')
        ->and(SecurityAuditLog::where('event', 'backup.restore_requested')->exists())->toBeTrue();

    ($this->asOwner)()->post('/clinic/admin/settings/data/restore', ['from_date' => '2026-10-20'])->assertSessionHasErrors('from_date');
});

test('only the owner can ask for older data', function () {
    [$admin, $session] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);

    $this->actingAs($admin)->withSession($session)->post('/clinic/admin/settings/data/restore', ['from_date' => '2026-10-10'])->assertForbidden();
});
