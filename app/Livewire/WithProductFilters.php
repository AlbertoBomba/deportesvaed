<?php

namespace App\Livewire;

use App\Support\ProductPersonalization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Lunar\Facades\StorefrontSession;
use Lunar\Models\Brand;
use Lunar\Models\Currency;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductOptionValue;
use Lunar\Models\ProductVariant;

trait WithProductFilters
{
    use WithProductPagination;

    #[Url]
    public string $sort = 'newest';

    #[Url]
    public string $brand = '';

    #[Url]
    public string $minPrice = '';

    #[Url]
    public string $maxPrice = '';

    #[Url]
    public bool $availableOnly = false;

    #[Url]
    public bool $offersOnly = false;

    #[Url]
    public bool $personalizableOnly = false;

    #[Url]
    public array $optionFilters = [];

    public function updatedWithProductFilters(string $property, mixed $value): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset([
            'sort',
            'brand',
            'minPrice',
            'maxPrice',
            'availableOnly',
            'offersOnly',
            'personalizableOnly',
            'optionFilters',
        ]);
        $this->resetPage();
    }

    /**
     * @return array{products: LengthAwarePaginator, brands: Collection, optionGroups: Collection, hasActiveFilters: bool}
     */
    protected function productListingData(Builder $baseQuery): array
    {
        $this->validate([
            'sort' => ['string', Rule::in(['newest', 'price_asc', 'price_desc', 'name_asc', 'name_desc'])],
            'brand' => ['string', 'nullable'],
            'minPrice' => ['string', 'nullable', 'numeric', 'min:0', 'max:100000'],
            'maxPrice' => ['string', 'nullable', 'numeric', 'min:0', 'max:100000'],
            'availableOnly' => ['boolean'],
            'offersOnly' => ['boolean'],
            'personalizableOnly' => ['boolean'],
            'optionFilters' => ['array'],
            'optionFilters.*' => ['nullable', 'integer', 'min:1'],
        ]);

        if ($this->minPrice !== '' && $this->maxPrice !== '' && (float) $this->minPrice > (float) $this->maxPrice) {
            throw ValidationException::withMessages([
                'maxPrice' => 'El precio máximo debe ser igual o superior al mínimo.',
            ]);
        }

        $currency = StorefrontSession::getCurrency();
        $visibleProducts = fn (): Builder => clone $baseQuery;
        $brands = Brand::query()
            ->whereHas('products', fn (Builder $query) => $query->whereIn(
                $query->getModel()->getQualifiedKeyName(),
                $visibleProducts()->select((new Product)->getQualifiedKeyName())
            ))
            ->orderBy('name')
            ->get();

        $optionGroups = ProductOptionValue::query()
            ->whereHas('variants.product', fn (Builder $query) => $query->whereIn(
                $query->getModel()->getQualifiedKeyName(),
                $visibleProducts()->select((new Product)->getQualifiedKeyName())
            ))
            ->with('option')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (ProductOptionValue $value): string => Str::lower(Str::squish(
                $value->option->translate('label') ?: $value->option->translate('name')
            )))
            ->map(function (EloquentCollection $values): array {
                $option = $values->first()->option;

                return [
                    'id' => $option->id,
                    'option_ids' => $values->pluck('product_option_id')->unique()->all(),
                    'name' => $option->translate('label') ?: $option->translate('name'),
                    'values' => $values
                        ->groupBy(fn (ProductOptionValue $value): string => Str::lower(Str::squish(
                            (string) $value->translate('name')
                        )))
                        ->map(fn (EloquentCollection $values): array => [
                            'id' => $values->first()->id,
                            'ids' => $values->modelKeys(),
                            'name' => $values->first()->translate('name'),
                        ])
                        ->sortBy('name')
                        ->values(),
                ];
            })
            ->values();

        $query = $visibleProducts();

        if ($this->brand !== '') {
            $query->where('brand_id', $this->brand);
        }

        $priceFactor = 10 ** $currency->decimal_places;
        $minimumPrice = $this->minPrice === '' ? null : (int) round((float) $this->minPrice * $priceFactor);
        $maximumPrice = $this->maxPrice === '' ? null : (int) round((float) $this->maxPrice * $priceFactor);

        if ($minimumPrice !== null || $maximumPrice !== null) {
            $query->whereHas('prices', function (Builder $query) use ($currency, $minimumPrice, $maximumPrice): void {
                $this->constrainPrices($query, $currency);
                $priceColumn = $query->getModel()->qualifyColumn('price');
                $query->when($minimumPrice !== null, fn (Builder $query) => $query->where($priceColumn, '>=', $minimumPrice));
                $query->when($maximumPrice !== null, fn (Builder $query) => $query->where($priceColumn, '<=', $maximumPrice));
            });
        }

        if ($this->availableOnly) {
            $query->whereHas('variants', fn (Builder $query) => $query->where(function (Builder $query): void {
                $query->where('purchasable', 'always')
                    ->orWhere('stock', '>', 0)
                    ->orWhere(fn (Builder $query) => $query->where('purchasable', '!=', 'in_stock')
                        ->where('backorder', '>', 0));
            }));
        }

        if ($this->offersOnly) {
            $query->whereHas('prices', function (Builder $query) use ($currency): void {
                $this->constrainPrices($query, $currency);
                $query->whereNotNull($query->getModel()->qualifyColumn('compare_price'))
                    ->whereColumn(
                        $query->getModel()->qualifyColumn('compare_price'),
                        '>',
                        $query->getModel()->qualifyColumn('price')
                    );
            });
        }

        if ($this->personalizableOnly) {
            $query->where(function (Builder $query): void {
                foreach (array_column(ProductPersonalization::OPTIONS, 'handle') as $handle) {
                    $query->orWhere("attribute_data->{$handle}->value", true);
                }
            });
        }

        foreach ($this->optionFilters as $optionId => $valueId) {
            if ($valueId === '' || $valueId === null) {
                continue;
            }

            $optionGroup = $optionGroups->first(
                fn (array $group): bool => in_array((int) $optionId, $group['option_ids'], true)
            );
            $optionValue = $optionGroup
                ? $optionGroup['values']->first(fn (array $value): bool => in_array((int) $valueId, $value['ids'], true))
                : null;

            $query->whereHas('variants.values', fn (Builder $query) => $query
                ->whereKey($optionValue['ids'] ?? []));
        }

        $priceSortQuery = Price::query()
            ->select('price')
            ->whereIn('priceable_id', ProductVariant::query()
                ->select('id')
                ->whereColumn('product_id', (new Product)->getQualifiedKeyName()))
            ->where('priceable_type', (new ProductVariant)->getMorphClass());
        $this->constrainPrices($priceSortQuery, $currency);
        $priceSortQuery->orderBy('price')->limit(1);

        match ($this->sort) {
            'price_asc' => $query
                ->orderByRaw('COALESCE(('.$priceSortQuery->toSql().'), '.PHP_INT_MAX.') asc', $priceSortQuery->getBindings())
                ->orderByDesc('id'),
            'price_desc' => $query
                ->orderByRaw('COALESCE(('.$priceSortQuery->toSql().'), 0) desc', $priceSortQuery->getBindings())
                ->orderByDesc('id'),
            'name_asc' => $query->orderBy('attribute_data->name->value')->orderByDesc('id'),
            'name_desc' => $query->orderByDesc('attribute_data->name->value')->orderByDesc('id'),
            default => $query->latest('id'),
        };

        $products = $this->paginateProducts($query);
        $hasActiveFilters = $this->brand !== ''
            || $this->minPrice !== ''
            || $this->maxPrice !== ''
            || $this->availableOnly
            || $this->offersOnly
            || $this->personalizableOnly
            || collect($this->optionFilters)->contains(fn ($value): bool => $value !== '' && $value !== null);

        return compact('products', 'brands', 'optionGroups', 'hasActiveFilters');
    }

    private function constrainPrices(Builder $query, Currency $currency): void
    {
        $customerGroupIds = StorefrontSession::getCustomerGroups()->pluck('id');
        $price = $query->getModel();

        $query->where($price->qualifyColumn('currency_id'), $currency->id)
            ->where($price->qualifyColumn('min_quantity'), '<=', 1)
            ->where(fn (Builder $query) => $query->whereNull($price->qualifyColumn('customer_group_id'))
                ->when($customerGroupIds->isNotEmpty(), fn (Builder $query) => $query->orWhereIn(
                    $price->qualifyColumn('customer_group_id'),
                    $customerGroupIds
                )));
    }
}
