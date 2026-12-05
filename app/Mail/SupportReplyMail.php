<?php

namespace App\Mail;

use App\Models\CompanySupportTicket;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The support desk's answer, sent to whoever reported the ticket. */
class SupportReplyMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public CompanySupportTicket $ticket,
        public string $reply,
        public User $agent,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[{$this->ticket->reference}] {$this->ticket->subject}",
            /* An answer from the customer goes to the person who wrote to them. */
            replyTo: [new Address($this->agent->email, $this->agent->name)],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.support-reply');
    }
}
