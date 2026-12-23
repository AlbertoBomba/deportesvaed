<section class="store-container py-16 sm:py-24">
    @if ($order)
        <div class="mx-auto max-w-2xl rounded-3xl border border-ink/10 bg-white px-6 py-12 text-center sm:px-12">
            <span class="mx-auto flex size-16 items-center justify-center rounded-full bg-[#e6e8df] text-ink"><x-store-icon name="check" class="size-8" /></span>
            <p class="eyebrow mt-7 text-accent">Gracias por elegirnos</p>
            <h1 class="display-title mt-4 text-4xl sm:text-6xl">¡Buen fichaje!</h1>
            <p class="mt-6 text-sm leading-7 text-muted">Hemos recibido tu pedido. Guarda esta referencia para identificarlo:</p>
            <p class="mt-5 rounded-xl bg-paper px-5 py-4 text-2xl font-bold tracking-wider">{{ $order->reference }}</p>
            @if (data_get($order->meta, 'payment_method') === 'stripe')
                @if (data_get($order->meta, 'stripe.payment_status') === 'paid')
                    <div class="mt-6 rounded-xl border border-green-200 bg-green-50 p-4 text-sm leading-6 text-green-900">
                        <strong class="block">Pago recibido</strong>Stripe ha confirmado el pago de tu pedido.
                    </div>
                @elseif (request()->query('payment') === 'cancelled')
                    <div class="mt-6 rounded-xl border border-orange-200 bg-orange-50 p-4 text-sm leading-6 text-orange-900">
                        <strong class="block">Pago no completado</strong>Puedes volver al pago seguro de Stripe o continuar explorando la tienda.
                    </div>
                    @if ((int) data_get($order->meta, 'stripe.expires_at', 0) > now()->timestamp)
                        <a class="button-primary mt-5" href="{{ data_get($order->meta, 'stripe.checkout_url') }}">Volver al pago</a>
                    @else
                        <p class="mt-5 text-sm text-muted">La sesión de pago ha caducado. Si todavía quieres este pedido, vuelve a añadir los productos al carrito.</p>
                    @endif
                @else
                    <div class="mt-6 rounded-xl border border-orange-200 bg-orange-50 p-4 text-sm leading-6 text-orange-900">
                        <strong class="block">Estamos confirmando el pago</strong>Stripe está verificando el pago. Actualiza esta página en unos instantes.
                    </div>
                @endif
            @else
                <div class="mt-6 rounded-xl border border-orange-200 bg-orange-50 p-4 text-sm leading-6 text-orange-900"><strong class="block">Pago pendiente</strong>El pago se realiza fuera de la web. No se ha realizado ningún cargo online.</div>
            @endif
            @if (data_get($order->meta, 'payment_method') === 'bank-transfer')
                <div class="mt-6 rounded-xl border border-ink/10 p-4 text-left text-sm leading-7">
                    <h2 class="font-bold">Datos para la transferencia bancaria</h2>
                    <p>Titular: {{ data_get($order->meta, 'bank_transfer.account_holder') }}</p>
                    <p>IBAN: {{ data_get($order->meta, 'bank_transfer.iban') }}</p>
                    <p>Importe: {{ $order->total->formatted() }}</p>
                    <p>Concepto: {{ $order->reference }}</p>
                    <p>El pedido seguirá pendiente hasta que comprobemos la recepción del pago.</p>
                </div>
            @endif
            <a class="button-primary mt-8" href="{{ route('search.view') }}" wire:navigate>Seguir explorando <x-store-icon /></a>
        </div>
    @endif
</section>
