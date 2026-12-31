@props(['product'])

@php
    $isPersonalizable = \App\Support\ProductPersonalization::available($product);
    $brandName = $product->brand?->name;
    $hasStock = $product->variants->contains(fn ($variant): bool => $variant->canBeFulfilledAtQuantity(1));

    // Comprobamos si alguna variante tiene descuento real para mostrar etiqueta
    $hasDiscount = $product->variants->contains(function ($variant) {
        $price = \App\Support\StorefrontCatalog::price($variant);
        return $price && $price->compare_price?->value > $price->price?->value;
    });
@endphp

<a class="group flex h-full min-w-0 flex-col overflow-hidden rounded-2xl border border-ink/10 bg-white transition-all duration-300 hover:border-accent hover:shadow-xl hover:shadow-ink/10 motion-safe:hover:-translate-y-1"
    href="{{ route('product.view', $product->defaultUrl->slug) }}" wire:navigate>
    <div class="relative isolate aspect-square w-full overflow-hidden bg-[#eeeee8] sm:aspect-[4/5]">
        <span class="absolute inset-y-0 -right-12 -z-10 w-20 -skew-x-12 bg-accent/15 transition-colors duration-500 group-hover:bg-accent/60" aria-hidden="true"></span>
        <div class="absolute top-2 left-2 z-10 flex flex-wrap gap-1 sm:top-3 sm:left-3 sm:gap-1.5">
            @if ($isPersonalizable)
                <span class="inline-flex items-center gap-1.5 rounded-full bg-ink px-2.5 py-1 text-[10px] font-bold text-white sm:text-[11px]"><x-store-icon name="shirt" class="size-3.5" /> Personalizable</span>
            @endif
            @if ($hasDiscount)
                <span class="rounded-full bg-accent px-2.5 py-1 text-[10px] font-bold text-white sm:text-[11px]">Oferta</span>
            @endif
        </div>

        @if ($product->thumbnail)
            <img class="h-full w-full object-contain p-4 mix-blend-multiply motion-safe:transition-transform motion-safe:duration-500 motion-safe:group-hover:scale-105 sm:p-6"
                src="{{ $product->thumbnail->getAvailableUrl(['medium']) }}"
                alt="{{ $product->translateAttribute('name') }}"
                loading="lazy" width="480" height="600" />
        @else
            <div class="flex h-full flex-col items-center justify-center gap-2 text-muted">
                <x-store-icon name="shirt" class="size-14 opacity-40" />
                <span class="text-xs">Imagen no disponible</span>
            </div>
        @endif
    </div>

    <div class="flex flex-1 flex-col justify-between gap-4 p-3.5 sm:p-5">
        <div class="min-w-0">
            @if ($brandName)
                <p class="truncate text-xs font-bold text-muted">{{ $brandName }}</p>
            @endif
            <h3 class="mt-1 line-clamp-3 text-sm leading-tight font-black tracking-tight uppercase italic transition-colors group-hover:text-accent sm:text-lg">
                {{ $product->translateAttribute('name') }}
            </h3>
        </div>
        <div class="flex items-end justify-between gap-3">
            <div class="min-w-0">
                <span class="sr-only">Precio: </span>
                <x-product-price class="text-base font-black tabular-nums sm:text-xl" :product="$product" />
            </div>
            <span class="hidden size-10 shrink-0 items-center justify-center rounded-full bg-ink text-white transition-colors group-hover:bg-accent sm:flex" aria-hidden="true"><x-store-icon class="size-4" /></span>
        </div>
        @unless ($hasStock)
            <span class="button-secondary w-full text-center text-xs sm:text-sm">Pedir presupuesto</span>
        @endunless
    </div>
</a>
