<?php

namespace App\Support;

use App\Mail\OrderAdminNotificationMail;
use App\Mail\OrderConfirmationMail;
use App\Models\DesignQuote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Lunar\Models\Order;
use RuntimeException;
use Throwable;

class OrderConfirmationEmails
{
    private const ADMIN_ORDER_TYPE = 'admin-order';

    public function recordOrder(Order $order, string $type): void
    {
        DB::table('customer_confirmation_emails')->upsert([[
            'order_id' => $order->id,
            'type' => $type,
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['order_id', 'type'], ['order_id']);
    }

    public function recordAdminOrder(Order $order): void
    {
        $this->recordOrder($order, self::ADMIN_ORDER_TYPE);
    }

    public function recordQuoteRequest(DesignQuote $quote): void
    {
        $this->recordQuote($quote, 'quote-request');
    }

    public function recordQuotePayment(DesignQuote $quote): void
    {
        $this->recordQuote($quote, 'quote-payment');
    }

    private function recordQuote(DesignQuote $quote, string $type): void
    {
        DB::table('customer_confirmation_emails')->upsert([[
            'design_quote_id' => $quote->id,
            'type' => $type,
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['design_quote_id', 'type'], ['design_quote_id']);
    }

    public function sendQuoteRequest(DesignQuote $quote): void
    {
        $id = DB::table('customer_confirmation_emails')
            ->where('design_quote_id', $quote->id)->where('type', 'quote-request')->value('id');
        if ($id === null) {
            throw new RuntimeException("Falta la confirmación de la solicitud {$quote->id}.");
        }

        $this->send((int) $id, respectDelay: false);
    }

    public function sendPending(): void
    {
        $ids = DB::table('customer_confirmation_emails')
            ->whereNull('sent_at')->whereNull('cancelled_at')
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('id')->limit(100)->pluck('id');

        foreach ($ids as $id) {
            try {
                $this->send($id);
            } catch (Throwable $exception) {
                report($exception);
                Log::warning('No se ha podido enviar una confirmación; se volverá a intentar.', ['confirmation_id' => $id]);
                DB::table('customer_confirmation_emails')->where('id', $id)->whereNull('sent_at')->whereNull('cancelled_at')->update([
                    'attempts' => DB::raw('attempts + 1'),
                    'next_attempt_at' => now()->addMinutes(5),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function send(int $id, bool $respectDelay = true): void
    {
        DB::transaction(function () use ($id, $respectDelay): void {
            $email = DB::table('customer_confirmation_emails')->where('id', $id)->lockForUpdate()->first();
            if (! $email || $email->sent_at !== null || $email->cancelled_at !== null
                || ($respectDelay && $email->next_attempt_at && now()->lt($email->next_attempt_at))) {
                return;
            }

            if ($email->type === 'quote-request') {
                $quote = DesignQuote::query()->lockForUpdate()->findOrFail($email->design_quote_id);
                if (! in_array($quote->status, ['requested', 'reviewing'], true) || $quote->emailed_at !== null) {
                    DB::table('customer_confirmation_emails')->where('id', $id)->update([
                        'cancelled_at' => now(), 'updated_at' => now(),
                    ]);

                    return;
                }
                app(DesignQuotes::class)->sendUpdate($quote);
            } elseif ($email->type === 'quote-payment') {
                $quote = DesignQuote::query()->findOrFail($email->design_quote_id);
                app(QuoteMailDelivery::class)->ensureConfigured();
                Mail::to($quote->email)->send(new DesignQuoteMail($quote, paymentReceived: true));
            } else {
                $order = Order::query()->with([
                    'billingAddress.country',
                    'shippingAddress.country',
                    'lines',
                    'currency',
                    'transactions',
                ])->findOrFail($email->order_id);

                if ($email->type === self::ADMIN_ORDER_TYPE) {
                    $recipient = config('services.order_notification_email');
                    if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                        throw new RuntimeException('La dirección de notificación de pedidos no está configurada correctamente.');
                    }

                    app(QuoteMailDelivery::class)->ensureConfigured();
                    Mail::to($recipient)->send(new OrderAdminNotificationMail($order));

                    DB::table('customer_confirmation_emails')->where('id', $id)->update([
                        'sent_at' => now(), 'attempts' => $email->attempts + 1, 'updated_at' => now(),
                    ]);

                    return;
                }

                $recipient = $order->billingAddress?->contact_email ?: $order->shippingAddress?->contact_email;
                if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException("El pedido {$order->id} no tiene un correo de contacto válido.");
                }
                if (! in_array($email->type, ['order', 'payment'], true)) {
                    throw new RuntimeException("Tipo de confirmación no válido: {$email->type}.");
                }
                app(QuoteMailDelivery::class)->ensureConfigured();
                Mail::to($recipient)->send(new OrderConfirmationMail($order, $email->type));
            }

            DB::table('customer_confirmation_emails')->where('id', $id)->update([
                'sent_at' => now(), 'attempts' => $email->attempts + 1, 'updated_at' => now(),
            ]);
        });
    }
}
