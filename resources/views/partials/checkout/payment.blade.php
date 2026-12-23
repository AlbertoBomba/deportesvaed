@php
    $stripeKeyPrefix = config('services.stripe.test_mode', true) ? 'sk_test_' : 'sk_live_';
    $stripePaymentAvailable = str_starts_with((string) config('services.stripe.secret'), $stripeKeyPrefix)
        && str_starts_with((string) config('services.stripe.webhook_secret'), 'whsec_');
@endphp

<div class="checkout-panel">
    <div class="flex items-center h-16 px-6 border-b border-gray-100">
        <h2 class="flex items-center gap-3 text-base font-bold"><span class="flex size-8 items-center justify-center rounded-full bg-paper text-xs text-accent">{{ $step }}</span> Confirmación y pago</h2>
    </div>
    @if ($currentStep >= $step)
        <form wire:submit="checkout" class="p-6 space-y-4">
            <fieldset class="space-y-3">
                <legend class="mb-3 text-sm font-bold">Método de pago</legend>
                <label class="flex items-start gap-3 rounded-xl border border-ink/10 p-4">
                    <input type="radio" name="paymentMethod" value="bank-transfer" wire:model="paymentMethod" class="mt-1">
                    <span class="text-sm"><strong class="block">Transferencia bancaria</strong>Recibirás los datos bancarios al confirmar el pedido.</span>
                </label>
                <label @class([
                    'flex items-start gap-3 rounded-xl border border-ink/10 p-4',
                    'text-muted' => ! $stripePaymentAvailable,
                ])>
                    <input type="radio" name="paymentMethod" value="stripe" wire:model="paymentMethod"
                        @disabled(! $stripePaymentAvailable)
                        class="mt-1">
                    <span class="text-sm">
                        <strong class="block">Tarjeta bancaria</strong>
                        @if ($stripePaymentAvailable)
                            Paga de forma segura con tarjeta a través de Stripe.
                        @else
                            Configura las claves de Stripe para activar el pago con tarjeta.
                        @endif
                    </span>
                </label>
            </fieldset>
            @if ($paymentMethod === 'bank-transfer')
                <p class="rounded-xl border border-orange-200 bg-orange-50 p-4 text-sm leading-6 text-orange-900">
                    Tu pedido quedará pendiente hasta que recibamos y comprobemos la transferencia. No se realizará ningún cargo online.
                </p>
            @else
                <p class="rounded-xl border border-orange-200 bg-orange-50 p-4 text-sm leading-6 text-orange-900">
                    Te redirigiremos a Stripe para completar el pago. El pedido se confirmará cuando Stripe notifique el pago.
                </p>
            @endif
            <button class="button-primary w-full sm:w-auto"
                    type="submit" wire:loading.attr="disabled" wire:target="checkout">
                <span wire:loading.remove wire:target="checkout">
                    {{ $paymentMethod === 'stripe' ? 'Pagar con tarjeta' : 'Confirmar pedido' }}
                </span>
                <span wire:loading wire:target="checkout" role="status">Procesando…</span>
                <x-store-icon class="size-4" />
            </button>
        </form>
    @endif
</div>
