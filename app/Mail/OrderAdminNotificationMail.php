<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Lunar\Models\Order;

class OrderAdminNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Nuevo pedido web #'.$this->order->reference,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.order-admin-notification',
            with: [
                'paymentMethod' => $this->paymentMethodLabel(),
                'paymentStatus' => $this->paymentStatusLabel(),
                'destination' => $this->order->shippingAddress ?? $this->order->billingAddress,
            ],
        );
    }

    private function paymentMethodLabel(): string
    {
        return match (data_get($this->order->meta, 'payment_method')) {
            'bank-transfer' => 'Transferencia bancaria',
            'stripe' => 'Tarjeta (Stripe)',
            default => 'No especificado',
        };
    }

    private function paymentStatusLabel(): string
    {
        if ($this->order->transactions->contains(
            fn ($transaction): bool => $transaction->type === 'capture' && $transaction->success,
        )) {
            return 'Pago recibido';
        }

        return match ($this->order->status) {
            'payment-offline' => 'Pendiente de transferencia bancaria',
            'awaiting-payment' => 'Pendiente de confirmación de Stripe',
            'payment-received' => 'Pago recibido',
            'payment-review' => 'Pago recibido; pedido pendiente de revisión',
            'dispatched' => 'Pago recibido; pedido enviado',
            default => 'Estado actual del pedido: '.$this->order->status,
        };
    }
}
