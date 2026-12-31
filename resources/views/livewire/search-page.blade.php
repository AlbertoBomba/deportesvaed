<div>
    <x-page-hero compact image="images/home/equipamiento-deportivo-atardecer.webp"
        :eyebrow="$term !== '' ? 'Encuentra lo que te mueve' : 'Equipación para tu día a día'"
        :title="$term !== '' ? 'Tu búsqueda' : 'La colección'">
        <x-slot:crumbs>
            <a href="{{ route('home') }}" wire:navigate>Inicio</a><span aria-hidden="true">/</span><span class="text-white" aria-current="page">La colección</span>
        </x-slot:crumbs>
        @if ($term !== '')
            <x-slot:description><p>Resultados para <strong class="text-white">«{{ $term }}»</strong></p></x-slot:description>
        @endif
        <form action="{{ route('search.view') }}" class="relative" role="search">
            <input type="hidden" name="perPage" value="{{ $perPage }}" />
            <label for="catalog-search" class="sr-only">Buscar en el catálogo</label>
            <input id="catalog-search" type="search" name="term" value="{{ $term }}" maxlength="200" placeholder="Busca por producto, categoría o referencia" class="h-15 w-full rounded-full border-2 border-transparent bg-white pr-16 pl-6 text-base text-ink focus:border-accent" />
            <button type="submit" class="absolute top-2 right-2 flex size-11 items-center justify-center rounded-full bg-accent text-white hover:bg-ink" aria-label="Buscar productos"><x-store-icon name="search" /></button>
        </form>
    </x-page-hero>

    <section class="store-container py-8 lg:py-12" aria-label="Resultados">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <p class="text-sm font-bold" role="status">{{ $results->total() }} {{ $results->total() === 1 ? 'producto' : 'productos' }}</p>
            <x-products-per-page />
        </div>
        <div class="mt-7 grid items-start gap-6 lg:grid-cols-[18rem_minmax(0,1fr)] xl:gap-8">
            <x-product-filters :brands="$brands" :option-groups="$optionGroups" :has-active-filters="$hasActiveFilters" />
            <div class="min-w-0">
                <div class="grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-3 2xl:grid-cols-4" wire:loading.class="opacity-60">
                    @forelse ($results as $result)
                        <x-product-card :product="$result" />
                    @empty
                        <div class="empty-state">
                            <x-store-icon name="search" class="size-12 text-accent" />
                            <h2 class="panel-title text-ink">No hemos encontrado productos.</h2>
                            <p class="max-w-sm text-sm leading-6">Prueba con otro nombre, categoría o referencia. Tu próxima equipación puede estar a una búsqueda de distancia.</p>
                            @if ($hasActiveFilters)
                                <button type="button" wire:click="clearFilters" class="button-primary">Limpiar filtros</button>
                            @endif
                            @if ($term !== '')
                                <a class="button-primary" href="{{ route('search.view') }}" wire:navigate>Ver toda la colección <x-store-icon /></a>
                            @endif
                        </div>
                    @endforelse
                </div>
                @if ($results->hasPages())
                    <div class="mt-10">{{ $results->links() }}</div>
                @endif
            </div>
        </div>
    </section>
</div>
