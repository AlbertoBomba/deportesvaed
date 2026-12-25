{{-- The admin panel switches the default guard, and its staff users have no storefront cart. --}}
@if (auth()->getDefaultDriver() !== 'web')
@include('errors.minimal', ['code' => '404'])
@else
@component('layouts.storefront', [
    'title' => 'Página no encontrada | '.config('app.name'),
    'description' => 'La página que buscas no existe o ha cambiado de dirección.',
    'robots' => 'noindex, nofollow',
])
<x-page-hero eyebrow="Error 404" title="Balón fuera" image="images/home/Equipamiento deportivo al atardecer.png">
    <x-slot:description>
        <p>No encontramos la página que buscas. Puede que el enlace esté roto o que el producto ya no esté disponible.</p>
        <div class="flex flex-wrap gap-3 pt-3">
            <a class="button-primary hover:bg-white hover:text-ink" href="{{ route('home') }}" wire:navigate>Volver al inicio <x-store-icon /></a>
            <a class="button-secondary border-white/40 hover:bg-white hover:text-ink" href="{{ route('search.view') }}" wire:navigate>Ver la colección</a>
        </div>
    </x-slot:description>
    <form action="{{ route('search.view') }}" class="scoreboard" role="search">
        <label for="not-found-search" class="text-xl font-black uppercase italic">Recupera la jugada</label>
        <div class="relative mt-4">
            <input id="not-found-search" type="search" name="term" maxlength="200" placeholder="¿Qué estabas buscando?" class="h-15 w-full rounded-full border-2 border-transparent bg-white pr-16 pl-6 text-base text-ink focus:border-accent" />
            <button type="submit" class="absolute top-2 right-2 flex size-11 items-center justify-center rounded-full bg-accent text-white hover:bg-ink" aria-label="Buscar productos"><x-store-icon name="search" /></button>
        </div>
    </form>
</x-page-hero>
<x-home-categories />
@endcomponent
@endif
