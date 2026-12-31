<div>
    <x-page-hero :image="$content['image']" :eyebrow="$content['name']" :title="$content['title']">
        <x-slot:crumbs>
            <a href="{{ route('home') }}" wire:navigate>Inicio</a><span aria-hidden="true">/</span>
            <span class="text-white" aria-current="page">{{ $content['name'] }}</span>
        </x-slot:crumbs>
        <x-slot:description>
            <p>{{ $content['description'] }}</p>
            @isset($content['local_description'])
                <p class="text-sm">{{ $content['local_description'] }}</p>
            @endisset
            @if ($collection)
                <a href="{{ route('collection.view', $collection->defaultUrl->slug) }}" wire:navigate class="button-primary mt-3 hover:bg-white hover:text-ink">
                    Ver productos de {{ $content['name'] }} <x-store-icon />
                </a>
            @endif
        </x-slot:description>
    </x-page-hero>

    <section class="store-container py-8 lg:py-12" aria-labelledby="category-products-title">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <h2 id="category-products-title" class="display-title text-4xl sm:text-5xl">Nuestra selección</h2>
            @if ($collection)
                <div class="flex flex-wrap items-center gap-4">
                    <p class="text-sm font-bold" role="status">{{ $products->total() }} {{ $products->total() === 1 ? 'producto' : 'productos' }}</p>
                    <x-products-per-page />
                </div>
            @endif
        </div>

        <div @class(['mt-7 grid items-start gap-6 xl:gap-8', 'lg:grid-cols-[18rem_minmax(0,1fr)]' => $collection])>
            @if ($collection)
                <x-product-filters :brands="$brands" :option-groups="$optionGroups" :has-active-filters="$hasActiveFilters" />
            @endif

            <div class="min-w-0">
                <div @class(['grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-3', '2xl:grid-cols-4' => $collection]) wire:loading.class="opacity-60">
                    @forelse ($products as $product)
                        <x-product-card :product="$product" />
                    @empty
                        <div class="empty-state">
                            <x-store-icon name="{{ $hasActiveFilters ? 'search' : 'shirt' }}" class="size-14 text-accent" />
                            @if ($hasActiveFilters)
                                <p class="text-base">No hay productos que coincidan con estos filtros.</p>
                                <button type="button" wire:click="clearFilters" class="button-primary">Limpiar filtros</button>
                            @else
                                <p class="text-base">Estamos preparando nuestra selección de {{ $content['name'] }}.</p>
                            @endif
                        </div>
                    @endforelse
                </div>
                @if ($products->hasPages())
                    <div class="mt-10">{{ $products->links() }}</div>
                @endif
            </div>
        </div>
    </section>
</div>
