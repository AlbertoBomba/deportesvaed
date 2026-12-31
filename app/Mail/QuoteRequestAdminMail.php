<?php

namespace App\Mail;

use App\Models\DesignQuote;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class QuoteRequestAdminMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public DesignQuote $quote) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Nueva solicitud de presupuesto #'.$this->quote->id,
            replyTo: [new Address($this->quote->email, $this->quote->name)],
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            markdown: 'mail.quote-request-admin',
        );
    }
}
