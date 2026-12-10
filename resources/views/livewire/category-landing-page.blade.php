<div class="store-container py-8 sm:py-12">
    <nav class="flex items-center gap-2 text-xs font-medium text-muted" aria-label="Ruta de navegación">
        <a href="{{ route('home') }}" wire:navigate class="transition-colors hover:text-accent">Inicio</a>
        <span aria-hidden="true">/</span>
        <span class="font-semibold text-ink" aria-current="page">{{ $content['name'] }}</span>
    </nav>

    <section class="relative isolate mt-6 overflow-hidden rounded-2xl bg-ink px-6 py-16 text-white sm:px-10 sm:py-24" aria-labelledby="category-title">
        <img src="{{ asset($content['image']) }}" alt="" class="absolute inset-0 -z-20 h-full w-full object-cover" />
        <span class="absolute inset-0 -z-10 bg-black/70" aria-hidden="true"></span>
        <p class="eyebrow text-white/80">{{ $content['name'] }}</p>
        <h1 id="category-title" class="display-title mt-4 max-w-3xl text-4xl sm:text-6xl">{{ $content['title'] }}</h1>
        <p class="mt-5 max-w-xl text-sm leading-7 text-white/90 sm:text-base">{{ $content['description'] }}</p>
        @if ($collection)
            <a href="{{ route('collection.view', $collection->defaultUrl->slug) }}" wire:navigate class="mt-7 inline-flex items-center gap-3 rounded-full bg-white px-6 py-3 text-xs font-bold text-ink uppercase transition-colors hover:bg-accent hover:text-white">
                Ver productos de {{ $content['name'] }} <x-store-icon class="size-4" />
            </a>
        @endif
    </section>

    <section class="py-12 sm:py-16" aria-labelledby="category-products-title">
        <div class="flex flex-wrap items-end justify-between gap-5">
            <div>
                <p class="eyebrow text-accent">{{ $content['name'] }}</p>
                <h2 id="category-products-title" class="display-title mt-3 text-3xl sm:text-4xl">Nuestra selección.</h2>
            </div>
            @if ($collection)
                <a href="{{ route('collection.view', $collection->defaultUrl->slug) }}" wire:navigate class="flex items-center gap-3 border-b border-ink pb-2 text-xs font-bold">
                    Ver todos los productos <x-store-icon class="size-4" />
                </a>
            @endif
        </div>
        <div class="mt-8 grid grid-cols-2 gap-x-4 gap-y-9 md:grid-cols-3 lg:grid-cols-4 lg:gap-x-6">
            @forelse ($products as $product)
                <x-product-card :product="$product" />
            @empty
                <div class="empty-state">
                    <x-store-icon name="bag" class="size-9" />
                    <p>Estamos preparando nuestra selección de {{ $content['name'] }}.</p>
                </div>
            @endforelse
        </div>
    </section>
</div>
