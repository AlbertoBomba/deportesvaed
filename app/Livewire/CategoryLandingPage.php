<?php

namespace App\Livewire;

use App\Support\ProductPersonalization;
use App\Support\StorefrontCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Lunar\Facades\StorefrontSession;
use Lunar\Models\Brand;
use Lunar\Models\Collection;
use Lunar\Models\Currency;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductOptionValue;
use Lunar\Models\ProductVariant;

class CategoryLandingPage extends Component
{
    use WithPagination;

    private const CATEGORIES = [
        'futbol' => [
            'name' => 'Fútbol',
            'title' => 'Equipación y ropa de fútbol',
            'description' => 'Descubre nuestra selección de ropa y equipación de fútbol para entrenar y disfrutar de cada partido.',
            'image' => 'images/category-football-pexels-38259022.jpg',
        ],
        'padel' => [
            'name' => 'Pádel',
            'title' => 'Ropa de pádel personalizada en Toledo',
            'description' => 'Equipación de pádel personalizada para escuelas y clubes de toda la provincia de Toledo, con atención personal para tu proyecto.',
            'image' => 'images/category-padel-pexels-35248374.jpg',
            'local_description' => 'Desde La Puebla de Montalbán atendemos a escuelas y clubes de pádel de toda la provincia de Toledo. Te ayudamos a elegir ropa personalizable para que tu equipo tenga una imagen propia, con atención por teléfono, videollamada o reuniones presenciales.',
        ],
        'atletismo' => [
            'name' => 'Atletismo',
            'title' => 'Ropa y equipación de atletismo',
            'description' => 'Descubre nuestra selección de ropa y equipación de atletismo para entrenar y avanzar a tu propio ritmo.',
            'image' => 'images/category-athletics-pexels-8533790.jpg',
        ],
        'baloncesto' => [
            'name' => 'Baloncesto',
            'title' => 'Ropa y equipación de baloncesto',
            'description' => 'Descubre nuestra selección de ropa y equipación de baloncesto para entrenar y disfrutar de la pista.',
            'image' => 'images/category-basketball-pexels-974498.jpg',
        ],
        'personalizacion' => [
            'name' => 'Personalización',
            'title' => 'Equipación deportiva personalizada en Toledo',
            'description' => 'Ropa deportiva personalizable para escuelas y clubes de pádel y otros deportes en toda la provincia de Toledo.',
            'image' => 'images/category-customization-pexels-33650428.jpg',
            'local_description' => 'Trabajamos desde La Puebla de Montalbán con escuelas deportivas y clubes de la provincia de Toledo. Cuéntanos lo que necesita tu equipo y recibe atención personalizada por teléfono, videollamada o reuniones presenciales.',
        ],
    ];

    #[Locked]
    public string $category;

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

    public function mount(string $category): void
    {
        abort_unless(isset(self::CATEGORIES[$category]), 404);

        $this->category = $category;
    }

    public function updated(string $property, mixed $value): void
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

    public function render(): View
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

        $content = self::CATEGORIES[$this->category];
        $collection = StorefrontCatalog::collections()->get()
            ->keyBy(fn (Collection $collection): string => Str::slug((string) $collection->translateAttribute('name')))
            ->get($this->category);

        $currency = StorefrontSession::getCurrency();
        $visibleProducts = fn (): Builder => StorefrontCatalog::products()
            ->whereHas('collections', fn (Builder $query) => $query->whereKey($collection?->id));

        $brands = $collection
            ? Brand::query()
                ->whereHas('products', fn (Builder $query) => $query->whereIn(
                    $query->getModel()->getQualifiedKeyName(),
                    $visibleProducts()->select((new Product)->getQualifiedKeyName())
                ))
                ->orderBy('name')
                ->get()
            : collect();

        $optionGroups = $collection
            ? ProductOptionValue::query()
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
                ->values()
            : collect();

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

        $products = $query->paginate(12);
        $hasActiveFilters = $this->brand !== ''
            || $this->minPrice !== ''
            || $this->maxPrice !== ''
            || $this->availableOnly
            || $this->offersOnly
            || $this->personalizableOnly
            || collect($this->optionFilters)->contains(fn ($value): bool => $value !== '' && $value !== null);

        return view('livewire.category-landing-page', compact('content', 'collection', 'products', 'brands', 'optionGroups', 'hasActiveFilters'))
            ->layout('layouts.storefront', [
                'title' => $content['title'].' | '.config('app.name'),
                'description' => $content['description'],
                'canonical' => route('category.view', $this->category),
            ])
            ->title($content['title'].' | '.config('app.name'));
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
