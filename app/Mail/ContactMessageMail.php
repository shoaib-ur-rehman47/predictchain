<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Plain-text contact-form message to the restaurant. */
class ContactMessageMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<string, mixed> $data validated ContactRequest data */
    public function __construct(public readonly array $data) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Website contact: '.($this->data['subject'] ?? 'General question').' — '.$this->data['name'],
            replyTo: [$this->data['email']],
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.contact-message',
            with: ['data' => $this->data],
        );
    }
}
