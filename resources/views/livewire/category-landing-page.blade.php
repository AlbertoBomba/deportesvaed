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
                <p class="text-sm font-bold" role="status">{{ $products->total() }} {{ $products->total() === 1 ? 'producto' : 'productos' }}</p>
            @endif
        </div>

        <div @class(['mt-7 grid items-start gap-6 xl:gap-8', 'lg:grid-cols-[18rem_minmax(0,1fr)]' => $collection])>
            @if ($collection)
                <aside x-data="{ open: false }" class="overflow-hidden rounded-2xl border border-ink/10 bg-white lg:sticky lg:top-6" aria-label="Filtros">
                    <div class="panel-header hidden lg:flex"><span class="text-lg font-black uppercase italic">Filtros</span><x-store-icon name="filter" /></div>
                    <button type="button" class="flex min-h-14 w-full items-center justify-between gap-3 bg-ink px-5 text-white lg:hidden" x-on:click="open = !open" x-bind:aria-expanded="open" aria-controls="category-filters">
                        <span class="text-lg font-black uppercase italic">Filtros</span><x-store-icon name="filter" />
                    </button>
                    <div id="category-filters" class="p-5" x-bind:class="open || 'max-lg:hidden'">
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-1">
                    <div>
                        <label for="category-sort" class="mb-1.5 block text-sm font-bold">Ordenar por</label>
                        <select id="category-sort" wire:model.live="sort" class="field">
                            <option value="newest">Más recientes</option>
                            <option value="price_asc">Precio: de menor a mayor</option>
                            <option value="price_desc">Precio: de mayor a menor</option>
                            <option value="name_asc">Nombre: A-Z</option>
                            <option value="name_desc">Nombre: Z-A</option>
                        </select>
                    </div>

                    @if ($brands->isNotEmpty())
                        <div>
                            <label for="category-brand" class="mb-1.5 block text-sm font-bold">Marca</label>
                            <select id="category-brand" wire:model.live="brand" class="field">
                                <option value="">Todas las marcas</option>
                                @foreach ($brands as $brandOption)
                                    <option value="{{ $brandOption->id }}">{{ $brandOption->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div>
                        <span class="mb-1.5 block text-sm font-bold">Precio</span>
                        <div class="flex gap-2">
                            <label class="sr-only" for="category-min-price">Precio mínimo</label>
                            <input id="category-min-price" type="number" min="0" max="100000" step="0.01" inputmode="decimal" placeholder="Mín." wire:model.live.debounce.500ms="minPrice" class="field min-w-0" />
                            <label class="sr-only" for="category-max-price">Precio máximo</label>
                            <input id="category-max-price" type="number" min="0" max="100000" step="0.01" inputmode="decimal" placeholder="Máx." wire:model.live.debounce.500ms="maxPrice" class="field min-w-0" />
                        </div>
                        @error('minPrice')<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                        @error('maxPrice')<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                    </div>

                    @foreach ($optionGroups as $optionGroup)
                        <div>
                            <label for="category-option-{{ $optionGroup['id'] }}" class="mb-1.5 block text-sm font-bold">{{ $optionGroup['name'] }}</label>
                            <select id="category-option-{{ $optionGroup['id'] }}" wire:model.live="optionFilters.{{ $optionGroup['id'] }}" class="field">
                                <option value="">Todas las opciones</option>
                                @foreach ($optionGroup['values'] as $optionValue)
                                    <option value="{{ $optionValue['id'] }}">{{ $optionValue['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                </div>

                <div class="mt-5 flex flex-wrap gap-x-6 gap-y-1 border-t border-ink/10 pt-4 lg:flex-col">
                    <label class="inline-flex min-h-11 cursor-pointer items-center gap-3 text-sm font-semibold">
                        <input type="checkbox" wire:model.live="availableOnly" class="size-5" />
                        Solo disponibles
                    </label>
                    <label class="inline-flex min-h-11 cursor-pointer items-center gap-3 text-sm font-semibold">
                        <input type="checkbox" wire:model.live="offersOnly" class="size-5" />
                        Solo ofertas
                    </label>
                    <label class="inline-flex min-h-11 cursor-pointer items-center gap-3 text-sm font-semibold">
                        <input type="checkbox" wire:model.live="personalizableOnly" class="size-5" />
                        Personalizables
                    </label>
                    @if ($hasActiveFilters)
                        <button type="button" wire:click="clearFilters" class="button-secondary mt-3 w-full">
                            Limpiar filtros
                        </button>
                    @endif
                </div>
                    </div>
                </aside>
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
