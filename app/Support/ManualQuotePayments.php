<?php

namespace App\Support;

use App\Models\DesignQuote;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lunar\Models\Currency;
use Lunar\Models\Order;
use RuntimeException;
use UnexpectedValueException;

class ManualQuotePayments
{
    public function issue(DesignQuote $quote): DesignQuote
    {
        app(DesignQuotes::class)->authorizeStaff();

        return DB::transaction(function () use ($quote): DesignQuote {
            $quote = DesignQuote::query()->lockForUpdate()->findOrFail($quote->id);
            if ($quote->origin !== 'manual' || $quote->status !== 'draft' || ! $quote->total_amount) {
                throw ValidationException::withMessages(['quotation' => 'Este borrador ya no se puede enviar.']);
            }
            $quote->update([
                'status' => 'quoted',
                'revision' => $quote->revision + 1,
                'offered_at' => now(),
                'emailed_at' => null,
            ]);
            app(OrderConfirmationEmails::class)->recordQuoteUpdate($quote);

            return $quote;
        });
    }

    public function accept(DesignQuote $quote, array $address, int $revision, string $method, array $participants = [], ?int $days = null): void
    {
        if (! in_array($method, ['bank-transfer', 'stripe', 'shared'], true)) {
            throw ValidationException::withMessages(['payment_method' => 'Selecciona una forma de pago.']);
        }
        if ($method !== 'bank-transfer' && ! app(StripeCheckout::class)->isConfigured()) {
            throw ValidationException::withMessages(['payment_method' => 'El pago con tarjeta no está disponible.']);
        }
        if ($method !== 'bank-transfer') {
            if (! filter_var(config('services.quote_alert_email'), FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['payment_method' => 'Los avisos de pago no están configurados. Contacta con la tienda.']);
            }
        }
        if ($method === 'shared') {
            if (count($participants) < 2 || count($participants) > 100 || ! $days || $days < 1 || $days > 365) {
                throw ValidationException::withMessages(['participants' => 'Indica entre 2 y 100 participantes y un plazo de 1 a 365 días.']);
            }
            foreach ($participants as $participant) {
                if (! is_string($participant) || trim($participant) === '' || mb_strlen($participant) > 255) {
                    throw ValidationException::withMessages(['participants' => 'Introduce un nombre válido para cada participante.']);
                }
            }
        }

        DB::transaction(function () use ($quote, $address, $revision, $method, $participants, $days): void {
            $quote = DesignQuote::query()->lockForUpdate()->findOrFail($quote->id);
            if ($quote->revision === $revision
                && in_array($quote->status, ['collecting', 'accepted'], true)) {
                if (($quote->payment_method ?? 'bank-transfer') !== $method) {
                    throw ValidationException::withMessages(['payment_method' => 'Este presupuesto ya fue aceptado con otra forma de pago.']);
                }

                return;
            }
            if ($quote->status !== 'quoted' || $quote->revision !== $revision) {
                throw ValidationException::withMessages(['accept' => 'El presupuesto ha cambiado o ya no está disponible. Recarga la página.']);
            }
            $currency = Currency::query()->where('code', 'EUR')->first();
            if (! $currency || (int) $currency->factor !== 100 || $quote->vat_basis_points === null
                || ! $quote->total_amount || ! $this->totalMatchesItems($quote)) {
                throw ValidationException::withMessages(['accept' => 'Los importes o la moneda del presupuesto requieren revisión.']);
            }
            $names = $method === 'shared' ? $participants : [$quote->name];
            $count = count($names);
            $base = intdiv($quote->total_amount, $count);
            if ($method !== 'bank-transfer' && $base < 50) {
                throw ValidationException::withMessages(['participants' => 'Cada pago con tarjeta debe ser de al menos 0,50 €.']);
            }
            if ($method !== 'bank-transfer' && $base + ($quote->total_amount % $count > 0 ? 1 : 0) > 99999999) {
                throw ValidationException::withMessages(['participants' => 'El importe de cada pago con tarjeta supera el límite permitido.']);
            }
            if ($method !== 'bank-transfer') {
                $this->orders($quote)->availableVariants($quote);
            }
            $quote->update([
                'payment_method' => $method,
                'payment_address' => $address,
                'payment_deadline' => $method === 'shared' ? now()->addDays($days) : null,
                'accepted_at' => now(),
                'status' => $method === 'bank-transfer' ? 'accepted' : 'collecting',
            ]);
            if ($method === 'bank-transfer') {
                $this->createOrder($quote, $address, $method);
            }
            if ($method !== 'bank-transfer') {
                foreach ($names as $index => $name) {
                    DB::table('manual_quote_shares')->insert([
                        'design_quote_id' => $quote->id,
                        'participant' => trim($name),
                        'amount' => $base + ($index < $quote->total_amount % $count ? 1 : 0),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    private function orders(DesignQuote $quote): DesignQuotes|ManualQuoteOrders
    {
        return $quote->origin === 'manual' ? app(ManualQuoteOrders::class) : app(DesignQuotes::class);
    }

    /**
     * @param  array<string, mixed>  $address
     */
    private function createOrder(DesignQuote $quote, array $address, string $method): Order
    {
        return $quote->origin === 'manual'
            ? app(ManualQuoteOrders::class)->create($quote, $address, $method)
            : app(DesignQuotes::class)->createOrder($quote, $address, $method);
    }

    private function totalMatchesItems(DesignQuote $quote): bool
    {
        if ($quote->origin !== 'manual') {
            return true;
        }
        $net = collect($quote->garments)->sum(fn (array $item): int => $item['unit_price'] * $item['quantity']) + $quote->shipping_amount;

        return $net + intdiv($net * $quote->vat_basis_points + 5000, 10000) === $quote->total_amount;
    }

    public function statusUrl(DesignQuote $quote, bool $showParticipants = false): string
    {
        return URL::signedRoute('design-quotes.payment-status', [
            'quotation' => $quote->id,
            ...($showParticipants ? ['participants' => 1] : []),
        ]);
    }

    public function shareUrl(DesignQuote $quote, int $shareId, bool $showParticipants = false): string
    {
        return URL::signedRoute('design-quotes.pay-share', [
            'quotation' => $quote->id,
            'share' => $shareId,
            ...($showParticipants ? ['participants' => 1] : []),
        ]);
    }

    public function startPayment(DesignQuote $quote, int $shareId, bool $showParticipants = false): string
    {
        if (! app(StripeCheckout::class)->isConfigured()
            || ! filter_var(config('services.quote_alert_email'), FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['payment' => 'El pago con tarjeta no está disponible.']);
        }

        $attempt = DB::transaction(function () use ($quote, $shareId): object {
            $quote = DesignQuote::query()->lockForUpdate()->findOrFail($quote->id);
            $share = DB::table('manual_quote_shares')->where('design_quote_id', $quote->id)->where('id', $shareId)->lockForUpdate()->first();
            if (! $share || $quote->status !== 'collecting' || $share->paid_at) {
                throw ValidationException::withMessages(['payment' => 'Este pago ya no está disponible.']);
            }
            if ($quote->payment_deadline && $quote->payment_deadline->lte(now()->addMinutes(31))) {
                throw ValidationException::withMessages(['payment' => 'No queda tiempo suficiente para iniciar el pago. Contacta con la tienda.']);
            }

            $attempt = DB::table('manual_quote_payment_attempts')
                ->where('manual_quote_share_id', $share->id)->orderByDesc('id')->lockForUpdate()->first();
            if ($attempt && in_array($attempt->status, ['creating', 'open'], true)) {
                if (Carbon::parse($attempt->expires_at)->lte(now()->addMinutes(31)) && ! $attempt->stripe_session_id) {
                    throw ValidationException::withMessages(['payment' => 'El intento anterior requiere revisión. Contacta con la tienda.']);
                }
                if ($attempt->stripe_session_id && Carbon::parse($attempt->expires_at)->lte(now())) {
                    if (! $this->resolveExpiredAttempt($attempt)) {
                        throw ValidationException::withMessages(['payment' => 'La sesión anterior aún no está resuelta. Contacta con la tienda.']);
                    }
                    $attempt->status = 'expired';
                } else {
                    return $attempt;
                }
            }
            if ($attempt && $attempt->status !== 'expired') {
                throw ValidationException::withMessages(['payment' => 'El pago anterior requiere revisión. Contacta con la tienda.']);
            }

            $expiry = now()->addHours(23);
            if ($quote->payment_deadline && $quote->payment_deadline->lt($expiry)) {
                $expiry = $quote->payment_deadline->copy();
            }
            $id = DB::table('manual_quote_payment_attempts')->insertGetId([
                'manual_quote_share_id' => $share->id,
                'request_key' => (string) Str::uuid(),
                'expires_at' => $expiry,
                'status' => 'creating',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return DB::table('manual_quote_payment_attempts')->find($id);
        });

        if ($attempt->stripe_url && $attempt->status === 'open') {
            return $attempt->stripe_url;
        }
        $share = DB::table('manual_quote_shares')->where('id', $shareId)->first();
        $url = $this->statusUrl($quote, $showParticipants);
        $session = Http::asForm()
            ->withBasicAuth((string) config('services.stripe.secret'), '')
            ->withHeaders(['Idempotency-Key' => 'manual-quote-'.$attempt->request_key, 'Stripe-Version' => '2026-12-16.endive'])
            ->connectTimeout(5)->timeout(15)
            ->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'payment',
                'allowed_payment_method_types' => ['card'],
                'success_url' => $url,
                'cancel_url' => $url,
                'expires_at' => Carbon::parse($attempt->expires_at)->timestamp,
                'line_items' => [[
                    'price_data' => [
                        'currency' => 'eur',
                        'unit_amount' => (int) $share->amount,
                        'product_data' => ['name' => 'Presupuesto #'.$quote->id],
                    ],
                    'quantity' => 1,
                ]],
                'metadata' => [
                    'manual_quote_share_id' => (string) $share->id,
                    'manual_quote_attempt_key' => $attempt->request_key,
                ],
            ])->throw()->json();
        if (! is_array($session) || ! is_string($session['id'] ?? null)
            || ! is_string($session['url'] ?? null) || ! is_int($session['expires_at'] ?? null)
            || $session['expires_at'] !== Carbon::parse($attempt->expires_at)->timestamp) {
            throw new UnexpectedValueException('Stripe returned an invalid manual quote checkout session.');
        }
        DB::transaction(function () use ($attempt, $session): void {
            $current = DB::table('manual_quote_payment_attempts')->where('id', $attempt->id)->lockForUpdate()->first();
            if ($current->stripe_session_id && $current->stripe_session_id !== $session['id']) {
                throw new UnexpectedValueException('Stripe session does not match the recorded payment attempt.');
            }
            DB::table('manual_quote_payment_attempts')->where('id', $attempt->id)->update([
                'stripe_session_id' => $session['id'],
                'stripe_url' => $session['url'],
                'status' => $current->status === 'creating' ? 'open' : $current->status,
                'updated_at' => now(),
            ]);
        });

        return $session['url'];
    }

    public function receiveStripe(array $session, mixed $eventId): bool
    {
        $shareId = filter_var(data_get($session, 'metadata.manual_quote_share_id'), FILTER_VALIDATE_INT);
        $key = data_get($session, 'metadata.manual_quote_attempt_key');
        if (! is_int($shareId) || ! is_string($key)) {
            return false;
        }
        $shareQuoteId = DB::table('manual_quote_shares')->where('id', $shareId)->value('design_quote_id');
        if (! $shareQuoteId) {
            return false;
        }

        return DB::transaction(function () use ($session, $eventId, $shareId, $key, $shareQuoteId): bool {
            $quote = DesignQuote::query()->lockForUpdate()->find($shareQuoteId);
            $share = DB::table('manual_quote_shares')->where('id', $shareId)->lockForUpdate()->first();
            $attempt = DB::table('manual_quote_payment_attempts')->where('manual_quote_share_id', $shareId)
                ->where('request_key', $key)->lockForUpdate()->first();
            if (! $quote || ! $share || ! $attempt || (int) $share->amount !== $session['amount_total']
                || strtolower($session['currency']) !== 'eur'
                || ($attempt->stripe_session_id !== null && $attempt->stripe_session_id !== $session['id'])
                || ($attempt->stripe_payment_intent !== null && $attempt->stripe_payment_intent !== $session['payment_intent'])) {
                return false;
            }
            if ($attempt->status === 'paid') {
                return true;
            }
            DB::table('manual_quote_payment_attempts')->where('id', $attempt->id)->update([
                'stripe_session_id' => $session['id'],
                'stripe_payment_intent' => $session['payment_intent'],
                'stripe_event_id' => is_string($eventId) ? $eventId : null,
                'status' => 'paid',
                'updated_at' => now(),
            ]);
            if ($share->paid_at) {
                $this->review($quote, 'Se ha recibido más de un pago para una misma participación.');
            } else {
                DB::table('manual_quote_shares')->where('id', $share->id)->update([
                    'paid_at' => now(), 'paid_method' => 'stripe', 'updated_at' => now(),
                ]);
                if ($quote->payment_deadline && $quote->payment_deadline->lte(now())) {
                    $this->review($quote, 'Se ha recibido una confirmación de pago después del plazo.');
                }
            }
            $this->finishIfPaid($quote);

            return true;
        });
    }

    public function markManual(DesignQuote $quote, int $shareId): void
    {
        app(DesignQuotes::class)->authorizeStaff();
        DB::transaction(function () use ($quote, $shareId): void {
            $quote = DesignQuote::query()->lockForUpdate()->findOrFail($quote->id);
            $share = DB::table('manual_quote_shares')->where('design_quote_id', $quote->id)->where('id', $shareId)->lockForUpdate()->first();
            if (! $share || $quote->payment_method !== 'shared' || $quote->status !== 'collecting' || $share->paid_at
                || ($quote->payment_deadline && $quote->payment_deadline->lte(now()))) {
                throw ValidationException::withMessages(['share' => 'Esta participación no se puede marcar como pagada.']);
            }
            $attempts = DB::table('manual_quote_payment_attempts')->where('manual_quote_share_id', $shareId)
                ->whereIn('status', ['creating', 'open', 'paid'])->lockForUpdate()->get();
            foreach ($attempts as $attempt) {
                if (! $this->resolveExpiredAttempt($attempt)) {
                    throw ValidationException::withMessages(['share' => 'Existe un intento de Stripe sin resolver. No marques este pago manualmente.']);
                }
            }
            DB::table('manual_quote_shares')->where('id', $shareId)->update([
                'paid_at' => now(), 'paid_method' => 'manual', 'updated_at' => now(),
            ]);
            $this->finishIfPaid($quote);
        });
    }

    public function checkReviews(): void
    {
        $this->reconcileExpiredSessions();
        $unresolvedQuoteIds = DB::table('manual_quote_payment_attempts')
            ->join('manual_quote_shares', 'manual_quote_shares.id', '=', 'manual_quote_payment_attempts.manual_quote_share_id')
            ->where('manual_quote_payment_attempts.status', 'creating')
            ->where('manual_quote_payment_attempts.expires_at', '<=', now()->addMinutes(31))
            ->select('manual_quote_shares.design_quote_id');
        DesignQuote::query()->where('status', 'collecting')
            ->whereIn('id', $unresolvedQuoteIds)->orderBy('id')->chunkById(100, function ($quotes): void {
                foreach ($quotes as $quote) {
                    DB::transaction(function () use ($quote): void {
                        $quote = DesignQuote::query()->lockForUpdate()->findOrFail($quote->id);
                        $unresolved = DB::table('manual_quote_payment_attempts')
                            ->join('manual_quote_shares', 'manual_quote_shares.id', '=', 'manual_quote_payment_attempts.manual_quote_share_id')
                            ->where('manual_quote_shares.design_quote_id', $quote->id)
                            ->where('manual_quote_payment_attempts.status', 'creating')
                            ->where('manual_quote_payment_attempts.expires_at', '<=', now()->addMinutes(31))->exists();
                        if ($quote->status === 'collecting' && $unresolved) {
                            $this->review($quote, 'Hay una sesión de Stripe cuyo resultado no se ha podido confirmar.');
                        }
                    });
                }
            });
        DesignQuote::query()->where('status', 'collecting')
            ->whereNotNull('payment_deadline')->where('payment_deadline', '<=', now())
            ->orderBy('id')->chunkById(100, function ($quotes): void {
                foreach ($quotes as $quote) {
                    DB::transaction(function () use ($quote): void {
                        $quote = DesignQuote::query()->lockForUpdate()->findOrFail($quote->id);
                        if ($quote->status === 'collecting' && $quote->payment_deadline?->lte(now())) {
                            $this->review($quote, 'Ha vencido el plazo sin confirmar todos los pagos.');
                        }
                    });
                }
            });
        DesignQuote::query()->where('status', 'payment_review')
            ->whereNull('payment_review_notified_at')->orderBy('id')->chunkById(100, function ($quotes): void {
                foreach ($quotes as $quote) {
                    app(OrderConfirmationEmails::class)->recordQuoteReview($quote);
                }
            });
    }

    private function finishIfPaid(DesignQuote $quote): void
    {
        $order = $quote->order_id ? Order::query()->lockForUpdate()->findOrFail($quote->order_id) : null;
        if ($order) {
            app(ManualQuoteOrders::class)->recordPayments($quote, $order);
        }
        if (DB::table('manual_quote_shares')->where('design_quote_id', $quote->id)->whereNull('paid_at')->exists()) {
            return;
        }
        if ($quote->status === 'payment_review') {
            $order
                ? app(OrderConfirmationEmails::class)->recordOrder($order, 'payment')
                : app(OrderConfirmationEmails::class)->recordQuotePayment($quote);

            return;
        }
        try {
            $order ??= DB::transaction(
                fn (): Order => $this->createOrder($quote, $quote->payment_address, $quote->payment_method)
            );
        } catch (ValidationException $exception) {
            $this->review($quote, 'Los pagos están completos, pero no se ha podido crear el pedido: '.implode(' ', $exception->errors()['accept'] ?? []));
            app(OrderConfirmationEmails::class)->recordQuotePayment($quote);

            return;
        }
        app(ManualQuoteOrders::class)->recordPayments($quote, $order);
        if ($quote->payment_method === 'stripe' && $order->status === 'awaiting-payment') {
            try {
                $this->orders($quote)->availableVariants($quote);
            } catch (ValidationException $exception) {
                $order->update(['status' => 'payment-review']);
                $this->review($quote, 'Se ha recibido el pago, pero el pedido no tiene existencias suficientes o los productos han cambiado.');
                app(OrderConfirmationEmails::class)->recordOrder($order, 'payment');

                return;
            }
        }
        $order->update([
            'status' => $order->status === 'awaiting-payment' ? 'payment-received' : $order->status,
            'placed_at' => $order->placed_at ?? now(),
        ]);
        app(OrderConfirmationEmails::class)->recordOrder($order, 'payment');
        $quote->update(['status' => 'accepted']);
    }

    private function review(DesignQuote $quote, string $reason): void
    {
        $quote->update([
            'status' => 'payment_review',
            'payment_review_reason' => $reason,
            'payment_review_notified_at' => null,
        ]);
        app(OrderConfirmationEmails::class)->recordQuoteReview($quote);
    }

    private function resolveExpiredAttempt(object $attempt): bool
    {
        if ($attempt->status !== 'open' || ! $attempt->stripe_session_id || Carbon::parse($attempt->expires_at)->isFuture()) {
            return false;
        }
        try {
            $session = Http::withBasicAuth((string) config('services.stripe.secret'), '')
                ->withHeaders(['Stripe-Version' => '2026-12-16.endive'])
                ->connectTimeout(5)->timeout(15)
                ->get('https://api.stripe.com/v1/checkout/sessions/'.$attempt->stripe_session_id)
                ->throw()->json();
        } catch (ConnectionException|RequestException $exception) {
            report($exception);
            throw ValidationException::withMessages(['payment' => 'No se ha podido comprobar el intento anterior de Stripe.']);
        }
        if (! is_array($session) || ($session['id'] ?? null) !== $attempt->stripe_session_id
            || ($session['status'] ?? null) !== 'expired' || ($session['payment_status'] ?? null) !== 'unpaid'
            || ($session['livemode'] ?? null) !== ! (bool) config('services.stripe.test_mode', true)) {
            return false;
        }
        DB::table('manual_quote_payment_attempts')->where('id', $attempt->id)->update([
            'status' => 'expired', 'updated_at' => now(),
        ]);

        return true;
    }

    private function reconcileExpiredSessions(): void
    {
        $attempts = DB::table('manual_quote_payment_attempts')->where('status', 'open')
            ->whereNotNull('stripe_session_id')->where('expires_at', '<=', now())
            ->orderBy('last_checked_at')->orderBy('id')->limit(20)->get();
        foreach ($attempts as $attempt) {
            DB::table('manual_quote_payment_attempts')->where('id', $attempt->id)->where('status', 'open')
                ->update(['last_checked_at' => now()]);
            try {
                $session = Http::withBasicAuth((string) config('services.stripe.secret'), '')
                    ->withHeaders(['Stripe-Version' => '2026-12-16.endive'])
                    ->connectTimeout(5)->timeout(15)
                    ->get('https://api.stripe.com/v1/checkout/sessions/'.$attempt->stripe_session_id)
                    ->throw()->json();
            } catch (ConnectionException|RequestException $exception) {
                report($exception);

                continue;
            }
            if (! is_array($session) || ($session['id'] ?? null) !== $attempt->stripe_session_id
                || ($session['livemode'] ?? null) !== ! (bool) config('services.stripe.test_mode', true)) {
                report(new RuntimeException('Stripe returned a mismatched quote payment session.'));

                continue;
            }
            if (($session['status'] ?? null) === 'expired' && ($session['payment_status'] ?? null) === 'unpaid') {
                DB::table('manual_quote_payment_attempts')->where('id', $attempt->id)->where('status', 'open')
                    ->update(['status' => 'expired', 'updated_at' => now()]);

                continue;
            }
            if (($session['status'] ?? null) !== 'complete' || ($session['payment_status'] ?? null) !== 'paid') {
                continue;
            }
            if (($session['object'] ?? null) !== 'checkout.session' || ($session['mode'] ?? null) !== 'payment'
                || ! is_int($session['amount_total'] ?? null) || ! is_string($session['currency'] ?? null)
                || ! is_string($session['payment_intent'] ?? null)
                || ! $this->receiveStripe($session, null)) {
                report(new RuntimeException('Stripe returned an invalid completed quote payment session.'));
            }
        }
    }
}
