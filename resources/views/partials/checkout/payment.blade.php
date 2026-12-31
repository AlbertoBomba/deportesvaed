@php
    $stripeKeyPrefix = config('services.stripe.test_mode', true) ? 'sk_test_' : 'sk_live_';
    $stripePaymentAvailable = str_starts_with((string) config('services.stripe.secret'), $stripeKeyPrefix)
        && str_starts_with((string) config('services.stripe.webhook_secret'), 'whsec_');
@endphp

<div class="checkout-panel scroll-mt-[var(--store-sticky-offset)]" data-checkout-step="{{ $step }}">
    <div class="px-6 pt-6 pb-1 last:pb-6 sm:px-8">
        <h2 class="panel-title flex items-center gap-4"><x-player-shirt :number="$step" :active="$currentStep >= $step" /> Confirmación y pago</h2>
    </div>
    @if ($currentStep >= $step)
        <form wire:submit="checkout" class="space-y-5 p-6 sm:p-8 sm:pt-6">
            <fieldset>
                <legend class="mb-3 font-bold">Método de pago</legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="choice-card">
                        <input type="radio" name="paymentMethod" value="bank-transfer" wire:model.live="paymentMethod" class="absolute top-5 right-5 size-5">
                        <span class="choice-icon"><x-store-icon name="bank" class="size-6" /></span>
                        <span class="text-lg leading-tight font-black">Transferencia bancaria</span>
                        <span class="text-sm text-muted">Recibirás los datos bancarios al confirmar el pedido.</span>
                    </label>
                    <label class="choice-card">
                        <input type="radio" name="paymentMethod" value="stripe" wire:model.live="paymentMethod"
                            @disabled(! $stripePaymentAvailable)
                            class="absolute top-5 right-5 size-5">
                        <span class="choice-icon"><x-store-icon name="card" class="size-6" /></span>
                        <span class="text-lg leading-tight font-black">Tarjeta bancaria</span>
                        <span class="text-sm text-muted">
                            @if ($stripePaymentAvailable)
                                Paga de forma segura con tarjeta a través de Stripe.
                            @else
                                Configura las claves de Stripe para activar el pago con tarjeta.
                            @endif
                        </span>
                    </label>
                </div>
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
            @if ($minimumOrderRemaining->value > 0)
                <p class="text-sm font-bold text-accent" role="status">Te faltan {{ $minimumOrderRemaining->formatted() }} en productos para poder comprar (IVA incluido, tras descuentos y sin envío).</p>
            @endif
            <button class="button-primary min-h-14 w-full text-base disabled:cursor-not-allowed disabled:opacity-50"
                    type="submit" wire:loading.attr="disabled" wire:target="checkout" @disabled($minimumOrderRemaining->value > 0 || ! $stockIsAvailable)>
                <span wire:loading.remove wire:target="checkout">
                    {{ $paymentMethod === 'stripe' ? 'Pagar con tarjeta' : 'Confirmar pedido' }}
                </span>
                <span wire:loading wire:target="checkout" role="status">Procesando…</span>
                <x-store-icon class="size-4" />
            </button>
        </form>
    @endif
</div>
