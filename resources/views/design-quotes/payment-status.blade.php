@component('layouts.storefront', [
    'title' => 'Estado de pagos | '.config('app.name'),
    'robots' => 'noindex, nofollow',
])
@php
    $isShared = $quote->payment_method === 'shared';
    $hasShares = $shares->isNotEmpty() && ! in_array($quote->status, ['draft', 'quoted', 'payment_review'], true);
    $paidCount = $shares->whereNotNull('paid_at')->count();
    $headline = match (true) {
        $quote->status === 'draft' => 'Los pagos todavía no están disponibles',
        $quote->status === 'payment_review' => 'Estamos revisando los pagos',
        $quote->status === 'accepted' && $hasShares => '¡Pago completado!',
        $isShared => 'Paga tu parte y a jugar',
        default => 'Estado del pago',
    };
@endphp

<x-page-hero :eyebrow="($isShared ? 'Pago del equipo' : 'Pago').' · Presupuesto #'.$quote->id" :title="$headline">
    @if ($isShared && $hasShares)
        <x-slot:description>
            <p>{{ $showParticipants ? 'Busca tu nombre' : 'Elige tu participación' }} y paga con tarjeta. El pedido se realizará cuando se hayan confirmado todos los pagos.</p>
        </x-slot:description>
        <div class="scoreboard lg:ml-auto lg:max-w-md">
            <p class="eyebrow text-white/75">Marcador de pagos</p>
            <p class="mt-2 text-6xl font-black tabular-nums">{{ $paidCount }}<span class="text-accent">/</span>{{ $shares->count() }}</p>
            <progress class="mt-4 block h-3 w-full accent-accent" max="{{ $shares->count() }}" value="{{ $paidCount }}" aria-label="Pagos completados"></progress>
            @if ($quote->payment_deadline)
                <p class="mt-3 text-sm text-white/85">Plazo: {{ $quote->payment_deadline->format('d/m/Y H:i') }}</p>
            @endif
        </div>
    @endif
</x-page-hero>

<section class="store-container py-8 lg:py-12">
    @if ($errors->any())
        <ul class="mb-6 rounded-xl border-l-4 border-red-600 bg-red-50 p-4 text-sm text-red-800" role="alert">
            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif
    @if ($hasShares)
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
                    @elseif ($quote->status === 'collecting')
                        <form method="POST" action="{{ $payments->shareUrl($quote, $share->id, $showParticipants) }}" class="mt-auto">
                            @csrf
                            <button type="submit" class="button-primary w-full" aria-label="Pagar con tarjeta: {{ $label }}">Pagar con tarjeta <x-store-icon name="card" /></button>
                        </form>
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
