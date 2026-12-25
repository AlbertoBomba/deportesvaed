@component('layouts.storefront', [
    'title' => 'Estado de pagos | '.config('app.name'),
    'robots' => 'noindex, nofollow',
])
<section class="store-container py-10">
    <div class="mx-auto max-w-2xl space-y-6">
        <div class="space-y-2">
            <p class="text-xs font-bold uppercase tracking-widest text-accent">Pago del equipo</p>
            <h1 class="text-3xl font-extrabold sm:text-4xl">Pagos del presupuesto #{{ $quote->id }}</h1>
        </div>
        @if ($errors->any())
            <ul class="rounded-xl bg-red-50 p-4 text-sm text-red-700" role="alert">
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        @endif
        <div class="space-y-3 rounded-2xl border border-ink/15 bg-white p-6">
            @if ($quote->status === 'draft')
                <h2 class="text-xl font-bold">Los pagos todavía no están disponibles</h2>
                <p class="text-sm">Este presupuesto aún es un borrador.</p>
            @elseif ($quote->status === 'quoted')
                <p class="text-sm">El presupuesto está pendiente de aceptación por el cliente.</p>
            @elseif ($quote->status === 'payment_review')
                <p class="text-sm">Los pagos requieren revisión por la tienda. Contacta con nosotros.</p>
            @elseif ($quote->payment_method === 'bank-transfer')
                <p class="text-sm">{{ $quote->order?->status === 'payment-offline' ? 'El pago por transferencia está pendiente de comprobación.' : 'Consulta el estado del pedido desde el enlace privado del presupuesto.' }}</p>
            @elseif ($shares->isNotEmpty())
                <p class="text-sm">Estado: {{ \App\Models\DesignQuote::STATUSES[$quote->status] }}</p>
                @if ($showParticipants)
                    <p class="text-sm text-muted">Busca tu nombre y paga tu parte con tarjeta. El pedido se creará cuando se hayan confirmado todos los pagos.</p>
                    <p class="text-xs text-muted">Este enlace muestra los nombres y el estado de pago de los participantes. Compártelo solo con las personas del equipo.</p>
                @elseif ($quote->payment_method === 'shared')
                    <p class="text-sm text-muted">Elige tu participación y paga tu parte con tarjeta. El pedido se creará cuando se hayan confirmado todos los pagos.</p>
                @endif
                @if ($quote->payment_deadline)
                    <p class="text-sm">Plazo: {{ $quote->payment_deadline->format('d/m/Y H:i') }} ({{ config('app.timezone') }})</p>
                @endif
                <ul class="space-y-4">
                    @foreach ($shares as $share)
                        <li class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-ink/15 p-4 text-sm">
                            <div>
                                <p class="font-bold">{{ $showParticipants ? $share->participant : ($quote->payment_method === 'shared' ? 'Participación '.$loop->iteration : 'Tu pago') }}</p>
                                <p class="mt-1 text-muted">{{ number_format($share->amount / 100, 2, ',', '.') }} € · {{ $share->paid_at ? 'Pagado' : 'Pendiente' }}</p>
                            </div>
                            @if (! $share->paid_at && $quote->status === 'collecting')
                                <form method="POST" action="{{ $payments->shareUrl($quote, $share->id, $showParticipants) }}">
                                    @csrf
                                    <button type="submit" class="button-primary" aria-label="Pagar con tarjeta: {{ $showParticipants ? $share->participant : ($quote->payment_method === 'shared' ? 'participación '.$loop->iteration : 'tu pago') }}">Pagar con tarjeta</button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="text-sm">Estado: {{ \App\Models\DesignQuote::STATUSES[$quote->status] }}</p>
            @endif
        </div>
    </div>
</section>
@endcomponent
