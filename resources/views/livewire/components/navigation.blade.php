<header class="relative z-40 border-b border-ink/10 bg-paper" data-store-navigation x-data="{ mobileMenu: false }" x-on:keydown.escape.window="mobileMenu = false">
    <div class="sports-marquee bg-ink overflow-hidden py-2.5 text-[10px] font-semibold uppercase tracking-[0.18em] text-white sm:text-[11px]" aria-label="Deportes disponibles">
        <div class="sports-marquee-track">
            @foreach ([0, 1] as $copy)
                <div class="sports-marquee-group" @if ($copy === 1) aria-hidden="true" @endif>
                    @foreach ([
                        'Fútbol',
                        'Fútbol sala',
                        'Baloncesto',
                        'Balonmano',
                        'Béisbol',
                        'Rítmica',
                        'Hockey y Floorball',
                        'Rugby y Fútbol americano',
                        'Juegos de playa',
                        'Juegos alternativos',
                        'Voleibol',
                        'Waterpolo',
                        'Atletismo',
                        'Natación',
                        'Boxeo y Contacto',
                        'Aerobic y fitness',
                        'Crossfit',
                        'Dianas y Dardos',
                        'Badminton',
                        'Tenis de mesa',
                        'Tenis',
                        'Pádel',
                        'Frontón',
                        'Pickleball',
                        'Tenis playa',
                        'Shuttleball',
                        'Orientación',
                        'Camping',
                        'Bastones',
                        'Slackline',
                    ] as $sport)
                        <span class="sports-marquee-item"><span aria-hidden="true">›</span> {{ $sport }}</span>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>

    <div class="store-container flex min-h-20 flex-wrap items-center justify-between gap-x-4 gap-y-4 py-4">
        <a class="shrink-0" href="{{ route('home') }}" wire:navigate aria-label="{{ config('app.name') }} — Inicio">
            <x-brand.logo />
        </a>
        <nav class="hidden items-center gap-8 xl:flex" aria-label="Navegación principal">
            <a href="{{ route('search.view') }}" wire:navigate class="border-b-2 border-transparent py-2 text-base font-black uppercase italic transition-colors hover:border-accent hover:text-accent">La colección</a>
            @foreach ($this->collections->take(4) as $collection)
                <a class="border-b-2 border-transparent py-2 text-base font-black uppercase italic transition-colors hover:border-accent hover:text-accent" href="{{ route('collection.view', $collection->defaultUrl->slug) }}" wire:navigate>
                    {{ $collection->translateAttribute('name') }}
                </a>
            @endforeach
        </nav>
        <div class="flex items-center gap-3">
            <x-header.search class="hidden max-w-64 md:block" />
            @livewire('components.cart')
            <button type="button" class="flex size-11 items-center justify-center rounded-full border border-ink/15 xl:hidden"
                x-on:click="mobileMenu = !mobileMenu" x-bind:aria-expanded="mobileMenu" aria-controls="mobile-menu" aria-label="Abrir navegación">
                <x-store-icon name="menu" />
            </button>
        </div>
        <div id="mobile-menu" x-cloak x-show="mobileMenu" x-transition class="w-full border-t border-ink/10 pt-5 xl:hidden">
            <div class="md:hidden"><x-header.search id="mobile-search" /></div>
            <nav class="mt-4 flex flex-col divide-y divide-ink/10" aria-label="Navegación móvil">
                <a class="flex min-h-12 items-center justify-between py-3 text-lg font-black uppercase italic" href="{{ route('search.view') }}" wire:navigate>Ver todos los productos <x-store-icon class="text-accent" /></a>
                @foreach ($this->collections as $collection)
                    <a class="flex min-h-12 items-center py-3 text-lg font-black uppercase italic hover:text-accent" href="{{ route('collection.view', $collection->defaultUrl->slug) }}" wire:navigate>{{ $collection->translateAttribute('name') }}</a>
                @endforeach
            </nav>
        </div>
    </div>
</header>
