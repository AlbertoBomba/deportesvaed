<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use JsonException;
use Lunar\Models\Order;
use RuntimeException;

class StripeCheckout
{
    private const WEBHOOK_TOLERANCE_SECONDS = 300;

    public function isConfigured(): bool
    {
        $secret = (string) config('services.stripe.secret');
        $webhookSecret = (string) config('services.stripe.webhook_secret');
        $keyPrefix = config('services.stripe.test_mode', true) ? 'sk_test_' : 'sk_live_';

        return str_starts_with($secret, $keyPrefix)
            && str_starts_with($webhookSecret, 'whsec_');
    }

    /**
     * @return array{id: string, url: string, expires_at: int}
     */
    public function createSession(Order $order): array
    {
        $secret = (string) config('services.stripe.secret');
        $amount = (int) $order->getRawOriginal('total');

        if ($secret === '') {
            throw new RuntimeException('Stripe is not configured.');
        }

        if ($amount < 1) {
            throw new InvalidArgumentException('Stripe Checkout requires a positive order total.');
        }

        $response = Http::asForm()
            ->withBasicAuth($secret, '')
            ->withHeaders([
                'Idempotency-Key' => "lunar-order-{$order->id}",
                'Stripe-Version' => '2026-12-16.endive',
            ])
            ->timeout(15)
            ->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'payment',
                'allowed_payment_method_types' => ['card'],
                'success_url' => route('checkout-success.view').'?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => route('checkout-success.view', ['payment' => 'cancelled']),
                'client_reference_id' => (string) $order->id,
                'customer_email' => $order->billingAddress?->contact_email,
                'line_items' => [[
                    'price_data' => [
                        'currency' => strtolower($order->currency_code),
                        'unit_amount' => $amount,
                        'product_data' => [
                            'name' => "Pedido {$order->reference}",
                        ],
                    ],
                    'quantity' => 1,
                ]],
                'metadata' => [
                    'order_id' => (string) $order->id,
                ],
            ]);

        $response->throw();
        $session = $response->json();

        if (
            ! is_array($session)
            || ! is_string($session['id'] ?? null)
            || ! is_string($session['url'] ?? null)
            || ! is_int($session['expires_at'] ?? null)
        ) {
            throw new RuntimeException('Stripe returned an invalid Checkout Session.');
        }

        return [
            'id' => $session['id'],
            'url' => $session['url'],
            'expires_at' => $session['expires_at'],
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     * @throws JsonException
     */
    public function verifyWebhook(string $payload, ?string $signatureHeader): array
    {
        $secret = (string) config('services.stripe.webhook_secret');

        if ($secret === '') {
            throw new RuntimeException('Stripe webhook signing secret is not configured.');
        }

        if (! $signatureHeader) {
            throw new InvalidArgumentException('Missing Stripe signature.');
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $signatureHeader) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            }

            if ($key === 'v1' && preg_match('/^[a-f0-9]{64}$/i', $value) === 1) {
                $signatures[] = $value;
            }
        }

        if (
            $timestamp === null
            || abs(now()->timestamp - $timestamp) > self::WEBHOOK_TOLERANCE_SECONDS
            || $signatures === []
        ) {
            throw new InvalidArgumentException('Invalid Stripe signature.');
        }

        $expectedSignature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);
        $signatureIsValid = collect($signatures)
            ->contains(fn (string $signature): bool => hash_equals($expectedSignature, $signature));

        if (! $signatureIsValid) {
            throw new InvalidArgumentException('Invalid Stripe signature.');
        }

        $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($event)) {
            throw new InvalidArgumentException('Invalid Stripe event payload.');
        }

        return $event;
    }
}
