@props(['title', 'description'])

<x-page-hero compact image="images/home/dtf_cd_puebla.jpeg" eyebrow="Información legal" :title="$title">
    <x-slot:crumbs><a href="{{ route('home') }}" wire:navigate>Inicio</a><span aria-hidden="true">/</span><span class="text-white" aria-current="page">{{ $title }}</span></x-slot:crumbs>
    <x-slot:description><p>{{ $description }}</p></x-slot:description>
</x-page-hero>
<div class="store-container grid items-start gap-8 py-8 lg:grid-cols-[18rem_minmax(0,1fr)] lg:py-12 xl:gap-10">
    <nav class="checkout-panel lg:sticky lg:top-[var(--store-sticky-offset)]" aria-label="Páginas legales">
        <p class="panel-header text-lg font-black uppercase italic">Reglas del juego</p>
        <ul class="p-3">
            @foreach ([
                'legal-notice.view' => 'Aviso legal', 'privacy-policy.view' => 'Política de privacidad', 'cookie-policy.view' => 'Política de cookies',
                'purchase-terms.view' => 'Condiciones de compra', 'shipping-policy.view' => 'Envíos y entregas', 'returns.view' => 'Devoluciones y desistimiento',
            ] as $route => $label)
                <li><a href="{{ route($route) }}" wire:navigate @if ($label === $title) aria-current="page" @endif
                    class="flex min-h-11 items-center rounded-xl px-3 text-sm font-semibold hover:bg-paper aria-[current=page]:bg-orange-50 aria-[current=page]:font-black aria-[current=page]:text-accent">{{ $label }}</a></li>
            @endforeach
        </ul>
    </nav>
    <article class="checkout-panel min-w-0 p-6 sm:p-10">
        <div class="max-w-4xl space-y-10 text-base leading-7">{{ $slot }}</div>
    </article>
</div>
