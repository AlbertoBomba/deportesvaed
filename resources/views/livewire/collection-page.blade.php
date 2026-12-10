<section class="store-container py-8 sm:py-12">
    {{-- Ruta de navegación --}}
    <nav class="flex flex-wrap items-center gap-2 text-xs font-medium text-muted" aria-label="Ruta de navegación">
        <a href="{{ route('home') }}" wire:navigate class="transition-colors hover:text-accent">Inicio</a>
        <span aria-hidden="true">/</span>
        <a href="{{ route('search.view') }}" wire:navigate class="transition-colors hover:text-accent">Catálogo</a>
        <span aria-hidden="true">/</span>
        <span class="font-semibold text-ink" aria-current="page">{{ $this->collection->translateAttribute('name') }}</span>
    </nav>

    {{-- Cabecera deportiva de la colección --}}
    <div class="mt-6 rounded-2xl border border-ink/10 bg-[#eeeee8]/60 p-6 sm:p-8 lg:p-10">
        <div class="flex flex-col justify-between gap-6 md:flex-row md:items-end">
            <div class="max-w-2xl">
                <div class="inline-flex items-center gap-2 rounded-md bg-ink px-2.5 py-1 text-[10px] font-bold tracking-widest text-white uppercase">
                    <span class="size-1.5 rounded-full bg-accent"></span>
                    <span>Encuentra tu próxima equipación</span>
                </div>

                <h1 class="mt-4 text-3xl leading-none font-black tracking-tight text-ink uppercase sm:text-5xl">
                    {{ $this->collection->translateAttribute('name') }}
                </h1>

                @if ($this->collection->translateAttribute('description'))
                    <div class="mt-3 text-sm leading-relaxed text-muted">
                        {!! $this->collection->translateAttribute('description') !!}
                    </div>
                @endif
            </div>

            {{-- Contador técnico de productos --}}
            <div class="shrink-0 self-start md:self-end">
                <span class="inline-flex items-center gap-2 rounded-xl border border-ink/10 bg-white px-4 py-2.5 text-xs font-bold text-ink shadow-sm">
                    <span class="size-2 rounded-full bg-accent"></span>
                    <span>
                        {{ $products->total() }} {{ $products->total() === 1 ? 'producto disponible' : 'productos disponibles' }}
                    </span>
                </span>
            </div>
        </div>
    </div>

    {{-- Cuadrícula de productos --}}
    <div class="grid grid-cols-1 gap-5 py-9 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 lg:gap-6">
        @forelse($products as $product)
            <x-product-card :product="$product" />
        @empty
            <div class="col-span-full flex flex-col items-center justify-center rounded-2xl border border-ink/10 bg-white px-6 py-16 text-center shadow-sm">
                <div class="flex size-16 items-center justify-center rounded-2xl bg-[#eeeee8] text-ink">
                    <x-store-icon name="bag" class="size-8 opacity-70" />
                </div>
                <span class="mt-5 inline-flex items-center gap-1.5 rounded-md bg-ink px-2.5 py-1 text-[10px] font-bold tracking-widest text-white uppercase">
                    <span class="size-1.5 rounded-full bg-accent"></span>
                    Próximamente
                </span>
                <h2 class="mt-3 text-xl font-extrabold tracking-tight text-ink">
                    Esta colección está calentando motores
                </h2>
                <p class="mt-1.5 max-w-md text-sm text-muted">
                    Todavía no hay productos publicados en esta categoría. Explora el resto de nuestro catálogo deportivo.
                </p>
                <a class="mt-6 inline-flex items-center gap-2 rounded-xl bg-ink px-5 py-3 text-xs font-bold tracking-wider text-white uppercase transition-colors hover:bg-accent"
                    href="{{ route('search.view') }}" wire:navigate>
                    <span>Explorar otros productos</span>
                    <x-store-icon class="size-4" />
                </a>
            </div>
        @endforelse
    </div>

    {{-- Paginación --}}
    @if ($products->hasPages())
        <div class="border-t border-ink/10 pt-6 pb-8">
            {{ $products->links() }}
        </div>
    @endif
</section>
