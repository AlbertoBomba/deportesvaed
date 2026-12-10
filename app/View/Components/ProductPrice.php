<?php

namespace App\View\Components;

use App\Support\StorefrontCatalog;
use Illuminate\View\Component;
use Illuminate\View\View;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;

class ProductPrice extends Component
{
    public ?Price $price = null;

    public ?Price $minPrice = null;

    public ?Price $maxPrice = null;

    public bool $hasRange = false;

    public ?ProductVariant $variant = null;

    /**
     * Create a new component instance.
     */
    public function __construct(?Product $product = null, ?ProductVariant $variant = null)
    {
        $this->variant = $variant;
        $purchasable = $variant ?? $product?->variants->first();

        if ($purchasable) {
            $this->price = StorefrontCatalog::price($purchasable);
        }

        // Si le pasamos un $product (por ejemplo, en el catálogo o antes de elegir variante)
        // revisamos si sus variantes tienen precios distintos entre sí
        if ($product && $product->variants->count() > 1) {
            $prices = $product->variants
                ->map(fn ($v) => StorefrontCatalog::price($v))
                ->filter();

            if ($prices->count() > 1) {
                $min = $prices->sortBy('price.value')->first();
                $max = $prices->sortByDesc('price.value')->first();

                if ($min && $max && $min->price->value !== $max->price->value) {
                    $this->minPrice = $min;
                    $this->maxPrice = $max;
                    $this->hasRange = true;
                }
            }
        }
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View
    {
        return view('components.product-price');
    }
}
