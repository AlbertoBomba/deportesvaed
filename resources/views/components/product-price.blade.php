<span {{ $attributes->merge(['class' => 'inline-flex flex-col']) }}>
    @if ($hasRange && $minPrice && $maxPrice)
        {{-- CASO 1: Variantes con distinto precio (muestra rango y oculta tachado/ahorro) --}}
        <span class="inline-flex flex-wrap items-baseline gap-1">
            <span>
                {{ $minPrice->priceIncTax()->formatted() }} - {{ $maxPrice->priceIncTax()->formatted() }}
            </span>
        </span>

        <span class="text-xs font-normal text-muted">
            {{ $minPrice->priceExTax()->formatted() }} - {{ $maxPrice->priceExTax()->formatted() }} sin IVA
        </span>
    @elseif ($price)
        {{-- CASO 2: Precio único o variante específica seleccionada --}}
        @php
            $priceInc = $price->priceIncTax();
            $compareInc = $price->compare_price?->value > 0 ? $price->comparePriceIncTax() : null;
        @endphp

        <span class="inline-flex flex-wrap items-baseline gap-2">

            <span>
                {{ $priceInc->formatted() }}
            </span>
            @if ($compareInc && $compareInc->value > $priceInc->value)
                <span class="text-sm font-normal text-muted line-through">
                    Antes: {{ $compareInc->formatted() }}
                </span>
                <span class="text-sm font-normal text-emerald-600">
                    ({{ number_format($compareInc->decimal - $priceInc->decimal, 2, ',', '.') }} € de ahorro)
                </span>
            @endif
        </span>

        <span class="text-xs font-normal text-muted">
            {{ $price->priceExTax()->formatted() }} sin IVA
        </span>
    @else
        Precio no disponible
    @endif
</span>
