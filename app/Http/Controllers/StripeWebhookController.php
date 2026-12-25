<?php

namespace App\Http\Controllers;

use App\Support\ManualQuotePayments;
use App\Support\OrderConfirmationEmails;
use App\Support\StripeCheckout;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;
use Lunar\Models\Order;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, StripeCheckout $stripeCheckout): Response
    {
        try {
            $event = $stripeCheckout->verifyWebhook(
                $request->getContent(),
                $request->header('Stripe-Signature'),
            );
        } catch (InvalidArgumentException|JsonException) {
            return response('Invalid Stripe webhook signature.', 400);
        }

        if (($event['type'] ?? null) !== 'checkout.session.completed') {
            return response()->noContent();
        }

        $session = data_get($event, 'data.object');
        $orderId = filter_var(data_get($session, 'metadata.order_id'), FILTER_VALIDATE_INT);
        $paymentIntent = data_get($session, 'payment_intent');

        if (
            ! is_array($session)
            || ($session['object'] ?? null) !== 'checkout.session'
            || ($session['mode'] ?? null) !== 'payment'
            || ($session['payment_status'] ?? null) !== 'paid'
            || ! is_string($session['id'] ?? null)
            || ! is_string($paymentIntent)
            || ! is_int($session['amount_total'] ?? null)
            || ! is_string($session['currency'] ?? null)
        ) {
            return response('Invalid Stripe Checkout Session.', 400);
        }

        $liveMode = $session['livemode'] ?? null;

        $testMode = (bool) config('services.stripe.test_mode', true);

        if ($liveMode !== ! $testMode) {
            return response('Stripe mode does not match the configured API key.', 400);
        }

        $eventId = $event['id'] ?? null;

        if (data_get($session, 'metadata.manual_quote_share_id') !== null) {
            if (! app(ManualQuotePayments::class)->receiveStripe($session, $eventId)) {
                return response('Stripe Checkout Session does not match a quote payment.', 400);
            }

            return response()->noContent();
        }

        if (! is_int($orderId)) {
            return response('Invalid Stripe Checkout Session.', 400);
        }

        $orderWasUpdated = DB::transaction(function () use ($orderId, $paymentIntent, $session, $eventId): bool {
            $order = Order::query()->lockForUpdate()->find($orderId);

            if (
                ! $order
                || data_get($order->meta, 'payment_method') !== 'stripe'
                || data_get($order->meta, 'stripe.checkout_session_id') !== $session['id']
                || (int) $order->getRawOriginal('total') !== $session['amount_total']
                || strtolower($order->currency_code) !== strtolower($session['currency'])
            ) {
                return false;
            }

            $order->transactions()->firstOrCreate(
                [
                    'driver' => 'stripe',
                    'reference' => $paymentIntent,
                ],
                [
                    'success' => true,
                    'type' => 'capture',
                    'amount' => $session['amount_total'],
                    'status' => 'succeeded',
                    'meta' => [
                        'checkout_session_id' => $session['id'],
                        'event_id' => $eventId,
                    ],
                ],
            );

            $meta = (array) $order->meta;
            $stripeMeta = (array) ($meta['stripe'] ?? []);
            $stripeMeta['payment_status'] = 'paid';
            $meta['stripe'] = $stripeMeta;

            $order->update([
                'status' => $order->status === 'awaiting-payment' ? 'payment-received' : $order->status,
                'placed_at' => $order->placed_at ?? now(),
                'meta' => $meta,
            ]);
            app(OrderConfirmationEmails::class)->recordOrder($order, 'payment');

            return true;
        });

        if (! $orderWasUpdated) {
            return response('Stripe Checkout Session does not match an order.', 400);
        }

        return response()->noContent();
    }
}
