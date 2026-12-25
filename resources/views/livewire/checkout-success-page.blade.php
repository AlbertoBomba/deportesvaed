<div>
    @if ($order)
        <x-page-hero eyebrow="Gracias por elegirnos" title="¡Buen fichaje!">
            <x-slot:description><p>Hemos recibido tu pedido. Guarda la referencia para identificarlo.</p></x-slot:description>
            <div class="scoreboard lg:ml-auto lg:max-w-md">
                <p class="eyebrow text-white/75">Referencia del pedido</p>
                <p class="mt-2 text-4xl font-black break-all tabular-nums">{{ $order->reference }}</p>
                <p class="mt-3 text-sm text-white/85">Total: <strong class="text-white">{{ $order->total->formatted() }}</strong></p>
            </div>
        </x-page-hero>

        <div class="store-container grid items-start gap-6 py-8 lg:grid-cols-2 lg:py-12">
            <section class="checkout-panel space-y-5 p-6 sm:p-8">
                <h2 class="panel-title">Estado del pago</h2>
            @if (data_get($order->meta, 'payment_method') === 'stripe')
                @if (data_get($order->meta, 'stripe.payment_status') === 'paid')
                    <div class="rounded-xl border-l-4 border-green-700 bg-green-50 p-5 leading-7 text-green-900">
                        <strong class="block text-lg font-black">Pago recibido</strong>Stripe ha confirmado el pago de tu pedido.
                    </div>
                @elseif (request()->query('payment') === 'cancelled')
                    <div class="rounded-xl border-l-4 border-accent bg-orange-50 p-5 leading-7 text-orange-900">
                        <strong class="block text-lg font-black">Pago no completado</strong>Puedes volver al pago seguro de Stripe o continuar explorando la tienda.
                    </div>
                    @if ((int) data_get($order->meta, 'stripe.expires_at', 0) > now()->timestamp)
                        <a class="button-primary" href="{{ data_get($order->meta, 'stripe.checkout_url') }}">Volver al pago</a>
                    @else
                        <p class="text-sm text-muted">La sesión de pago ha caducado. Si todavía quieres este pedido, vuelve a añadir los productos al carrito.</p>
                    @endif
                @else
                    <div class="rounded-xl border-l-4 border-accent bg-orange-50 p-5 leading-7 text-orange-900">
                        <strong class="block text-lg font-black">Estamos confirmando el pago</strong>Stripe está verificando el pago. Actualiza esta página en unos instantes.
                    </div>
                @endif
            @else
                <div class="rounded-xl border-l-4 border-accent bg-orange-50 p-5 leading-7 text-orange-900"><strong class="block text-lg font-black">Pago pendiente</strong>El pago se realiza fuera de la web. No se ha realizado ningún cargo online.</div>
            @endif
                <a class="button-primary" href="{{ route('search.view') }}" wire:navigate>Seguir explorando <x-store-icon /></a>
            </section>
            @if (data_get($order->meta, 'payment_method') === 'bank-transfer')
                <section class="checkout-panel p-6 sm:p-8">
                    <h2 class="panel-title">Datos para la transferencia bancaria</h2>
                    <x-bank-details class="mt-5" :iban="data_get($order->meta, 'bank_transfer.iban')" :holder="data_get($order->meta, 'bank_transfer.account_holder')" :amount="$order->total->formatted()" :concept="$order->reference" />
                    <p class="mt-4 text-sm text-muted">El pedido seguirá pendiente hasta que comprobemos la recepción del pago.</p>
                </section>
            @endif
        </div>
    @endif
</div>
