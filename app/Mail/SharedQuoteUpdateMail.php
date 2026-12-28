<?php

namespace App\Mail;

use App\Models\DesignQuote;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SharedQuoteUpdateMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public DesignQuote $quote, public string $kind, public ?string $participant = null, public ?int $amount = null, public array $shares = []) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: match ($this->kind) {
                'admin' => 'Intervención necesaria: pago compartido #'.$this->quote->id,
                'deadline' => 'Tu pago compartido está en revisión #'.$this->quote->id,
                'completed' => 'Pedido del equipo confirmado #'.$this->quote->id,
                'partial' => 'Pedido del equipo gestionado #'.$this->quote->id,
                'payment-payer', 'payment-organizer' => 'Pago recibido · Presupuesto #'.$this->quote->id,
            },
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            markdown: 'mail.shared-quote-update',
        );
    }
}
