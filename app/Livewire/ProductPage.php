<?php

namespace App\Livewire;

use App\Support\ProductPersonalization;
use App\Support\StorefrontCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class ProductPage extends Component
{
    public Product $product;

    /**
     * The selected option values.
     */
    public array $selectedOptionValues = [];

    public function mount(string $slug): void
    {
        $this->product = StorefrontCatalog::products()
            ->whereHas('defaultUrl', fn (Builder $query) => $query->where('slug', $slug))
            ->with(['media', 'variants.images', 'variants.values.option'])
            ->firstOrFail();

        $this->selectedOptionValues = $this->product->variants->first()?->values
            ->pluck('id', 'product_option_id')->all() ?? [];
    }

    /**
     * Computed property to get variant.
     */
    public function getVariantProperty(): ?ProductVariant
    {
        return $this->product->variants->first(function (ProductVariant $variant) {
            return $variant->values->pluck('id')->sort()->values()->all()
                === collect($this->selectedOptionValues)->map(fn ($value) => (int) $value)->sort()->values()->all();
        });
    }

    /**
     * Computed property to return all available option values.
     */
    public function getProductOptionValuesProperty(): Collection
    {
        return $this->product->variants->pluck('values')->flatten();
    }

    /**
     * Computed propert to get available product options with values.
     */
    public function getProductOptionsProperty(): Collection
    {
        return $this->productOptionValues->unique('id')->groupBy('product_option_id')
            ->map(function ($values) {
                return [
                    'option' => $values->first()->option,
                    'values' => $values,
                ];
            })->values();
    }

    #[On('personalization-color-changed')]
    public function showPersonalizationVariant(int $variantId): void
    {
        $variant = $this->product->variants->firstWhere('id', $variantId);

        if ($variant && ProductPersonalization::available($this->product)) {
            $this->selectedOptionValues = $variant->values->pluck('id', 'product_option_id')->all();
        }
    }

    /**
     * Return all images for the product.
     */
    public function getImagesProperty(): Collection
    {
        return $this->product->media->sortBy('order_column');
    }

    /**
     * Computed property to return current image.
     */
    public function getImageProperty(): ?Media
    {
        if ($this->variant?->images->isNotEmpty()) {
            return $this->variant->images->first();
        }

        if ($primary = $this->images->first(fn ($media) => $media->getCustomProperty('primary'))) {
            return $primary;
        }

        return $this->images->first();
    }

    public function getDescriptionProperty(): string
    {
        $description = $this->product->translateAttribute('description');

        if (! is_string($description) || trim($description) === '') {
            return 'Prepárate para tu próximo objetivo. Selecciona las opciones disponibles y añade el producto a tu bolsa.';
        }

        return (new HtmlSanitizer(
            (new HtmlSanitizerConfig)->allowSafeElements()
        ))->sanitize($description);
    }

    public function render(): View
    {
        abort_unless(StorefrontCatalog::products()->whereKey($this->product->id)->exists(), 404);

        $name = $this->product->translateAttribute('name');
        $description = trim(preg_replace('/\s+/', ' ', strip_tags($this->description))) ?: 'Compra '.$name.' y encuentra equipación deportiva en '.config('app.name').'.';
        $image = $this->image?->getAvailableUrl(['large', 'medium']);
        $price = $this->variant ? StorefrontCatalog::price($this->variant) : null;
        $jsonLd = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $name,
            'description' => $description,
            'sku' => $this->variant?->sku,
            'url' => route('product.view', $this->product->defaultUrl->slug),
        ];

        if ($image) {
            $jsonLd['image'] = $image;
        }

        if ($price) {
            $jsonLd['offers'] = [
                '@type' => 'Offer',
                'url' => route('product.view', $this->product->defaultUrl->slug),
                'priceCurrency' => $price->currency->code,
                'price' => number_format($price->price->value / $price->currency->factor, 2, '.', ''),
                'availability' => $this->variant->canBeFulfilledAtQuantity(1)
                    ? 'https://schema.org/InStock'
                    : 'https://schema.org/OutOfStock',
                'itemCondition' => 'https://schema.org/NewCondition',
            ];
        }

        return view('livewire.product-page')->layout('layouts.storefront', [
            'title' => $name.' | '.config('app.name'),
            'description' => mb_strimwidth($description, 0, 160, '...'),
            'canonical' => route('product.view', $this->product->defaultUrl->slug),
            'image' => $image,
            'type' => 'product',
            'jsonLd' => $jsonLd,
        ]);
    }
}
