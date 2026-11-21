<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ClinicContactMessage extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $visitorName,
        public readonly string $visitorEmail,
        public readonly ?string $visitorPhone,
        public readonly string $visitorMessage,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('New message from the clinic website'),
            replyTo: [new Address($this->visitorEmail, $this->visitorName)],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.clinic-contact-message');
    }
}
