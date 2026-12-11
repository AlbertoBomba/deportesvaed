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
        @isset($content['local_description'])
            <p class="mt-5 max-w-xl text-sm leading-7 text-white/90 sm:text-base">{{ $content['local_description'] }}</p>
        @endisset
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
                <p class="text-xs font-medium text-muted" role="status">
                    {{ $products->total() }} {{ $products->total() === 1 ? 'producto' : 'productos' }}
                </p>
            @endif
        </div>

        @if ($collection)
            <div class="mt-7 rounded-2xl border border-ink/10 bg-[#eeeee8]/60 p-4 sm:p-6">
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label for="category-sort" class="mb-2 block text-xs font-bold text-ink">Ordenar por</label>
                        <select id="category-sort" wire:model.live="sort" class="min-h-11 w-full rounded-lg border border-ink/15 bg-white px-3 text-sm">
                            <option value="newest">Más recientes</option>
                            <option value="price_asc">Precio: de menor a mayor</option>
                            <option value="price_desc">Precio: de mayor a menor</option>
                            <option value="name_asc">Nombre: A-Z</option>
                            <option value="name_desc">Nombre: Z-A</option>
                        </select>
                    </div>

                    @if ($brands->isNotEmpty())
                        <div>
                            <label for="category-brand" class="mb-2 block text-xs font-bold text-ink">Marca</label>
                            <select id="category-brand" wire:model.live="brand" class="min-h-11 w-full rounded-lg border border-ink/15 bg-white px-3 text-sm">
                                <option value="">Todas las marcas</option>
                                @foreach ($brands as $brandOption)
                                    <option value="{{ $brandOption->id }}">{{ $brandOption->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div>
                        <span class="mb-2 block text-xs font-bold text-ink">Precio</span>
                        <div class="flex gap-2">
                            <label class="sr-only" for="category-min-price">Precio mínimo</label>
                            <input id="category-min-price" type="number" min="0" max="100000" step="0.01" inputmode="decimal" placeholder="Mín." wire:model.live.debounce.500ms="minPrice" class="min-h-11 w-full min-w-0 rounded-lg border border-ink/15 bg-white px-3 text-sm" />
                            <label class="sr-only" for="category-max-price">Precio máximo</label>
                            <input id="category-max-price" type="number" min="0" max="100000" step="0.01" inputmode="decimal" placeholder="Máx." wire:model.live.debounce.500ms="maxPrice" class="min-h-11 w-full min-w-0 rounded-lg border border-ink/15 bg-white px-3 text-sm" />
                        </div>
                        @error('minPrice')<p class="mt-1 text-xs text-accent">{{ $message }}</p>@enderror
                        @error('maxPrice')<p class="mt-1 text-xs text-accent">{{ $message }}</p>@enderror
                    </div>

                    @foreach ($optionGroups as $optionGroup)
                        <div>
                            <label for="category-option-{{ $optionGroup['id'] }}" class="mb-2 block text-xs font-bold text-ink">{{ $optionGroup['name'] }}</label>
                            <select id="category-option-{{ $optionGroup['id'] }}" wire:model.live="optionFilters.{{ $optionGroup['id'] }}" class="min-h-11 w-full rounded-lg border border-ink/15 bg-white px-3 text-sm">
                                <option value="">Todas las opciones</option>
                                @foreach ($optionGroup['values'] as $optionValue)
                                    <option value="{{ $optionValue['id'] }}">{{ $optionValue['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                </div>

                <div class="mt-5 flex flex-wrap items-center gap-x-6 gap-y-3 border-t border-ink/10 pt-4">
                    <label class="inline-flex items-center gap-2 text-xs font-medium text-ink">
                        <input type="checkbox" wire:model.live="availableOnly" class="size-4 rounded border-ink/30 text-accent focus:ring-accent" />
                        Solo disponibles
                    </label>
                    <label class="inline-flex items-center gap-2 text-xs font-medium text-ink">
                        <input type="checkbox" wire:model.live="offersOnly" class="size-4 rounded border-ink/30 text-accent focus:ring-accent" />
                        Solo ofertas
                    </label>
                    <label class="inline-flex items-center gap-2 text-xs font-medium text-ink">
                        <input type="checkbox" wire:model.live="personalizableOnly" class="size-4 rounded border-ink/30 text-accent focus:ring-accent" />
                        Personalizables
                    </label>
                    @if ($hasActiveFilters)
                        <button type="button" wire:click="clearFilters" class="ml-auto text-xs font-bold text-accent underline underline-offset-4">
                            Limpiar filtros
                        </button>
                    @endif
                </div>
            </div>
        @endif

        <div class="mt-8 grid grid-cols-2 gap-x-4 gap-y-9 md:grid-cols-3 lg:grid-cols-4 lg:gap-x-6" wire:loading.class="opacity-60">
            @forelse ($products as $product)
                <x-product-card :product="$product" />
            @empty
                <div class="empty-state col-span-full">
                    <x-store-icon name="{{ $hasActiveFilters ? 'search' : 'bag' }}" class="size-9" />
                    @if ($hasActiveFilters)
                        <p>No hay productos que coincidan con estos filtros.</p>
                        <button type="button" wire:click="clearFilters" class="button-secondary">Limpiar filtros</button>
                    @else
                        <p>Estamos preparando nuestra selección de {{ $content['name'] }}.</p>
                    @endif
                </div>
            @endforelse
        </div>

        @if ($products->hasPages())
            <div class="border-t border-ink/10 pt-6 pb-2">
                {{ $products->links() }}
            </div>
        @endif
    </section>
</div>
