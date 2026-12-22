@component('layouts.storefront', [
    'title' => 'Estado de pagos | '.config('app.name'),
    'robots' => 'noindex, nofollow',
])
<section class="store-container py-10">
    <div class="mx-auto max-w-2xl space-y-6">
        <h1 class="text-3xl font-extrabold">Estado de pagos del presupuesto #{{ $quote->id }}</h1>
        <div class="space-y-3 rounded-2xl border border-ink/15 bg-white p-6">
            <h2 class="text-xl font-bold">Los pagos todavía no están disponibles</h2>
            <p class="text-sm">Este enlace es provisional. Aún no permite consultar el estado de los pagos ni realizar pagos para este presupuesto.</p>
        </div>
    </div>
</section>
@endcomponent
