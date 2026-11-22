<?php

use App\Models\CompanyTwoFactorCredential;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\Services\Auth\CompanyTwoFactor;
use App\Services\Auth\Totp;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * The code for the current 30-second step, or a later one. Enrolling spends the
 * current step, so a sign-in straight afterwards needs the next.
 */
function totpNow(User $user, int $stepsAhead = 0): string
{
    $totp = app(Totp::class);
    $secret = CompanyTwoFactorCredential::where('user_id', $user->id)->firstOrFail()->secret;

    return $totp->codeAtStep($secret, $totp->stepAt() + $stepsAhead);
}

/**
 * @return list<string> The recovery codes.
 */
function enrol(User $user): array
{
    $twoFactor = app(CompanyTwoFactor::class);
    $twoFactor->beginEnrolment($user);

    return $twoFactor->confirm($user, totpNow($user));
}

function passwordStep(mixed $test): mixed
{
    return $test->post(route('company.login'), ['email' => 'admin@example.test', 'password' => 'correct-horse-battery']);
}

beforeEach(function () {
    $this->admin = User::factory()->create([
        'user_type' => UserType::MasterAdmin,
        'email' => 'admin@example.test',
        'password' => 'correct-horse-battery',
    ]);
});

/* ═════════════════════════ the algorithm ═════════════════════════════ */

it('matches the RFC 6238 test vectors', function () {
    $totp = new Totp;
    $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // ASCII "12345678901234567890"

    /* The RFC lists 8 digits; the 6-digit code is its last six. */
    expect($totp->codeAtStep($secret, $totp->stepAt(59)))->toBe('287082')
        ->and($totp->codeAtStep($secret, $totp->stepAt(1111111109)))->toBe('081804')
        ->and($totp->codeAtStep($secret, $totp->stepAt(1234567890)))->toBe('005924');
});

it('accepts one step of clock drift, refuses more, and refuses a replayed step', function () {
    $totp = new Totp;
    $secret = $totp->generateSecret();
    $time = 1700000000;
    $step = $totp->stepAt($time);

    expect($totp->verify($secret, $totp->codeAtStep($secret, $step), null, $time))->toBe($step)
        ->and($totp->verify($secret, $totp->codeAtStep($secret, $step - 1), null, $time))->toBe($step - 1)
        ->and($totp->verify($secret, $totp->codeAtStep($secret, $step + 2), null, $time))->toBeNull()
        ->and($totp->verify($secret, $totp->codeAtStep($secret, $step), $step, $time))->toBeNull()
        ->and($totp->verify($secret, 'abcdef', null, $time))->toBeNull()
        ->and($totp->verify($secret, '', null, $time))->toBeNull();
});

it('builds an otpauth uri an authenticator app understands', function () {
    $uri = (new Totp)->provisioningUri('ABCDEFGH', 'a@b.test', 'OralCares');

    expect($uri)->toStartWith('otpauth://totp/OralCares%3Aa%40b.test?secret=ABCDEFGH&issuer=OralCares');
});

/* ═════════════════════════ enrolment ═════════════════════════════════ */

it('stores the secret encrypted and unconfirmed until a correct code is entered', function () {
    $this->actingAs($this->admin)->post(route('company.two-factor.start'))->assertRedirect();

    $credential = CompanyTwoFactorCredential::where('user_id', $this->admin->id)->sole();
    expect($credential->isConfirmed())->toBeFalse()
        ->and(DB::table('company_two_factor_credentials')->value('secret'))->not->toBe($credential->secret);

    $this->actingAs($this->admin)->post(route('company.two-factor.confirm'), ['code' => '000000'])
        ->assertSessionHasErrors('code');
    expect(app(CompanyTwoFactor::class)->isEnabled($this->admin))->toBeFalse();

    $this->actingAs($this->admin)->post(route('company.two-factor.confirm'), ['code' => totpNow($this->admin)])
        ->assertSessionHas('two_factor_recovery_codes');

    expect(app(CompanyTwoFactor::class)->isEnabled($this->admin))->toBeTrue();
    expect(SecurityAuditLog::where('event', 'two_factor.enabled')->count())->toBe(1);
});

it('issues ten recovery codes and keeps only their digests', function () {
    $codes = enrol($this->admin);

    expect($codes)->toHaveCount(10);

    $stored = CompanyTwoFactorCredential::where('user_id', $this->admin->id)->value('recovery_codes');
    expect($stored)->toHaveCount(10)->and($stored)->not->toContain($codes[0]);
});

/* ═════════════════════════ signing in ════════════════════════════════ */

it('signs a user without two-factor straight in, as before', function () {
    passwordStep($this)->assertRedirect();

    $this->assertAuthenticatedAs($this->admin);
});

it('stops a user with two-factor at the code step with no session until it is passed', function () {
    enrol($this->admin);

    passwordStep($this)->assertRedirect(route('company.two-factor.challenge'));

    $this->assertGuest();
    $this->get(route('company.dashboard'))->assertRedirect(route('company.login'));

    $this->post(route('company.two-factor.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
    $this->assertGuest();

    $this->post(route('company.two-factor.verify'), ['code' => totpNow($this->admin, 1)])->assertRedirect();
    $this->assertAuthenticatedAs($this->admin);
});

it('refuses a wrong password outright and offers no code step', function () {
    enrol($this->admin);

    $this->post(route('company.login'), ['email' => 'admin@example.test', 'password' => 'wrong'])
        ->assertSessionHasErrors('email');

    $this->get(route('company.two-factor.challenge'))->assertRedirect(route('company.login'));
});

it('refuses a code that was already used', function () {
    enrol($this->admin);
    $credential = CompanyTwoFactorCredential::where('user_id', $this->admin->id)->firstOrFail();

    passwordStep($this);
    $this->post(route('company.two-factor.verify'), ['code' => app(Totp::class)->codeAtStep($credential->secret, $credential->last_used_step)])
        ->assertSessionHasErrors('code');

    $this->assertGuest();
});

it('lets a recovery code in once and never again', function () {
    $codes = enrol($this->admin);

    passwordStep($this);
    $this->post(route('company.two-factor.verify'), ['recovery_code' => strtolower($codes[0])])->assertRedirect();
    $this->assertAuthenticatedAs($this->admin);

    $this->post(route('company.logout'));

    passwordStep($this);
    $this->post(route('company.two-factor.verify'), ['recovery_code' => $codes[0]])->assertSessionHasErrors('code');
    $this->assertGuest();

    expect(SecurityAuditLog::where('event', 'two_factor.recovery_code_used')->count())->toBe(1);
});

it('throttles guessing at the code', function () {
    enrol($this->admin);
    passwordStep($this);

    foreach (range(1, 5) as $attempt) {
        $this->post(route('company.two-factor.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
    }

    $this->post(route('company.two-factor.verify'), ['code' => totpNow($this->admin)])->assertStatus(429);
});

it('forgets a half-finished sign-in after ten minutes', function () {
    enrol($this->admin);
    passwordStep($this);

    $this->travel(11)->minutes();

    $this->get(route('company.two-factor.challenge'))->assertRedirect(route('company.login'));
});

/* ═════════════════════════ managing it ═══════════════════════════════ */

it('needs the password to turn it off or reissue recovery codes', function () {
    enrol($this->admin);

    $this->actingAs($this->admin)->post(route('company.two-factor.disable'), ['password' => 'wrong'])->assertSessionHasErrors('password');
    expect(app(CompanyTwoFactor::class)->isEnabled($this->admin))->toBeTrue();

    $this->actingAs($this->admin)->post(route('company.two-factor.regenerate'), ['password' => 'correct-horse-battery'])
        ->assertSessionHas('two_factor_recovery_codes');

    $this->actingAs($this->admin)->post(route('company.two-factor.disable'), ['password' => 'correct-horse-battery'])->assertRedirect();
    expect(app(CompanyTwoFactor::class)->isEnabled($this->admin))->toBeFalse();
    expect(SecurityAuditLog::where('event', 'two_factor.disabled')->count())->toBe(1);
});

it('invalidates old recovery codes when new ones are issued', function () {
    $old = enrol($this->admin);
    app(CompanyTwoFactor::class)->regenerateRecoveryCodes($this->admin);

    expect(app(CompanyTwoFactor::class)->verifyLogin($this->admin, null, $old[0]))->toBeFalse();
});

it('lets the console reset a locked-out user', function () {
    enrol($this->admin);

    $this->artisan('company:reset-two-factor', ['email' => 'admin@example.test'])->assertSuccessful();

    expect(app(CompanyTwoFactor::class)->isEnabled($this->admin))->toBeFalse();
});

/* ═════════════════════════ enforcement ═══════════════════════════════ */

it('holds an admin without two-factor at the setup page once enforcement is on', function () {
    config(['auth.company_two_factor.enforce' => true]);

    $this->actingAs($this->admin)->get(route('company.dashboard'))->assertRedirect(route('company.two-factor.show'));
    $this->actingAs($this->admin)->get(route('company.two-factor.show'))->assertOk();

    enrol($this->admin);

    $this->actingAs($this->admin)->get(route('company.dashboard'))->assertSuccessful();
});

it('does not hold an admin when enforcement is off', function () {
    $this->actingAs($this->admin)->get(route('company.dashboard'))->assertSuccessful();
});

it('refuses to let an enforced admin turn it off', function () {
    enrol($this->admin);
    config(['auth.company_two_factor.enforce' => true]);

    $this->actingAs($this->admin)->post(route('company.two-factor.disable'), ['password' => 'correct-horse-battery'])
        ->assertSessionHas('error');

    expect(app(CompanyTwoFactor::class)->isEnabled($this->admin))->toBeTrue();
});
