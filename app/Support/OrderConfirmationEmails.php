<?php

namespace App\Support;

use App\Mail\OrderAdminNotificationMail;
use App\Mail\OrderConfirmationMail;
use App\Mail\OrderStatusMail;
use App\Mail\QuoteAcceptedMail;
use App\Mail\QuotePaymentReviewMail;
use App\Mail\QuoteRequestAdminMail;
use App\Mail\SharedQuoteUpdateMail;
use App\Models\DesignQuote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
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
        DB::transaction(function () use ($quote): void {
            $this->recordQuote($quote, 'quote-request');
            $this->recordQuote($quote, 'admin-quote-request');
        });
    }

    public function recordQuotePayment(DesignQuote $quote): void
    {
        $this->recordQuote($quote, 'quote-payment');
    }

    public function recordQuoteAcceptance(DesignQuote $quote): void
    {
        $this->recordQuote($quote, 'quote-accepted');
    }

    public function recordQuoteUpdate(DesignQuote $quote): void
    {
        DB::transaction(function () use ($quote): void {
            $quote = DesignQuote::query()->lockForUpdate()->findOrFail($quote->id);
            $type = "quote-update:{$quote->revision}:{$quote->status}";
            if (DB::table('customer_confirmation_emails')
                ->where('design_quote_id', $quote->id)->where('type', 'like', $type.':%')
                ->whereNull('sent_at')->whereNull('cancelled_at')->exists()) {
                return;
            }

            $this->recordEvent($type, [
                'design_quote_id' => $quote->id,
                'payload' => json_encode(['revision' => $quote->revision, 'status' => $quote->status], JSON_THROW_ON_ERROR),
            ]);
        });
    }

    public function recordOrderStatus(Order $order, string $recipient, string $statusLabel, ?string $message): void
    {
        $this->recordEvent('order-status', [
            'order_id' => $order->id,
            'payload' => json_encode(compact('recipient', 'statusLabel', 'message'), JSON_THROW_ON_ERROR),
        ]);
    }

    public function recordQuoteReview(DesignQuote $quote): void
    {
        DB::transaction(function () use ($quote): void {
            $quote = DesignQuote::query()->lockForUpdate()->findOrFail($quote->id);
            if ($quote->payment_review_notified_at !== null
                || DB::table('customer_confirmation_emails')
                    ->where('design_quote_id', $quote->id)->where('type', 'like', 'quote-review:%')
                    ->whereNull('sent_at')->whereNull('cancelled_at')->exists()) {
                return;
            }

            $this->recordEvent('quote-review', ['design_quote_id' => $quote->id]);
        });
    }

    public function recordSharedPayment(DesignQuote $quote, object $share, ?string $payerEmail): void
    {
        $recipients = [];
        if ($payerEmail) {
            $recipients['payer'] = $payerEmail;
        } else {
            Log::warning('La participación pagada no tiene correo para su confirmación.', ['share_id' => $share->id]);
        }
        if (! $payerEmail || strcasecmp($payerEmail, $quote->email) !== 0) {
            $recipients['organizer'] = $quote->email;
        }

        foreach ($recipients as $role => $recipient) {
            DB::table('customer_confirmation_emails')->upsert([[
                'design_quote_id' => $quote->id,
                'type' => "shared-payment:{$share->id}:{$role}",
                'payload' => json_encode([
                    'recipient' => $recipient, 'participant' => $share->participant,
                    'amount' => $share->amount, 'role' => $role,
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]], ['design_quote_id', 'type'], ['design_quote_id']);
        }
    }

    public function recordSharedUpdate(DesignQuote $quote, string $kind): void
    {
        DB::transaction(function () use ($quote, $kind): void {
            $quote = DesignQuote::query()->lockForUpdate()->findOrFail($quote->id);
            if ($kind === 'deadline') {
                if ($quote->order_id !== null) {
                    return;
                }
                $this->recordQuote($quote, 'shared-deadline-admin');
            }

            $shares = DB::table('manual_quote_shares')
                ->where('design_quote_id', $quote->id)->whereNotNull('paid_at')->orderBy('id')->get();
            foreach ($shares as $share) {
                if (! $share->payer_email) {
                    continue;
                }
                DB::table('customer_confirmation_emails')->upsert([[
                    'design_quote_id' => $quote->id,
                    'type' => "shared-{$kind}:{$share->id}",
                    'payload' => json_encode(['recipient' => $share->payer_email, 'participant' => $share->participant, 'amount' => $share->amount], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]], ['design_quote_id', 'type'], ['design_quote_id']);
            }
        });
    }

    private function recordEvent(string $type, array $data): void
    {
        DB::table('customer_confirmation_emails')->insert([
            ...$data,
            'type' => $type.':'.Str::uuid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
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
                Log::warning('No se ha podido enviar un correo; se volverá a intentar.', ['confirmation_id' => $id]);
                DB::table('customer_confirmation_emails')->where('id', $id)->whereNull('sent_at')->whereNull('cancelled_at')->update([
                    'attempts' => DB::raw('attempts + 1'),
                    'next_attempt_at' => now()->addMinutes(5),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function send(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $email = DB::table('customer_confirmation_emails')->where('id', $id)->lockForUpdate()->first();
            if (! $email || $email->sent_at !== null || $email->cancelled_at !== null
                || ($email->next_attempt_at && now()->lt($email->next_attempt_at))) {
                return;
            }

            if ($email->type === 'admin-quote-request') {
                $quote = DesignQuote::query()->findOrFail($email->design_quote_id);
                $recipient = config('services.quote_notification_email');
                if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('La dirección de notificación de presupuestos no está configurada correctamente.');
                }
                app(QuoteMailDelivery::class)->ensureConfigured();
                Mail::to($recipient)->send(new QuoteRequestAdminMail($quote));
            } elseif ($email->type === 'quote-accepted') {
                $quote = DesignQuote::query()->findOrFail($email->design_quote_id);
                app(QuoteMailDelivery::class)->ensureConfigured();
                Mail::to($quote->email)->send(new QuoteAcceptedMail($quote));
            } elseif ($email->type === 'quote-request') {
                $quote = DesignQuote::query()->lockForUpdate()->findOrFail($email->design_quote_id);
                if (! in_array($quote->status, ['requested', 'reviewing'], true) || $quote->emailed_at !== null) {
                    DB::table('customer_confirmation_emails')->where('id', $id)->update([
                        'cancelled_at' => now(), 'updated_at' => now(),
                    ]);

                    return;
                }
                app(DesignQuotes::class)->sendUpdate($quote);
            } elseif (str_starts_with($email->type, 'quote-update:')) {
                $quote = DesignQuote::query()->lockForUpdate()->findOrFail($email->design_quote_id);
                $payload = json_decode($email->payload, true, flags: JSON_THROW_ON_ERROR);
                if ($quote->revision !== $payload['revision'] || $quote->status !== $payload['status']) {
                    DB::table('customer_confirmation_emails')->where('id', $id)->update([
                        'cancelled_at' => now(), 'updated_at' => now(),
                    ]);

                    return;
                }
                app(DesignQuotes::class)->sendUpdate($quote);
            } elseif (str_starts_with($email->type, 'quote-review:')) {
                $quote = DesignQuote::query()->lockForUpdate()->findOrFail($email->design_quote_id);
                $recipient = config('services.quote_alert_email');
                if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('La dirección de avisos de presupuestos no está configurada correctamente.');
                }
                app(QuoteMailDelivery::class)->ensureConfigured();
                Mail::to($recipient)->send(new QuotePaymentReviewMail($quote));
                $quote->update(['payment_review_notified_at' => now()]);
            } elseif ($email->type === 'shared-deadline-admin') {
                $quote = DesignQuote::query()->findOrFail($email->design_quote_id);
                if ($quote->order_id !== null) {
                    DB::table('customer_confirmation_emails')->where('id', $id)->update([
                        'cancelled_at' => now(), 'updated_at' => now(),
                    ]);

                    return;
                }
                $recipient = config('services.shared_payment_alert_email');
                if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('La dirección de notificación de pedidos no está configurada correctamente.');
                }
                $shares = DB::table('manual_quote_shares')->where('design_quote_id', $quote->id)->orderBy('id')->get()->all();
                app(QuoteMailDelivery::class)->ensureConfigured();
                Mail::to($recipient)->send(new SharedQuoteUpdateMail($quote, 'admin', shares: $shares));
            } elseif (str_starts_with($email->type, 'shared-payment:')) {
                $quote = DesignQuote::query()->with('order')->findOrFail($email->design_quote_id);
                $payload = json_decode($email->payload, true, flags: JSON_THROW_ON_ERROR);
                if (! filter_var($payload['recipient'], FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('La dirección de confirmación de pago no es válida.');
                }
                $shares = $payload['role'] === 'organizer' || strcasecmp($payload['recipient'], $quote->email) === 0
                    ? DB::table('manual_quote_shares')->where('design_quote_id', $quote->id)
                        ->orderBy('id')->get(['participant', 'paid_at'])->all()
                    : [];
                app(QuoteMailDelivery::class)->ensureConfigured();
                Mail::to($payload['recipient'])->send(new SharedQuoteUpdateMail(
                    $quote, 'payment-'.$payload['role'], $payload['participant'], $payload['amount'], shares: $shares,
                ));
            } elseif (str_starts_with($email->type, 'shared-deadline:') || str_starts_with($email->type, 'shared-completed:') || str_starts_with($email->type, 'shared-partial:')) {
                $quote = DesignQuote::query()->with('order')->findOrFail($email->design_quote_id);
                $payload = json_decode($email->payload, true, flags: JSON_THROW_ON_ERROR);
                $kind = explode(':', $email->type)[0];
                $kind = substr($kind, strlen('shared-'));
                if ($kind === 'deadline' && $quote->order_id !== null) {
                    DB::table('customer_confirmation_emails')->where('id', $id)->update([
                        'cancelled_at' => now(), 'updated_at' => now(),
                    ]);

                    return;
                }
                app(QuoteMailDelivery::class)->ensureConfigured();
                Mail::to($payload['recipient'])->send(new SharedQuoteUpdateMail($quote, $kind, $payload['participant'], $payload['amount']));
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

                if (str_starts_with($email->type, 'order-status:')) {
                    $payload = json_decode($email->payload, true, flags: JSON_THROW_ON_ERROR);
                    app(QuoteMailDelivery::class)->ensureConfigured();
                    Mail::to($payload['recipient'])->send(new OrderStatusMail($order, $payload['statusLabel'], $payload['message']));
                } elseif ($email->type === self::ADMIN_ORDER_TYPE) {
                    $recipient = config('services.order_notification_email');
                    if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                        throw new RuntimeException('La dirección de notificación de pedidos no está configurada correctamente.');
                    }

                    app(QuoteMailDelivery::class)->ensureConfigured();
                    Mail::to($recipient)->send(new OrderAdminNotificationMail($order));
                } else {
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
            }

            DB::table('customer_confirmation_emails')->where('id', $id)->update([
                'sent_at' => now(), 'attempts' => $email->attempts + 1, 'updated_at' => now(),
            ]);
        });
    }
}
