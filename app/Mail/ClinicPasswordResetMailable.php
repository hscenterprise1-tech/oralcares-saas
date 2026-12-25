<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The 6-digit code a clinic user asked for from "Forgot your password?".
 */
class ClinicPasswordResetMailable extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public User $user, public string $code)
    {
        // The code opens the account: encrypted in the queue payload (and in
        // `failed_jobs`), sent ahead of routine work.
        $this->onQueue(config('queue.queues.critical'));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your clinic portal password code',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.clinic.password-reset',
        );
    }
}
