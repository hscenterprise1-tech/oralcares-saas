<?php

use App\ClinicMembershipStatus;
use App\ClinicPasswordTokenPurpose;
use App\ClinicStatus;
use App\Jobs\SendPasswordOtpWhatsApp;
use App\Mail\ClinicPasswordResetMailable;
use App\Models\Clinic;
use App\Models\ClinicMembership;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Services\Auth\ClinicPasswordTokenService;
use App\UserType;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

const RESET_CONFIRMATION = 'If that matches an account at this clinic, a 6-digit code is on its way. It works for 10 minutes.';

/**
 * @return array{0: User, 1: Clinic}
 */
function resettableClinicUser(array $clinicAttributes = []): array
{
    $user = User::factory()->create([
        'user_type' => UserType::ClinicUser,
        'email' => 'staff@clinic.test',
        'password' => 'old-password',
    ]);
    $clinic = Clinic::factory()->create($clinicAttributes);
    ClinicMembership::factory()->create([
        'clinic_id' => $clinic->id,
        'user_id' => $user->id,
        'status' => ClinicMembershipStatus::Active,
    ]);

    return [$user, $clinic];
}

function issueResetToken(User $user): string
{
    return app(ClinicPasswordTokenService::class)->issue($user, ClinicPasswordTokenPurpose::Reset);
}

it('shows the forgot-password page with the clinic branding', function () {
    Clinic::factory()->create(['slug' => 'reset-dental', 'display_name' => 'Reset Dental']);

    $this->get('/clinic/password/forgot?clinic=reset-dental')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Clinic/Auth/ForgotPassword', true)
            ->where('clinicName', 'Reset Dental')
        );
});

/** Ask for a code the way the form does. */
function askForCode(string $identifier, string $query = ''): TestResponse
{
    return test()->post('/clinic/password/forgot'.$query, ['identifier' => $identifier]);
}

/** The code in the email that was queued. */
function emailedCode(): string
{
    $code = '';
    Mail::assertQueued(ClinicPasswordResetMailable::class, function ($mail) use (&$code) {
        $code = $mail->code;

        return true;
    });

    return $code;
}

/** WhatsApp switched on: OralCares' number and an authentication template. */
function enableWhatsAppCodes(): void
{
    config(['clinic_whatsapp.password_otp.template' => 'password_code']);
    WhatsAppConnection::query()->create([
        'mode' => WhatsAppConnection::SHARED, 'label' => 'OralCares', 'display_phone_number' => '+919000000000',
        'phone_number_id' => '123456', 'business_account_id' => '654321', 'access_token' => 'test-token', 'status' => 'active',
    ]);
}

it('emails a 6-digit code to an active clinic user', function () {
    Mail::fake();
    [$user] = resettableClinicUser(['slug' => 'mail-dental']);

    askForCode($user->email, query: '?clinic=mail-dental')
        ->assertRedirect('/clinic/password/code?clinic=mail-dental')
        ->assertSessionHas('success', RESET_CONFIRMATION);

    Mail::assertQueued(ClinicPasswordResetMailable::class, fn ($mail) => $mail->hasTo($user->email) && preg_match('/^\d{6}$/', $mail->code) === 1);
});

it('opens the new password page for the right code, once', function () {
    Mail::fake();
    [$user] = resettableClinicUser();
    askForCode($user->email);
    $code = emailedCode();

    $this->get('/clinic/password/code')->assertInertia(fn ($page) => $page->component('Clinic/Auth/EnterCode', true)->where('sentTo', $user->email));

    $location = $this->post('/clinic/password/code', ['code' => $code])->assertRedirect()->headers->get('Location');
    expect($location)->toContain('/clinic/password/reset/');

    $this->get($location)->assertInertia(fn ($page) => $page->where('status', 'valid')->where('email', $user->email));
    $this->post('/clinic/password/code', ['code' => $code])->assertRedirect('/clinic/password/forgot');
});

it('refuses a wrong code, and stops after five tries', function () {
    Mail::fake();
    [$user] = resettableClinicUser();
    askForCode($user->email);
    $code = emailedCode();
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach (range(1, 5) as $try) {
        $this->post('/clinic/password/code', ['code' => $wrong])->assertSessionHasErrors('code');
    }

    $this->post('/clinic/password/code', ['code' => $code])->assertSessionHasErrors('code');
});

it('refuses a code after ten minutes', function () {
    Mail::fake();
    [$user] = resettableClinicUser();
    askForCode($user->email);
    $code = emailedCode();

    $this->travel(11)->minutes();

    $this->post('/clinic/password/code', ['code' => $code])->assertSessionHasErrors('code');
});

it('answers the same way for an email that belongs to no one', function () {
    Mail::fake();

    askForCode('nobody@clinic.test')->assertRedirect('/clinic/password/code')->assertSessionHas('success', RESET_CONFIRMATION);
    $this->post('/clinic/password/code', ['code' => '123456'])->assertSessionHasErrors('code');

    Mail::assertNothingQueued();
});

it('sends nothing to accounts that cannot use the clinic portal', function (Closure $makeIneligible) {
    Mail::fake();
    [$user, $clinic] = resettableClinicUser();
    $makeIneligible($user, $clinic);

    askForCode($user->email)->assertSessionHas('success', RESET_CONFIRMATION);

    Mail::assertNothingQueued();
})->with([
    'company user' => [fn (User $user) => $user->update(['user_type' => UserType::CompanyUser])],
    'inactive membership' => [fn (User $user) => ClinicMembership::where('user_id', $user->id)->update(['status' => ClinicMembershipStatus::Inactive])],
    'suspended clinic' => [fn (User $user, Clinic $clinic) => $clinic->update(['status' => ClinicStatus::Suspended])],
]);

it('sends nothing when the email belongs to a different clinic than the page', function () {
    Mail::fake();
    [$user] = resettableClinicUser(['slug' => 'own-dental']);
    Clinic::factory()->create(['slug' => 'other-dental']);

    askForCode($user->email, query: '?clinic=other-dental')->assertSessionHas('success', RESET_CONFIRMATION);

    Mail::assertNothingQueued();
});

it('sends at most three codes in fifteen minutes and keeps the last one usable', function () {
    Mail::fake();
    [$user] = resettableClinicUser();

    foreach (range(1, 3) as $request) {
        askForCode($user->email);
    }
    $codes = Mail::queued(ClinicPasswordResetMailable::class)->map->code;
    askForCode($user->email)->assertSessionHas('success', RESET_CONFIRMATION);

    Mail::assertQueuedCount(3);
    $this->post('/clinic/password/code', ['code' => $codes->last()])->assertSessionDoesntHaveErrors();
});

it('sends the same code by email and on WhatsApp', function (string $typed) {
    Queue::fake([SendPasswordOtpWhatsApp::class]);
    Mail::fake();
    enableWhatsAppCodes();
    [$user] = resettableClinicUser();
    $user->update(['phone' => '98765 43210']);

    askForCode($typed)->assertRedirect('/clinic/password/code');

    $code = emailedCode();
    Queue::assertPushed(SendPasswordOtpWhatsApp::class, fn ($job) => $job->phone === '919876543210' && $job->code === $code);
})->with(['typed the email' => 'staff@clinic.test', 'typed the mobile' => '+91 9876543210']);

it('sends nothing when two accounts share a mobile number', function () {
    Queue::fake();
    enableWhatsAppCodes();
    [$user, $clinic] = resettableClinicUser();
    $user->update(['phone' => '9876543210']);
    $other = User::factory()->create(['user_type' => UserType::ClinicUser, 'phone' => '9876543210']);
    ClinicMembership::factory()->create(['clinic_id' => $clinic->id, 'user_id' => $other->id, 'status' => ClinicMembershipStatus::Active]);

    askForCode('9876543210');

    Queue::assertNotPushed(SendPasswordOtpWhatsApp::class);
});

it('sends by email alone until WhatsApp is set up', function () {
    Queue::fake([SendPasswordOtpWhatsApp::class]);
    Mail::fake();
    [$user] = resettableClinicUser();
    $user->update(['phone' => '9876543210']);

    askForCode($user->email);

    Mail::assertQueuedCount(1);
    Queue::assertNotPushed(SendPasswordOtpWhatsApp::class);
});

it('resets the password from a valid link and sends the user to sign in', function () {
    [$user] = resettableClinicUser(['slug' => 'done-dental']);
    $token = issueResetToken($user);

    $this->get("/clinic/password/reset/{$token}?clinic=done-dental")
        ->assertInertia(fn ($page) => $page
            ->component('Clinic/Auth/SetupPassword', true)
            ->where('status', 'valid')
            ->where('mode', 'reset')
            ->where('email', $user->email)
        );

    $this->post("/clinic/password/reset/{$token}?clinic=done-dental", [
        'password' => 'BrandNewPassword123!',
        'password_confirmation' => 'BrandNewPassword123!',
    ])->assertRedirect('/clinic/login?clinic=done-dental');

    $this->assertGuest();
    expect(Hash::check('BrandNewPassword123!', $user->fresh()->password))->toBeTrue();
});

it('does not accept a reset link twice', function () {
    [$user] = resettableClinicUser();
    $token = issueResetToken($user);
    $payload = ['password' => 'BrandNewPassword123!', 'password_confirmation' => 'BrandNewPassword123!'];

    $this->post("/clinic/password/reset/{$token}", $payload);

    $this->post("/clinic/password/reset/{$token}", ['password' => 'Another123456!', 'password_confirmation' => 'Another123456!'])
        ->assertInertia(fn ($page) => $page->where('status', 'invalid'));

    expect(Hash::check('BrandNewPassword123!', $user->fresh()->password))->toBeTrue();
});

it('does not accept a reset link after an hour', function () {
    [$user] = resettableClinicUser();
    $token = issueResetToken($user);

    $this->travel(61)->minutes();

    $this->get("/clinic/password/reset/{$token}")
        ->assertInertia(fn ($page) => $page->where('status', 'invalid')->missing('email'));
});

it('does not accept a setup link on the reset page', function () {
    [$user] = resettableClinicUser();
    $setupToken = app(ClinicPasswordTokenService::class)->issue($user, ClinicPasswordTokenPurpose::Setup);

    $this->get("/clinic/password/reset/{$setupToken}")
        ->assertInertia(fn ($page) => $page->where('status', 'invalid'));
});

it('signs out remembered sessions when the password is reset', function () {
    [$user] = resettableClinicUser();
    $user->forceFill(['remember_token' => 'old-remember-token'])->save();

    $this->post('/clinic/password/reset/'.issueResetToken($user), [
        'password' => 'BrandNewPassword123!',
        'password_confirmation' => 'BrandNewPassword123!',
    ]);

    expect($user->fresh()->remember_token)->not->toBe('old-remember-token');
});

it('escapes the user name in the reset email', function () {
    $user = User::factory()->make(['name' => "O'Reilly <script>alert('xss')</script>"]);

    $content = (new ClinicPasswordResetMailable($user, '123456'))->render();

    expect($content)
        ->toContain('&lt;script&gt;')
        ->not->toContain("<script>alert('xss')</script>");
});
