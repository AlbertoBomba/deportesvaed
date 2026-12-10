@props(['product'])

@php
    $isPersonalizable = \App\Support\ProductPersonalization::available($product);
    $brandName = $product->brand?->name;

    // Comprobamos si alguna variante tiene descuento real para mostrar etiqueta
    $hasDiscount = $product->variants->contains(function ($variant) {
        $price = \App\Support\StorefrontCatalog::price($variant);
        return $price && $price->compare_price?->value > $price->price?->value;
    });
@endphp

<a class="group flex h-full min-w-0 flex-col rounded-xl border border-ink/10 bg-white p-1.5 transition-all duration-300 hover:-translate-y-1 hover:border-ink/25 hover:shadow-lg hover:shadow-ink/5 sm:rounded-2xl sm:p-2.5"
    href="{{ route('product.view', $product->defaultUrl->slug) }}" wire:navigate>

    {{-- CONTENEDOR DE IMAGEN --}}
    <div class="relative aspect-[4/5] w-full overflow-hidden rounded-lg bg-[#eeeee8] sm:rounded-xl">
        {{-- Etiquetas superiores (Personalizable / Oferta) --}}
        <div class="absolute top-2 left-2 z-10 flex flex-wrap gap-1 sm:top-2.5 sm:left-2.5 sm:gap-1.5">
            @if ($isPersonalizable)
                <span class="inline-flex items-center gap-1 rounded bg-ink px-1.5 py-0.5 text-[9px] font-bold tracking-wider text-white uppercase shadow-sm sm:rounded-md sm:px-2 sm:py-1 sm:text-[10px]">
                    <span class="size-1.5 rounded-full bg-accent"></span>
                    Personalizable
                </span>
            @endif

            @if ($hasDiscount)
                <span class="rounded bg-accent px-1.5 py-0.5 text-[9px] font-extrabold tracking-wider text-white uppercase shadow-sm sm:rounded-md sm:px-2 sm:py-1 sm:text-[10px]">
                    Oferta
                </span>
            @endif
        </div>

        @if ($product->thumbnail)
            <img class="h-full w-full object-contain p-3 mix-blend-multiply motion-safe:transition-transform motion-safe:duration-500 motion-safe:group-hover:scale-105 sm:p-5"
                src="{{ $product->thumbnail->getAvailableUrl(['medium']) }}"
                alt="{{ $product->translateAttribute('name') }}"
                loading="lazy" width="480" height="600" />
        @else
            <div class="flex h-full flex-col items-center justify-center gap-2 text-muted sm:gap-3">
                <x-store-icon name="bag" class="size-10 opacity-40 sm:size-12" />
                <span class="text-[11px] sm:text-xs">Imagen no disponible</span>
            </div>
        @endif

        {{-- Móvil: icono compacto para no tapar el producto --}}
        <span class="absolute right-2 bottom-2 flex size-8 items-center justify-center rounded-full bg-white/95 text-ink shadow-sm backdrop-blur-sm sm:hidden" aria-hidden="true">
            <x-store-icon class="size-3.5" />
        </span>

        {{-- Tablet/Escritorio: franja inferior deportiva completa --}}
        <div class="absolute inset-x-2.5 bottom-2.5 hidden items-center justify-between rounded-lg bg-white/95 px-3 py-2 text-xs font-bold text-ink shadow-sm backdrop-blur-sm transition-all duration-300 group-hover:bg-accent group-hover:text-white sm:flex">
            <span>{{ $isPersonalizable ? 'Configurar equipación' : 'Ver producto' }}</span>
            <x-store-icon class="size-4 transition-transform duration-300 group-hover:translate-x-0.5" />
        </div>
    </div>

    {{-- INFORMACIÓN DEL PRODUCTO --}}
    <div class="flex flex-1 flex-col justify-between px-1 pt-2.5 pb-1 sm:px-1.5 sm:pt-3.5">
        <div>
            @if ($brandName)
                <p class="truncate text-[10px] font-bold tracking-widest text-muted uppercase sm:text-[11px]">
                    {{ $brandName }}
                </p>
            @endif

            <h3 class="mt-0.5 line-clamp-2 text-xs leading-snug font-extrabold tracking-tight text-ink transition-colors group-hover:text-accent sm:mt-1 sm:text-sm">
                {{ $product->translateAttribute('name') }}
            </h3>
        </div>

        {{-- Bloque inferior de precio alineado siempre abajo --}}
        <div class="mt-2.5 border-t border-ink/10 pt-2 sm:mt-3 sm:pt-2.5">
            <span class="sr-only">Precio: </span>
            <x-product-price class="text-sm font-extrabold text-ink sm:text-base" :product="$product" />
        </div>
    </div>
</a>
