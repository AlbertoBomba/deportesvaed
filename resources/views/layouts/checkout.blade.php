<!DOCTYPE html>
<html lang="es" data-page-loading>

<head>
    <meta charset="utf-8">
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >
    <title>Finalizar compra - {{ config('app.name') }}</title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="canonical" href="{{ url('/checkout') }}">
    <meta
        name="description"
        content="Revisa tu equipación y completa tu pedido en {{ config('app.name') }}."
    >
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link
        rel="icon"
        href="{{ asset('favicon.ico') }}"
    >
    @livewireStyles
</head>

<body class="antialiased">
    <x-page-loader />
    <a class="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:bg-white focus:p-4" href="#contenido">Saltar al contenido</a>
    <header class="bg-paper">
        <div class="store-container flex min-h-20 flex-wrap items-center justify-between gap-5 py-4">
            <a
                class="flex items-center shrink-0"
                href="{{ route('home') }}"
                wire:navigate
            >
                <span class="sr-only">Inicio</span>

                <x-brand.logo />
            </a>
            <a class="flex min-h-11 items-center gap-2 text-sm font-bold hover:text-accent" href="{{ route('search.view') }}" wire:navigate><span class="max-sm:hidden">Seguir comprando</span><span class="sm:hidden">Tienda</span> <x-store-icon class="size-4" /></a>
        </div>
    </header>
    @livewire('components.minimum-order-bar')

    <main id="contenido" tabindex="-1">
        {{ $slot }}
    </main>

    <x-footer />

    @livewireScripts
</body>

</html>
