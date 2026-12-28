@component('layouts.storefront', [
    'title' => 'Estado de pagos | '.config('app.name'),
    'robots' => 'noindex, nofollow',
])
@php
    $isShared = $quote->payment_method === 'shared';
    $hasShares = $shares->isNotEmpty() && ! in_array($quote->status, ['draft', 'quoted'], true);
    $paidCount = $shares->whereNotNull('paid_at')->count();
    $recoveryShare = $errors->has('replace_payment') ? $shares->firstWhere('id', (int) old('share_id')) : null;
    $canStartPayment = $quote->status === 'collecting' && (! $quote->payment_deadline || $quote->payment_deadline->gt(now()->addMinutes(31)));
    $headline = match (true) {
        $quote->status === 'draft' => 'Los pagos todavía no están disponibles',
        $quote->status === 'payment_review' => 'Estamos revisando los pagos',
        $quote->status === 'accepted' && $paidCount < $shares->count() => 'Pedido revisado por VAED',
        $quote->status === 'accepted' && $hasShares => '¡Pago completado!',
        $isShared => 'Paga tu parte y a jugar',
        default => 'Estado del pago',
    };
@endphp

<x-page-hero :eyebrow="($isShared ? 'Pago del equipo' : 'Pago').' · Presupuesto #'.$quote->id" :title="$headline">
    @if ($isShared && $hasShares)
        <x-slot:description>
            @if ($quote->status === 'collecting')
                <p>{{ $showParticipants ? 'Busca tu nombre' : 'Elige tu participación' }} y paga con tarjeta. Si todos pagan a tiempo, el pedido se generará automáticamente.</p>
            @endif
            @if ($quote->order)
                <p>Pedido {{ $quote->order->reference }} · {{ $quote->order->statusLabel }}</p>
            @elseif ($quote->status === 'payment_review')
                <p>Los pagos requieren revisión por la tienda.</p>
            @endif
        </x-slot:description>
        <div class="scoreboard lg:ml-auto lg:max-w-md">
            <p class="eyebrow text-white/75">Marcador de pagos</p>
            <p class="mt-2 text-6xl font-black tabular-nums">{{ $paidCount }}<span class="text-accent">/</span>{{ $shares->count() }}</p>
            <progress class="mt-4 block h-3 w-full accent-accent" max="{{ $shares->count() }}" value="{{ $paidCount }}" aria-label="Pagos completados"></progress>
            @if ($quote->payment_deadline)
                <p class="mt-3 text-sm text-white/85">Plazo: {{ $quote->payment_deadline->copy()->timezone('Europe/Madrid')->format('d/m/Y H:i') }} (hora peninsular)</p>
            @endif
        </div>
    @endif
</x-page-hero>

<section class="store-container py-8 lg:py-12"
    @if ($isShared && $hasShares && $quote->payment_deadline && $quote->status === 'collecting')
        x-data="{
            remaining: {{ max(0, $quote->payment_deadline->timestamp - now()->timestamp) }},
            started: performance.now(),
            initial: {{ max(0, $quote->payment_deadline->timestamp - now()->timestamp) }},
            timer: null,
            init() { this.timer = setInterval(() => { this.remaining = Math.max(0, this.initial - Math.floor((performance.now() - this.started) / 1000)); if (!this.remaining) clearInterval(this.timer); }, 1000); },
            destroy() { clearInterval(this.timer); },
            get clock() { const n = this.remaining; return Math.floor(n / 86400) + ' d · ' + String(Math.floor(n % 86400 / 3600)).padStart(2, '0') + ':' + String(Math.floor(n % 3600 / 60)).padStart(2, '0') + ':' + String(n % 60).padStart(2, '0'); }
        }"
    @endif
>
    @if ($errors->any())
        <div class="mb-6 rounded-xl border-l-4 border-red-600 bg-red-50 p-4 text-sm text-red-800" role="alert">
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            @if ($recoveryShare && is_string(old('receipt_email')))
                <noscript>
                    <form method="POST" action="{{ $payments->shareUrl($quote, $recoveryShare->id, $showParticipants) }}" class="mt-4">
                        @csrf
                        <input type="hidden" name="receipt_email" value="{{ old('receipt_email') }}" />
                        <input type="hidden" name="replace_payment" value="1" />
                        <button type="submit" class="button-primary">Cerrar la sesión anterior y continuar</button>
                    </form>
                </noscript>
            @endif
        </div>
        <dialog x-data x-init="$nextTick(() => $el.showModal())" role="alertdialog" aria-modal="true" aria-labelledby="payment-alert-title" aria-describedby="payment-alert-description"
            class="m-auto w-[calc(100%-2rem)] max-w-lg overflow-hidden rounded-2xl bg-white p-0 text-ink shadow-2xl backdrop:bg-black/60">
            <div class="panel-header"><h2 id="payment-alert-title" class="text-xl font-black uppercase italic">Atención al pago</h2></div>
            <div class="space-y-5 p-6">
                <ul id="payment-alert-description" class="space-y-2 text-sm leading-relaxed text-muted">
                    @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
                @if ($recoveryShare && is_string(old('receipt_email')))
                    <p class="font-bold">{{ $showParticipants ? $recoveryShare->participant : 'Participación '.($shares->search(fn ($share) => $share->id === $recoveryShare->id) + 1) }}</p>
                    <p class="text-sm text-muted">Correo para la nueva sesión: <strong class="break-all text-ink">{{ old('receipt_email') }}</strong></p>
                    <p class="text-sm text-muted">La sesión anterior dejará de funcionar. Solo continuaremos si Stripe confirma que no está pagada y puede cerrarse.</p>
                    <form method="POST" action="{{ $payments->shareUrl($quote, $recoveryShare->id, $showParticipants) }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="receipt_email" value="{{ old('receipt_email') }}" />
                        <input type="hidden" name="replace_payment" value="1" />
                        <button type="submit" class="button-primary w-full">Cerrar la sesión anterior y continuar</button>
                    </form>
                @endif
                <button type="button" class="button-secondary w-full" x-on:click="$el.closest('dialog').close()" autofocus>Volver</button>
            </div>
        </dialog>
    @endif
    @if ($hasShares)
        <div class="mb-8 grid gap-5 lg:grid-cols-2">
            <section class="overflow-hidden rounded-2xl border border-ink/10 bg-white">
                <div class="panel-header"><h2 class="text-lg font-black uppercase italic">La equipación del equipo</h2></div>
                <ul class="divide-y divide-ink/10 px-5">
                    @foreach ($quote->garments as $garment)
                        <li class="flex items-center gap-4 py-4">
                            @if ($thumbnails->get($garment['variant_id']))
                                <img src="{{ $thumbnails->get($garment['variant_id']) }}" alt="" loading="lazy" class="size-16 shrink-0 rounded-xl bg-paper object-contain p-1" />
                            @else
                                <span class="flex size-16 shrink-0 items-center justify-center rounded-xl bg-paper text-ink/60"><x-store-icon name="shirt" class="size-9" /></span>
                            @endif
                            <div class="min-w-0 flex-1">
                                <p class="font-bold">{{ $garment['product_name'] ?? $quote->product_name }}</p>
                                <p class="text-sm text-muted">{{ $garment['option'] ?: $garment['sku'] }}</p>
                            </div>
                            <span class="font-black tabular-nums">{{ $garment['quantity'] }} uds.</span>
                        </li>
                    @endforeach
                </ul>
                <p class="border-t border-ink/10 bg-paper px-5 py-4 text-sm">Total del presupuesto original, con IVA y envío: <strong>{{ $quote->formattedTotal() }}</strong>
                    @if ($quote->order && $quote->order->total->value !== $quote->total_amount)
                        <br />Total del pedido revisado: <strong>{{ number_format($quote->order->total->value / 100, 2, ',', '.') }} €</strong>
                    @endif
                </p>
            </section>
            @if ($isShared)
                <section class="rounded-2xl bg-ink p-6 text-white">
                    <p class="eyebrow text-white/75">Tiempo de juego</p>
                    @if ($quote->payment_deadline)
                        @if ($quote->status === 'collecting')
                            <p class="mt-3 text-3xl font-black tabular-nums sm:text-4xl" x-text="clock">{{ $quote->payment_deadline->isFuture() ? 'Calculando tiempo restante…' : 'Plazo finalizado' }}</p>
                        @endif
                        <p class="mt-2 text-sm text-white/75">Fecha límite: {{ $quote->payment_deadline->copy()->timezone('Europe/Madrid')->format('d/m/Y H:i') }} (hora peninsular)</p>
                    @endif
                    <p class="mt-4 text-sm leading-relaxed text-white/85">Si no pagas dentro del plazo, tu ropa no se incluirá. Si falta algún pago, VAED revisará los pagos recibidos y gestionará el pedido manualmente; las prendas y el importe final se confirmarán con la persona que organizó el pedido.</p>
                    <p class="mt-3 text-sm text-white/75">Para completar el pago con tarjeta, inicia la sesión al menos 31 minutos antes del fin del plazo. No se reservan existencias hasta tramitar el pedido.</p>
                    <a href="{{ route('purchase-terms.view') }}" target="_blank" rel="noopener noreferrer" class="mt-3 inline-block text-sm font-bold underline">Condiciones de pago compartido</a>
                    @if ($quote->status === 'collecting' && $quote->payment_deadline)
                        <p x-cloak x-show="remaining <= 1860" class="mt-3 text-sm font-bold" role="status">Ya no queda tiempo suficiente para iniciar el pago. Contacta con la tienda.</p>
                    @endif
                </section>
            @endif
        </div>
        <ul class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
            @foreach ($shares as $share)
                @php($label = $showParticipants ? $share->participant : ($isShared ? 'Participación '.$loop->iteration : 'Tu pago'))
                <li class="flex flex-col gap-5 rounded-2xl border border-ink/10 bg-white p-5">
                    <div class="flex items-center gap-4">
                        <x-player-shirt :number="$loop->iteration" :active="(bool) $share->paid_at" />
                        <div class="min-w-0 flex-1">
                            <p class="text-lg font-black break-words">{{ $label }}</p>
                            <p class="text-sm text-muted">{{ $share->paid_at ? 'Pagado' : 'Pendiente' }}</p>
                        </div>
                        <p class="text-xl font-black tabular-nums">{{ number_format($share->amount / 100, 2, ',', '.') }} €</p>
                    </div>
                    @if ($share->paid_at)
                        <p class="mt-auto flex min-h-12 items-center justify-center gap-2 rounded-full bg-green-100 text-sm font-bold text-green-900"><x-store-icon name="check" /> Pago recibido</p>
                    @elseif ($canStartPayment)
                        <form method="POST" action="{{ $payments->shareUrl($quote, $share->id, $showParticipants) }}" class="mt-auto">
                            @csrf
                            @if ($isShared)
                                <label for="receipt-email-{{ $share->id }}" class="block text-sm font-bold">Tu correo para el resguardo</label>
                                <input id="receipt-email-{{ $share->id }}" name="receipt_email" type="email" required maxlength="255" autocomplete="email" class="field mt-2" placeholder="tu@email.com" />
                                <p class="mt-2 text-xs text-muted">Stripe te enviará el resguardo tras confirmar el pago. No se muestra al resto del equipo.</p>
                            @endif
                            <button type="submit" class="button-primary mt-4 w-full" @if ($isShared && $quote->payment_deadline) :disabled="remaining <= 1860" @endif aria-label="Pagar con tarjeta: {{ $label }}">Pagar con tarjeta <x-store-icon name="card" /></button>
                        </form>
                    @elseif ($quote->status === 'collecting')
                        <p class="text-sm font-bold text-red-700">Ya no queda tiempo suficiente para iniciar el pago. Contacta con la tienda.</p>
                    @endif
                </li>
            @endforeach
        </ul>
        @if ($showParticipants)
            <p class="mt-6 text-sm text-muted">Este enlace muestra los nombres y el estado de los pagos. Compártelo solo con las personas del equipo.</p>
        @endif
    @else
        <p class="rounded-2xl border border-ink/10 bg-white p-6 text-base sm:p-8">
            @if ($quote->status === 'draft')
                Este presupuesto aún es un borrador.
            @elseif ($quote->status === 'quoted')
                El presupuesto está pendiente de aceptación por el cliente.
            @elseif ($quote->status === 'payment_review')
                Los pagos requieren revisión por la tienda. Contacta con nosotros.
            @elseif ($quote->payment_method === 'bank-transfer' && $quote->order?->status === 'payment-offline')
                El pago por transferencia está pendiente de comprobación.
            @else
                Consulta el estado del pedido desde el enlace privado del presupuesto.
            @endif
        </p>
    @endif
</section>
@endcomponent
