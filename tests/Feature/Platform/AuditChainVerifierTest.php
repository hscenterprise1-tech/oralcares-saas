<?php

declare(strict_types=1);

use App\Models\SecurityAuditLog;
use App\Services\Security\AuditChainVerifier;
use App\Services\Security\SecurityAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
 * The verifier must say what is true about a trail that survived a change of the application's clock zone: entries written
 * while it kept UTC verify when declared so, an entry that was edited or removed is still found and named, nothing is ever
 * rewritten, and a wrong declaration is not a blanket pass.
 */
beforeEach(function () {
    $this->zone = date_default_timezone_get();
});

afterEach(function () {
    date_default_timezone_set($this->zone);
});

/** Write entries through the real writer while the application keeps time in the given zone. */
function auditWrite(string $zone, string ...$events): void
{
    date_default_timezone_set($zone);

    foreach ($events as $event) {
        app(SecurityAudit::class)->record($event, null, ['n' => $event]);
    }
}

/** A trail with three entries from the UTC era (ids 1–3) and two from the Kolkata era (ids 4–5). */
function auditAcrossAZoneChange(): void
{
    auditWrite('UTC', 'auth.login', 'auth.login', 'auth.logout');
    auditWrite('Asia/Kolkata', 'auth.login', 'document.downloaded');
}

it('verifies a trail written in one zone, and says nothing is read as UTC', function () {
    auditWrite('Asia/Kolkata', 'a.one', 'a.two', 'a.three');

    $report = app(AuditChainVerifier::class)->verify();

    expect($report['intact'])->toBeTrue()
        ->and($report['checked'])->toBe(3)
        ->and($report['verified'])->toBe(3)
        ->and($report['legacy_utc'])->toBe(0)
        ->and($report['failures'])->toBe([])
        ->and($report['first_id'])->toBe(1)
        ->and($report['head']['id'])->toBe(3)
        ->and($report['head']['hash'])->toBe(SecurityAuditLog::query()->latest('id')->value('entry_hash'));
});

it('fails the entries written before a zone change, calls the failure a time-zone one, and proposes the boundary', function () {
    auditAcrossAZoneChange();

    date_default_timezone_set('Asia/Kolkata');
    $report = app(AuditChainVerifier::class)->verify();

    expect($report['intact'])->toBeFalse()
        ->and($report['failed'])->toBe(3)
        ->and($report['by_class'])->toBe(['link' => 0, 'hash' => 0, 'timezone' => 3])
        ->and(collect($report['failures'])->pluck('id')->all())->toBe([1, 2, 3])
        ->and($report['first_failure_id'])->toBe(1)
        /* The two entries after the change still verify: the damage is not spread down the chain. */
        ->and($report['verified'])->toBe(2)
        ->and($report['suggested_utc_until_id'])->toBe(3);
});

it('verifies the whole trail once the boundary is declared, counting what it read as UTC', function () {
    auditAcrossAZoneChange();

    date_default_timezone_set('Asia/Kolkata');
    $report = app(AuditChainVerifier::class)->verify(3);

    expect($report['intact'])->toBeTrue()
        ->and($report['verified'])->toBe(5)
        ->and($report['legacy_utc'])->toBe(3)
        ->and($report['utc_until_id'])->toBe(3);

    $this->artisan('security:verify-audit-chain', ['--utc-until-id' => 3])->expectsOutputToContain('3 of them read as UTC up to id 3')->assertExitCode(0);
    config(['security.audit.utc_until_id' => 3]);
    $this->artisan('security:verify-audit-chain')->assertExitCode(0);
});

it('does not turn a wrong boundary into a pass', function () {
    auditAcrossAZoneChange();
    date_default_timezone_set('Asia/Kolkata');
    $verify = fn (int $until) => app(AuditChainVerifier::class)->verify($until);

    /* Too early: entry 3 is a UTC-era entry read in the application zone. */
    $early = $verify(2);
    expect($early['intact'])->toBeFalse()->and(collect($early['failures'])->pluck('id')->all())->toBe([3])->and($early['failures'][0]['class'])->toBe('timezone');

    /* Too late: entry 4 was written in the application zone and is misread as UTC. */
    $late = $verify(4);
    expect($late['intact'])->toBeFalse()->and(collect($late['failures'])->pluck('id')->all())->toBe([4])->and($late['failures'][0]['class'])->toBe('hash');
});

it('still finds an entry edited in place, names it, and verifies everything around it', function () {
    auditWrite('Asia/Kolkata', 'e.one', 'e.two', 'e.three', 'e.four');

    DB::table('security_audit_logs')->where('id', 2)->update(['context' => json_encode(['n' => 'tampered'])]);
    $report = app(AuditChainVerifier::class)->verify();

    expect($report['intact'])->toBeFalse()
        ->and($report['by_class'])->toBe(['link' => 0, 'hash' => 1, 'timezone' => 0])
        ->and(collect($report['failures'])->pluck('id')->all())->toBe([2])
        ->and($report['verified'])->toBe(3)
        ->and($report['suggested_utc_until_id'])->toBeNull();
});

it('still finds an entry removed, as a broken link at the entry after the gap', function () {
    auditWrite('Asia/Kolkata', 'r.one', 'r.two', 'r.three', 'r.four');

    DB::table('security_audit_logs')->where('id', 2)->delete();
    $report = app(AuditChainVerifier::class)->verify();

    expect($report['intact'])->toBeFalse()
        ->and($report['by_class'])->toBe(['link' => 1, 'hash' => 0, 'timezone' => 0])
        ->and(collect($report['failures'])->pluck('id')->all())->toBe([3])
        ->and($report['verified'])->toBe(2);
});

it('still finds an entry inserted out of band with a made-up hash', function () {
    auditWrite('Asia/Kolkata', 'i.one', 'i.two');

    DB::table('security_audit_logs')->insert(['event' => 'forged', 'prev_hash' => str_repeat('a', 64), 'entry_hash' => str_repeat('b', 64), 'occurred_at' => now()]);
    $report = app(AuditChainVerifier::class)->verify();

    expect($report['intact'])->toBeFalse()->and(collect($report['failures'])->pluck('id')->all())->toBe([3]);
});

it('reports every failure by name, however many, and the order they occur in', function () {
    auditWrite('Asia/Kolkata', 'm.1', 'm.2', 'm.3', 'm.4', 'm.5', 'm.6');

    DB::table('security_audit_logs')->whereIn('id', [2, 5])->update(['event' => 'edited']);
    $report = app(AuditChainVerifier::class)->verify();

    expect(collect($report['failures'])->pluck('id')->all())->toBe([2, 5])
        ->and($report['failed'])->toBe(2)
        ->and($report['first_failure_id'])->toBe(2);
});

it('writes nothing: no insert, update or delete is issued while it verifies, and every stored hash is as it was', function () {
    auditAcrossAZoneChange();
    date_default_timezone_set('Asia/Kolkata');
    $before = DB::table('security_audit_logs')->orderBy('id')->get(['id', 'prev_hash', 'entry_hash', 'occurred_at'])->toJson();
    $writes = [];
    DB::listen(function ($query) use (&$writes) {
        if (preg_match('/^\s*(insert|update|delete|alter|drop|truncate|replace)\b/i', $query->sql)) {
            $writes[] = $query->sql;
        }
    });

    app(AuditChainVerifier::class)->verify();
    app(AuditChainVerifier::class)->verify(3);
    $this->artisan('security:verify-audit-chain', ['--json' => true])->assertExitCode(1);

    expect($writes)->toBe([])
        ->and(DB::table('security_audit_logs')->orderBy('id')->get(['id', 'prev_hash', 'entry_hash', 'occurred_at'])->toJson())->toBe($before);
});

it('prints the integrity report as JSON, with the head to anchor on, and exits by the result', function () {
    auditWrite('Asia/Kolkata', 'j.one', 'j.two');

    $exit = Artisan::call('security:verify-audit-chain', ['--json' => true]);
    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(0)
        ->and($report['intact'])->toBeTrue()
        ->and($report['checked'])->toBe(2)
        ->and($report['head']['id'])->toBe(2)
        ->and($report['head']['hash'])->toBe(SecurityAuditLog::query()->latest('id')->value('entry_hash'))
        ->and($report['generated_at'])->not->toBeEmpty();

    DB::table('security_audit_logs')->where('id', 1)->update(['event' => 'edited']);

    expect(Artisan::call('security:verify-audit-chain', ['--json' => true]))->toBe(1)
        ->and(json_decode(Artisan::output(), true)['intact'])->toBeFalse();
});

it('says in words which kind of failure it found and what to do about a time-zone one', function () {
    auditAcrossAZoneChange();
    date_default_timezone_set('Asia/Kolkata');

    $exit = Artisan::call('security:verify-audit-chain');
    $output = Artisan::output();

    expect($exit)->toBe(1)
        ->and($output)->toContain('Chain broken at security_audit_logs.id = 1')
        ->and($output)->toContain('3 timezone')
        ->and($output)->toContain('the rest verify')
        ->and($output)->toContain('SECURITY_AUDIT_UTC_UNTIL_ID=3')
        ->and($output)->toContain('Nothing is rewritten');
});

it('leaves unchained entries out of the check and says so', function () {
    DB::table('security_audit_logs')->insert(['event' => 'old.before.chain', 'occurred_at' => now()]);
    auditWrite('Asia/Kolkata', 'u.one');

    $report = app(AuditChainVerifier::class)->verify();

    expect($report['intact'])->toBeTrue()->and($report['unchained'])->toBe(1)->and($report['checked'])->toBe(1);
});
