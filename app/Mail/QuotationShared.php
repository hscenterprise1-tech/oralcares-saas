<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A quotation sent to the client, with a link to open and download it.
 *
 * The link is signed and expires, so it needs no login and cannot be used to
 * open anyone else's quotation.
 */
class QuotationShared extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $clientName,
        public string $quotationNumber,
        public string $url,
        public string $validUntil,
        public ?string $replyToAddress = null,
        public ?string $replyToName = null,
    ) {}

    public function envelope(): Envelope
    {
        $envelope = new Envelope(subject: "Your OralCares quotation {$this->quotationNumber}");

        if ($this->replyToAddress) {
            $envelope->replyTo = [new Address($this->replyToAddress, $this->replyToName)];
        }

        return $envelope;
    }

    public function content(): Content
    {
        return new Content(view: 'emails.quotation-shared');
    }
}
