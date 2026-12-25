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
 * A one-time link to choose a new password, sent to the person's own email
 * when a clinic manager asks for it. The manager never sees the link.
 */
class StaffPasswordResetLinkMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public User $user, public string $resetUrl, public string $clinicName, public string $requestedBy)
    {
        // The link opens the account: encrypted in the queue payload, sent ahead of routine work.
        $this->afterCommit();
        $this->onQueue(config('queue.queues.critical'));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Choose a new password for {$this->clinicName}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.clinic.staff-password-reset-link');
    }
}
