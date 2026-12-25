<?php

namespace App\Services\Provisioning;

use App\ClinicPasswordTokenPurpose;
use App\Mail\PasswordSetupMailable;
use App\Models\Clinic;
use App\Models\ClinicPasswordToken;
use App\Models\Lead;
use App\Models\LoginHistory;
use App\Models\User;
use App\Services\Auth\ClinicPasswordTokenService;
use App\Services\CRM\DealConversationService;
use App\Services\Onboarding\OwnerInvitationService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Hand the tenant over to the customer.
 *
 * The boundary this class exists to hold: **CRM creates exactly one identity —
 * the initial admin — and no others.** Every subsequent user of that clinic is
 * created by the customer, from inside their own administration.
 *
 * Handover carries no password. One single-use setup link is issued and sent
 * over email and WhatsApp; the customer chooses their own credential. WhatsApp
 * alone was not enough: a clinic that has never written to us is outside Meta's
 * 24-hour window, so a free-text message does not reach them.
 *
 * A salesperson may also copy the link to pass it on, but only until the owner
 * has signed in once: after that it would be a way into a live clinic.
 */
class AdminHandoverService
{
    public function __construct(
        protected DealConversationService $conversation,
        protected ClinicPasswordTokenService $tokens,
    ) {}

    /**
     * Send the initial admin their setup link, on every channel that can carry it.
     *
     * Never throws. A handover that fails is a thing the salesperson needs to
     * see and retry, not a reason to roll back a tenant that was built correctly.
     *
     * @return array{delivered: bool, channel: string, reason: ?string}
     */
    public function send(Lead $lead, User $admin, Clinic $clinic): array
    {
        try {
            $link = $this->setupLink($admin);
        } catch (\Throwable $e) {
            Log::warning('Could not issue a handover link', [
                'lead_id' => $lead->id,
                'user_id' => $admin->id,
                'reason' => $e->getMessage(),
            ]);

            return ['delivered' => false, 'channel' => 'whatsapp', 'reason' => 'Could not issue a setup link.'];
        }

        $channels = array_keys(array_filter([
            'email' => $this->email($lead, $admin, $link),
            'whatsapp' => $lead->phone && $this->conversation->sendAutomated($lead, $this->message($admin, $clinic, $link), 'trial_handover'),
        ]));

        return [
            'delivered' => $channels !== [],
            'channel' => $channels === [] ? 'whatsapp' : implode(' and ', $channels),
            'reason' => $channels === [] ? 'The setup link was not sent. Copy it and pass it to the client.' : null,
        ];
    }

    /**
     * A single-use password-setup URL. Issuing one retires the earlier ones.
     */
    public function setupLink(User $admin): string
    {
        return route('clinic.password.setup', ['token' => $this->tokens->issue($admin, ClinicPasswordTokenPurpose::Setup)]);
    }

    /**
     * Whether the owner has already set a password from a link, or signed in.
     */
    public function ownerHasSignedIn(User $admin): bool
    {
        return ClinicPasswordToken::query()->where('user_id', $admin->id)->whereNotNull('used_at')->exists()
            || LoginHistory::query()->where('user_id', $admin->id)->exists();
    }

    /**
     * A "log" mailer writes the message to a file, so it does not count as sent.
     */
    protected function email(Lead $lead, User $admin, string $link): bool
    {
        if (! $admin->email || config('mail.default') === 'log') {
            return false;
        }

        try {
            Mail::to($admin->email)->send(new PasswordSetupMailable($admin, $link));

            return true;
        } catch (\Throwable $e) {
            Log::warning('Handover email not sent', ['lead_id' => $lead->id, 'reason' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * What the customer reads.
     */
    protected function message(User $admin, Clinic $clinic, string $link): string
    {
        $name = OwnerInvitationService::greetingName((string) $admin->name);

        return implode("\n\n", [
            "Hi {$name}, your {$clinic->name} workspace is ready.",
            'Set your password and sign in here: '.$link,
            'The link is valid for 48 hours. You can add your team once you are in.',
        ]);
    }
}
