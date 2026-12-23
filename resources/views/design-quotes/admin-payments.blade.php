<div class="space-y-4">
    <p>Estado: {{ \App\Models\DesignQuote::STATUSES[$quote->status] }}</p>
    @if ($quote->payment_review_reason)
        <p class="font-semibold">{{ $quote->payment_review_reason }}</p>
    @endif
    @foreach ($shares as $share)
        <div class="rounded-lg border p-3">
            <p>{{ $share->participant }} — {{ number_format($share->amount / 100, 2, ',', '.') }} € — {{ $share->paid_at ? 'Pagado ('.$share->paid_method.')' : 'Pendiente' }}</p>
            @foreach ($attempts->get($share->id, collect()) as $attempt)
                <p class="text-sm">Stripe: {{ $attempt->status }} · sesión {{ $attempt->stripe_session_id ?? 'sin confirmar' }} · pago {{ $attempt->stripe_payment_intent ?? 'sin confirmar' }}</p>
            @endforeach
        </div>
    @endforeach
</div>
