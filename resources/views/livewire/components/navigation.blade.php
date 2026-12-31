<header class="relative z-40 border-b border-ink/10 bg-paper" data-store-navigation
    x-data="{ mobileMenu: false, sportsOpen: false, activeSport: null, preview: null }"
    x-on:keydown.escape.window="mobileMenu = false; sportsOpen = false"
    x-on:click.outside="sportsOpen = false" x-on:mouseleave="sportsOpen = false">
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
        <nav class="hidden items-center gap-5 xl:flex" aria-label="Navegación principal">
            <a href="{{ route('about.view') }}" wire:navigate class="py-2 text-sm font-black uppercase italic hover:text-accent">Quién es VAED</a>
            <button type="button" class="py-2 text-sm font-black uppercase italic hover:text-accent"
                x-on:click="sportsOpen = !sportsOpen" x-on:mouseenter="sportsOpen = true"
                x-bind:aria-expanded="sportsOpen" aria-controls="sports-megamenu">Deportes <span aria-hidden="true">⌄</span></button>
            <a href="{{ route('category.view', 'personalizacion') }}" wire:navigate class="py-2 text-sm font-black uppercase italic hover:text-accent">Personalización</a>
            <a href="{{ route('case-studies.index') }}" wire:navigate class="py-2 text-sm font-black uppercase italic hover:text-accent">Casos de éxito</a>
            <a href="{{ route('contact.view') }}" wire:navigate class="py-2 text-sm font-black uppercase italic hover:text-accent">Contacto</a>
        </nav>
        <div id="sports-megamenu" x-cloak x-show="sportsOpen" x-transition.opacity
            class="absolute inset-x-0 top-full hidden max-h-[75dvh] overflow-y-auto border-y border-ink/10 bg-paper shadow-xl xl:block">
            <div class="store-container grid grid-cols-3 gap-8 py-8">
                <div>
                    <p class="eyebrow mb-4 text-muted">Elige tu deporte</p>
                    <div class="space-y-1">
                        @forelse ($this->menuCollections as $sport)
                            @php($sportPreview = ['name' => $sport['name'], 'image' => $sport['image']])
                            <button type="button" class="flex min-h-11 w-full items-center justify-between rounded-xl px-4 py-2 text-left font-black hover:bg-ink/5"
                                x-on:click="activeSport = {{ $sport['id'] }}; preview = @js($sportPreview)"
                                x-on:mouseenter="preview = @js($sportPreview)" x-on:focus="preview = @js($sportPreview)"
                                x-bind:class="activeSport === {{ $sport['id'] }} ? 'bg-ink text-white' : ''"
                                x-bind:aria-expanded="activeSport === {{ $sport['id'] }}" aria-controls="sport-children-{{ $sport['id'] }}">
                                {{ $sport['name'] }} <x-store-icon class="size-4" />
                            </button>
                        @empty
                            <p class="text-sm text-muted">Todavía no hay categorías disponibles.</p>
                        @endforelse
                    </div>
                    <a href="{{ route('search.view') }}" wire:navigate class="mt-4 inline-flex min-h-11 items-center text-sm font-bold underline">Ver toda la colección</a>
                </div>
                <div class="border-x border-ink/10 px-6">
                    <p x-show="activeSport === null" class="text-sm text-muted">Pulsa un deporte para ver sus categorías.</p>
                    @foreach ($this->menuCollections as $sport)
                        <div id="sport-children-{{ $sport['id'] }}" x-cloak x-show="activeSport === {{ $sport['id'] }}">
                            <a href="{{ $sport['url'] }}" wire:navigate class="mb-3 block py-2 font-black text-accent">Ver {{ $sport['name'] }}</a>
                            @forelse ($sport['children'] as $child)
                                <a href="{{ $child['url'] }}" wire:navigate class="block rounded-xl px-3 py-3 text-sm font-semibold hover:bg-ink/5"
                                    x-on:mouseenter="preview = @js($child)" x-on:focus="preview = @js($child)">{{ $child['name'] }}</a>
                            @empty
                                <p class="text-sm text-muted">Consulta todos los productos de este deporte.</p>
                            @endforelse
                        </div>
                    @endforeach
                </div>
                <div class="min-w-0">
                    <template x-if="preview && preview.image">
                        <figure>
                            <img x-bind:src="preview.image" x-bind:alt="preview.name" class="aspect-[4/3] w-full rounded-2xl bg-white object-cover" width="600" height="450" />
                            <figcaption class="mt-3 text-xl font-black uppercase italic" x-text="preview.name"></figcaption>
                        </figure>
                    </template>
                    <p x-show="preview && !preview.image" class="rounded-xl border border-ink/10 p-6 text-sm text-muted">Esta categoría todavía no tiene imagen.</p>
                </div>
            </div>
        </div>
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
                <a class="py-3 text-lg font-black uppercase italic" href="{{ route('about.view') }}" wire:navigate>Quién es VAED</a>
                <div>
                    <button type="button" class="flex min-h-12 w-full items-center justify-between py-3 text-lg font-black uppercase italic"
                        x-on:click="sportsOpen = !sportsOpen" x-bind:aria-expanded="sportsOpen" aria-controls="mobile-sports">Deportes <span aria-hidden="true">⌄</span></button>
                    <div id="mobile-sports" x-cloak x-show="sportsOpen" class="space-y-2 pb-4 pl-3">
                        @foreach ($this->menuCollections as $sport)
                            <div>
                                <button type="button" class="flex min-h-11 w-full items-center justify-between text-left font-bold"
                                    x-on:click="activeSport = activeSport === {{ $sport['id'] }} ? null : {{ $sport['id'] }}"
                                    x-bind:aria-expanded="activeSport === {{ $sport['id'] }}" aria-controls="mobile-sport-{{ $sport['id'] }}">{{ $sport['name'] }} <span aria-hidden="true">+</span></button>
                                <div id="mobile-sport-{{ $sport['id'] }}" x-cloak x-show="activeSport === {{ $sport['id'] }}" class="space-y-1 pl-4">
                                    @if ($sport['image'])<img src="{{ $sport['image'] }}" alt="{{ $sport['name'] }}" class="my-2 aspect-[3/1] w-full rounded-xl object-cover" loading="lazy" width="450" height="150" />@endif
                                    <a class="block py-3 font-bold text-accent" href="{{ $sport['url'] }}" wire:navigate>Ver {{ $sport['name'] }}</a>
                                    @foreach ($sport['children'] as $child)
                                        <a class="block py-3 text-sm font-semibold" href="{{ $child['url'] }}" wire:navigate>{{ $child['name'] }}</a>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                        <a class="block py-3 font-bold underline" href="{{ route('search.view') }}" wire:navigate>Ver todos los productos</a>
                    </div>
                </div>
                <a class="py-3 text-lg font-black uppercase italic" href="{{ route('category.view', 'personalizacion') }}" wire:navigate>Personalización</a>
                <a class="py-3 text-lg font-black uppercase italic" href="{{ route('case-studies.index') }}" wire:navigate>Casos de éxito</a>
                <a class="py-3 text-lg font-black uppercase italic" href="{{ route('contact.view') }}" wire:navigate>Contacto</a>
            </nav>
        </div>
    </div>
</header>
