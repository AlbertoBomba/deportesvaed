<div>
    <x-page-hero compact image="images/running-editorial.jpg" eyebrow="Encuentra tu próxima equipación" :title="$this->collection->translateAttribute('name')">
        <x-slot:crumbs>
            <a href="{{ route('home') }}" wire:navigate>Inicio</a><span aria-hidden="true">/</span>
            <a href="{{ route('search.view') }}" wire:navigate>Catálogo</a><span aria-hidden="true">/</span>
            <span class="text-white" aria-current="page">{{ $this->collection->translateAttribute('name') }}</span>
        </x-slot:crumbs>
        @if ($this->collection->translateAttribute('description'))
            <x-slot:description>{!! $this->collection->translateAttribute('description') !!}</x-slot:description>
        @endif
        <div class="scoreboard lg:ml-auto lg:max-w-xs">
            <p class="text-6xl font-black tabular-nums">{{ $products->total() }}</p>
            <p class="mt-1 text-sm font-semibold text-white/85">{{ $products->total() === 1 ? 'producto disponible' : 'productos disponibles' }}</p>
        </div>
    </x-page-hero>

    <section class="store-container py-8 lg:py-12" aria-label="Productos de la colección">
        <div class="mb-5 flex justify-end">
            <x-products-per-page />
        </div>
        <div class="grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-6">
            @forelse ($products as $product)
                <x-product-card :product="$product" />
            @empty
                <div class="empty-state">
                    <x-store-icon name="shirt" class="size-14 text-accent" />
                    <h2 class="panel-title text-ink">Esta colección está calentando motores</h2>
                    <p class="max-w-md text-sm">Todavía no hay productos publicados en esta categoría. Explora el resto de nuestro catálogo deportivo.</p>
                    <a class="button-primary" href="{{ route('search.view') }}" wire:navigate>Explorar otros productos <x-store-icon /></a>
                </div>
            @endforelse
        </div>
        @if ($products->hasPages())
            <div class="mt-10">{{ $products->links() }}</div>
        @endif
    </section>
</div>
