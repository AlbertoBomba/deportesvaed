<?php

namespace App\Livewire\Components;

use App\Models\DesignQuote;
use App\Support\DesignQuotes;
use App\Support\ProductPersonalization;
use App\Support\StorefrontCatalog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Lunar\DataTypes\Price;
use Lunar\Exceptions\Carts\CartException;
use Lunar\Facades\CartSession;
use Lunar\Facades\Taxes;
use Lunar\Models\Cart;
use Lunar\Models\CartLine;
use Lunar\Models\Contracts\Currency;
use Lunar\Models\ProductOption;
use Lunar\Models\ProductVariant;
use RuntimeException;
use Throwable;

class AddToCart extends Component
{
    use WithFileUploads;

    public const NO_RETURNS_MESSAGE = 'Acepta que los productos personalizados no admiten devolución.';

    /**
     * The purchasable model we want to add to the cart.
     */
    #[Locked]
    public ?ProductVariant $purchasable = null;

    /**
     * The quantity to add to cart.
     */
    public $quantity = 1;

    public array $selection = [];

    public string $playerName = '';

    public string $playerNumber = '';

    public array $images = [];

    public string $personalizationNotes = '';

    public bool $acceptsNoReturns = false;

    public bool $multipleGarments = false;

    public array $garments = [];

    #[Locked]
    public ?int $selectedColor = null;

    public bool $designMode = false;

    public array $designImages = [];

    public array $pendingDesignImages = [];

    public array $quoteGarments = [];

    public string $quoteName = '';

    public string $quoteEmail = '';

    public string $quotePhone = '';

    public string $quoteDescription = '';

    #[Locked]
    public ?int $submittedQuoteId = null;

    /**
     * Whether the current request submitted the form, so its errors are shown in a dialog.
     */
    protected bool $showErrorSummary = false;

    public function mount(): void
    {
        $this->selectedColor = $this->colorOption
            ? $this->purchasable->values->firstWhere('product_option_id', $this->colorOption->id)?->id
                ?? $this->colorValues->first()['value']->id
            : null;

        if ($this->personalizationOptions) {
            $this->startGarmentList();
        }
    }

    public function updatedImages(mixed $value, ?string $key): void
    {
        if ($key !== null) {
            $this->resetValidation('images.'.$key);
        }
    }

    public function updatedPendingDesignImages(): void
    {
        $this->resetValidation(['pendingDesignImages', 'pendingDesignImages.*']);
        if (! $this->pendingDesignImages) {
            return;
        }

        if (count($this->designImages) + count($this->pendingDesignImages) > 8) {
            $this->addError('pendingDesignImages', 'Puedes subir hasta 8 imágenes. Quita alguna antes de añadir más.');

            return;
        }

        $this->validate([
            'pendingDesignImages' => ['array', 'max:8'],
            'pendingDesignImages.*' => ['required', ...ProductPersonalization::imageRules()],
        ], [
            'pendingDesignImages.max' => 'Puedes subir hasta 8 imágenes.',
            'pendingDesignImages.*.image' => 'Cada imagen debe ser PNG o JPG.',
            'pendingDesignImages.*.mimes' => 'Cada imagen debe ser PNG o JPG.',
        ]);

        $this->designImages = array_merge($this->designImages, $this->pendingDesignImages);
        $this->pendingDesignImages = [];
        $this->resetValidation(['designImages', 'designImages.*']);
    }

    public function removeDesignImage(int $index): void
    {
        unset($this->designImages[$index]);
        $this->designImages = array_values($this->designImages);
        $this->resetValidation(['designImages', 'designImages.*']);
    }

    public function getAllVariantsProperty(): Collection
    {
        return $this->purchasable->product->variants()->with(['values.option', 'images', 'prices.currency'])->get();
    }

    public function getAvailableVariantsProperty(): Collection
    {
        if ($this->personalizationOptions && $this->colorOption) {
            return $this->allVariants->filter(fn (ProductVariant $variant): bool => $variant->values->contains('id', $this->selectedColor));
        }

        return $this->allVariants;
    }

    public function getColorOptionProperty(): ?ProductOption
    {
        return $this->allVariants
            ->flatMap(fn (ProductVariant $variant) => $variant->values)
            ->map(fn ($value) => $value->option)
            ->first(fn ($option): bool => collect($option->name)
                ->contains(fn ($name): bool => Str::lower(trim((string) $name)) === 'color'));
    }

    public function getColorValuesProperty(): \Illuminate\Support\Collection
    {
        if (! $this->colorOption) {
            return collect();
        }

        return $this->allVariants
            ->flatMap(fn (ProductVariant $variant) => $variant->values
                ->where('product_option_id', $this->colorOption->id)
                ->map(fn ($value) => ['value' => $value, 'variant' => $variant]))
            ->groupBy(fn ($item) => $item['value']->id)
            ->map(fn ($items) => $items->first(fn ($item) => $item['variant']->images->isNotEmpty()) ?? $items->first())
            ->values();
    }

    public function selectColor(int $valueId): void
    {
        $color = $this->colorValues->first(fn ($item): bool => $item['value']->id === $valueId);
        abort_unless($color, 404);

        if ($this->selectedColor !== $valueId) {
            $this->selectedColor = $valueId;
            $this->startGarmentList();
            $this->quoteGarments = [];
            $this->resetValidation(['garments', 'garments.*']);
            $this->dispatch('personalization-color-changed', variantId: $color['variant']->id);
        }
    }

    public function startGarmentList(): void
    {
        $this->multipleGarments = true;
        $this->garments = [[
            'variant' => $this->availableVariants->first()?->id,
            'name' => $this->playerName,
            'number' => $this->playerNumber,
        ]];
    }

    public function addQuoteGarment(): void
    {
        abort_unless($this->personalizationOptions, 404);
        if (count($this->quoteGarments) >= 100) {
            $this->addError('quoteGarments', 'Puedes añadir hasta 100 filas.');

            return;
        }
        $this->quoteGarments[] = ['variant' => $this->availableVariants->first()?->id, 'quantity' => 1];
    }

    public function removeQuoteGarment(int $index): void
    {
        unset($this->quoteGarments[$index]);
        $this->quoteGarments = array_values($this->quoteGarments);
        $this->resetValidation(['quoteGarments', 'quoteGarments.*']);
    }

    public function requestQuote(DesignQuotes $quotes): void
    {
        $this->showErrorSummary = true;
        abort_unless($this->designMode && $this->purchasable && StorefrontCatalog::products()
            ->whereKey($this->purchasable->product_id)->exists(), 404);
        $this->purchasable->unsetRelation('product');
        unset($this->personalizationOptions);
        abort_unless($this->personalizationOptions, 404);
        if ($this->submittedQuoteId) {
            $this->redirect(DesignQuote::findOrFail($this->submittedQuoteId)->customerUrl());

            return;
        }
        $data = $this->validate([
            'quoteName' => ['required', 'string', 'max:255'],
            'quoteEmail' => ['required', 'email', 'max:255'],
            'quotePhone' => ['required', 'string', 'max:50'],
            'quoteDescription' => ['required', 'string', 'max:5000'],
            'designImages' => ['required', 'array', 'min:1', 'max:8'],
            'designImages.*' => ['required', ...ProductPersonalization::imageRules()],
            'pendingDesignImages' => ['array', 'size:0'],
            'quoteGarments' => ['required', 'array', 'min:1', 'max:100'],
            'quoteGarments.*.variant' => ['required', 'integer', Rule::in($this->availableVariants->modelKeys())],
            'quoteGarments.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'acceptsNoReturns' => ['accepted'],
        ], [
            'quoteName.*' => 'Introduce tu nombre (máximo 255 caracteres).',
            'quoteEmail.*' => 'Introduce un correo electrónico válido.',
            'quotePhone.*' => 'Introduce tu teléfono (máximo 50 caracteres).',
            'quoteDescription.*' => 'Describe tu diseño (máximo 5000 caracteres).',
            'designImages.required' => 'Sube al menos una imagen de tu diseño.',
            'designImages.max' => 'Puedes subir hasta 8 imágenes.',
            'designImages.*.image' => 'Cada imagen debe ser PNG o JPG.',
            'designImages.*.mimes' => 'Cada imagen debe ser PNG o JPG.',
            'pendingDesignImages.size' => 'Corrige o descarta la última carga de imágenes antes de enviar.',
            'quoteGarments.required' => 'Añade al menos una talla y sus unidades.',
            'quoteGarments.*.variant.*' => 'Selecciona una talla disponible del color elegido.',
            'quoteGarments.*.quantity.*' => 'Introduce entre 1 y 100 unidades por talla.',
            'acceptsNoReturns.accepted' => self::NO_RETURNS_MESSAGE,
        ]);
        if (collect($data['quoteGarments'])->sum('quantity') > 100) {
            $this->addError('quoteGarments', 'Puedes solicitar hasta 100 prendas por presupuesto.');

            return;
        }
        $quotes->throttleRequest($data['quoteEmail']);
        $quote = $quotes->request($this->purchasable->product, $data);
        $this->submittedQuoteId = $quote->id;
        $this->redirect($quote->customerUrl());
    }

    public function addGarment(): void
    {
        if (count($this->garments) >= 100) {
            $this->addError('garments', 'Puedes añadir hasta 100 prendas cada vez.');

            return;
        }

        $this->multipleGarments = true;
        $this->garments[] = ['variant' => $this->availableVariants->first()?->id, 'name' => '', 'number' => ''];
    }

    public function removeGarment(int $index): void
    {
        if (count($this->garments) > 0) {
            unset($this->garments[$index]);
            $this->garments = array_values($this->garments);
            if (! $this->garments) {
                $this->multipleGarments = false;
            }
            $this->resetValidation(['garments', 'garments.*']);
        }
    }

    public function getPersonalizationOptionsProperty(): array
    {
        return $this->purchasable
            ? ProductPersonalization::available($this->purchasable->product)
            : [];
    }

    public function getPersonalizationChargeProperty(): string
    {
        $selection = array_filter($this->selection, fn ($key): bool => is_string($key) && isset($this->personalizationOptions[$key]));
        $amount = ProductPersonalization::price(array_fill_keys($selection, []), 100);

        return number_format($amount / 100, 2, ',', '.');
    }

    public function getZonePriceLabelProperty(): ?string
    {
        $key = array_key_first($this->personalizationOptions);
        if ($key === null) {
            return null;
        }

        $prices = $this->availableVariants
            ->map(fn (ProductVariant $variant) => $this->priceAmounts($variant, 1, [$key]))
            ->filter()
            ->sortBy('personalization')
            ->values();

        if ($prices->isEmpty()) {
            return null;
        }

        $minimum = $prices->first();
        $maximum = $prices->last();
        $label = (new Price($minimum['personalization'], $minimum['currency']))->formatted();

        if ($minimum['personalization'] !== $maximum['personalization']) {
            $label .= '–'.(new Price($maximum['personalization'], $maximum['currency']))->formatted();
        }

        return $label;
    }

    public function getPersonalizedUnitPriceProperty(): ?Price
    {
        $quantity = filter_var($this->quantity, FILTER_VALIDATE_INT);

        if ($this->personalizationOptions || $this->multipleGarments || $quantity === false || $quantity < 1 || $quantity > 10000) {
            return null;
        }

        return $this->priceWithPersonalization($this->purchasable, $quantity);
    }

    /**
     * @return array{quantity: int, base: Price, personalization: Price, total: Price}|null
     */
    public function getSelectionSummaryProperty(): ?array
    {
        if (! $this->purchasable) {
            return null;
        }

        if ($this->personalizationOptions || $this->multipleGarments) {
            if (count($this->garments) < 1 || count($this->garments) > 100) {
                return null;
            }

            $variants = $this->availableVariants->keyBy('id');
            $hasUploadedImage = collect($this->selection)->contains(
                fn ($key): bool => is_string($key)
                    && (ProductPersonalization::OPTIONS[$key]['kind'] ?? null) === 'image'
                    && ! empty($this->images[$key])
            );
            $items = [];
            foreach ($this->garments as $index => $garment) {
                $variantId = is_array($garment) ? ($garment['variant'] ?? null) : null;
                $variant = is_int($variantId) || is_string($variantId) ? $variants->get($variantId) : null;
                if (! $variant) {
                    return null;
                }
                $name = $garment['name'] ?? '';
                $key = serialize([
                    $variant->id,
                    in_array('back_name', $this->selection, true) && is_string($name) ? trim($name) : null,
                    in_array('back_number', $this->selection, true) ? ($garment['number'] ?? null) : null,
                    $hasUploadedImage ? $index : null,
                ]);
                if (! isset($items[$key])) {
                    $items[$key] = ['variant' => $variant, 'quantity' => 0];
                }
                $items[$key]['quantity']++;
            }
        } else {
            $quantity = filter_var($this->quantity, FILTER_VALIDATE_INT);
            if ($quantity === false || $quantity < 1 || $quantity > 10000) {
                return null;
            }
            $items = [['variant' => $this->purchasable, 'quantity' => $quantity]];
        }

        $base = 0;
        $personalization = 0;
        $count = 0;
        $currency = null;
        $prices = [];

        foreach ($items as $item) {
            $variant = $item['variant'];
            $quantity = $item['quantity'];
            $priceKey = $variant->id.':'.$quantity;
            if (! array_key_exists($priceKey, $prices)) {
                $prices[$priceKey] = $this->priceAmounts($variant, $quantity);
            }
            $price = $prices[$priceKey];
            if (! $price) {
                return null;
            }
            $currency = $price['currency'];
            $count += $quantity;
            $base += $price['base'];
            $personalization += $price['personalization'];
        }

        return [
            'quantity' => $count,
            'base' => new Price($base, $currency),
            'personalization' => new Price($personalization, $currency),
            'total' => new Price($base + $personalization, $currency),
        ];
    }

    public function getGarmentPersonalizedPricesProperty(): array
    {
        $variants = $this->availableVariants->keyBy('id');
        $prices = [];
        $pricesByVariant = [];

        foreach ($this->garments as $index => $garment) {
            $variantId = is_array($garment) ? ($garment['variant'] ?? null) : null;
            $variant = is_int($variantId) || is_string($variantId) ? $variants->get($variantId) : null;
            if ($variant && ! array_key_exists($variant->id, $pricesByVariant)) {
                $pricesByVariant[$variant->id] = $this->priceWithPersonalization($variant, 1);
            }
            $prices[$index] = $variant ? $pricesByVariant[$variant->id] : null;
        }

        return $prices;
    }

    private function priceWithPersonalization(ProductVariant $variant, int $quantity): ?Price
    {
        $price = $this->priceAmounts($variant, $quantity);
        if (! $price) {
            return null;
        }

        return new Price((int) round(($price['base'] + $price['personalization']) / $quantity), $price['currency']);
    }

    /**
     * @return array{base: int, personalization: int, currency: Currency}|null
     */
    private function priceAmounts(ProductVariant $variant, int $quantity, ?array $selection = null): ?array
    {
        $matched = StorefrontCatalog::price($variant, $quantity);
        if (! $matched) {
            return null;
        }

        $price = $matched->price;
        $selection = array_filter($selection ?? $this->selection, fn ($key): bool => is_string($key) && isset($this->personalizationOptions[$key]));
        if ($selection && ($price->currency->code !== 'EUR' || prices_inc_tax())) {
            return null;
        }

        $base = (int) round($price->value / $variant->getUnitQuantity()) * $quantity;
        $personalization = ProductPersonalization::price(array_fill_keys($selection, []), $price->currency->factor) * $quantity;

        if (! prices_inc_tax()) {
            $cart = CartSession::current(calculate: false);
            if (! $cart) {
                $cart = new Cart;
                $cart->setRelation('currency', $price->currency);
            }
            $line = new CartLine(['quantity' => $quantity]);
            $line->setRelation('cart', $cart);
            $line->setRelation('purchasable', $variant);

            $taxes = Taxes::setShippingAddress($cart->shippingAddress)
                ->setBillingAddress($cart->billingAddress)
                ->setCurrency($price->currency)
                ->setPurchasable($variant)
                ->setCartLine($line)
                ->setTaxZone($cart->taxZone);
            $baseTax = $taxes->getBreakdown($base)->amounts->sum('price.value');
            $totalTax = $taxes->getBreakdown($base + $personalization)->amounts->sum('price.value');
            $base += $baseTax;
            $personalization += $totalTax - $baseTax;
        }

        return [
            'base' => $base,
            'personalization' => $personalization,
            'currency' => $price->currency,
        ];
    }

    public function rules(): array
    {
        $rules = [
            'quantity' => $this->multipleGarments ? ['exclude'] : ['required', 'integer', 'min:1', 'max:10000'],
            'selection' => ['array'],
            'selection.*' => ['string', 'distinct', Rule::in(array_keys($this->personalizationOptions))],
            'playerName' => ! $this->multipleGarments && in_array('back_name', $this->selection, true) ? ['required', 'string', 'max:13'] : ['exclude'],
            'playerNumber' => ! $this->multipleGarments && in_array('back_number', $this->selection, true) ? ['required', 'string', 'regex:/\A[0-9]+\z/', 'max:2'] : ['exclude'],
            'garments' => $this->multipleGarments ? ['required', 'array', 'min:1', 'max:100'] : ['exclude'],
            'garments.*.variant' => $this->multipleGarments ? ['required', 'integer', Rule::in($this->availableVariants->modelKeys())] : ['exclude'],
            'garments.*.name' => $this->multipleGarments && in_array('back_name', $this->selection, true) ? ['required', 'string', 'max:13'] : ['exclude'],
            'garments.*.number' => $this->multipleGarments && in_array('back_number', $this->selection, true) ? ['required', 'string', 'regex:/\A[0-9]+\z/', 'max:2'] : ['exclude'],
            'images' => ['array'],
            'personalizationNotes' => ['nullable', 'string', 'max:500'],
            'acceptsNoReturns' => $this->selection ? ['accepted'] : ['exclude'],
        ];

        foreach (['back_sponsor', 'front_crest', 'front_sponsor'] as $key) {
            $rules["images.{$key}"] = in_array($key, $this->selection, true)
                ? ['nullable', ...ProductPersonalization::imageRules()]
                : ['exclude'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'selection.*.in' => 'Esta opción de personalización ya no está disponible. Actualiza la página.',
            'garments.required' => 'Añade al menos una prenda.',
            'garments.min' => 'Añade al menos una prenda.',
            'garments.max' => 'Puedes añadir hasta 100 prendas cada vez.',
            'garments.*.variant.required' => 'Selecciona una talla.',
            'garments.*.variant.integer' => 'Selecciona una talla válida.',
            'garments.*.variant.in' => 'Selecciona una talla disponible de este producto.',
            'garments.*.name.required' => 'Introduce el nombre del jugador.',
            'garments.*.name.max' => 'El nombre no puede superar 13 caracteres.',
            'garments.*.number.required' => 'Introduce el dorsal.',
            'garments.*.number.regex' => 'El dorsal solo puede contener números.',
            'garments.*.number.max' => 'El dorsal no puede superar 2 cifras.',
            'images.*.image' => 'La imagen debe ser un archivo PNG o JPG.',
            'images.*.mimes' => 'La imagen debe ser un archivo PNG o JPG.',
            'acceptsNoReturns.accepted' => self::NO_RETURNS_MESSAGE,
        ];
    }

    public function getRequiresQuoteProperty(): bool
    {
        if (! $this->selectionSummary) {
            return false;
        }

        $quantities = $this->multipleGarments
            ? collect($this->garments)->countBy('variant')
            : collect([$this->purchasable->id => (int) $this->quantity]);
        $lines = CartSession::current(calculate: false)?->lines ?? collect();

        return $this->availableVariants->contains(function (ProductVariant $variant) use ($quantities, $lines): bool {
            $quantity = $quantities->get($variant->id, 0);
            $existingQuantity = $lines->where('purchasable_type', $variant->getMorphClass())
                ->where('purchasable_id', $variant->id)->sum('quantity');

            return $quantity > 0 && ! $variant->canBeFulfilledAtQuantity($existingQuantity + $quantity);
        });
    }

    public function addToCart(bool $checkout = false, bool $forQuote = false): void
    {
        $this->showErrorSummary = true;
        if ($this->designMode) {
            $this->addError('designMode', 'Solicita un presupuesto de tu diseño antes de comprar.');

            return;
        }
        abort_unless($this->purchasable && StorefrontCatalog::products()
            ->whereKey($this->purchasable->product_id)->exists(), 404);

        $this->purchasable->unsetRelation('product');
        unset($this->personalizationOptions);
        if ($this->personalizationOptions && ! $this->garments) {
            $this->addError('garments', 'Añade al menos una prenda.');
            $this->dispatch('garment-required');

            return;
        }
        if ($this->personalizationOptions) {
            $this->multipleGarments = true;
        }
        $validated = $this->validate();

        if ($this->selection && ! ProductPersonalization::pricingIsConfigured()) {
            report(new RuntimeException('El cálculo del precio de personalización no está configurado en Lunar.'));
            $this->addError('selection', 'La personalización no está disponible en este momento. Contacta con la tienda.');

            return;
        }

        if ($this->selection && (prices_inc_tax() || CartSession::manager()->currency->code !== 'EUR')) {
            $this->addError('selection', 'La personalización no está disponible en este momento. Contacta con la tienda.');

            return;
        }

        $cart = CartSession::manager();
        $garments = $this->multipleGarments
            ? $validated['garments']
            : [['variant' => $this->purchasable->id, 'name' => $validated['playerName'] ?? '', 'number' => $validated['playerNumber'] ?? '', 'quantity' => (int) $validated['quantity']]];
        $variants = $this->availableVariants->keyBy('id');
        $quantities = collect($garments)->groupBy('variant')->map(fn ($items): int => $items->sum(fn ($item): int => $item['quantity'] ?? 1));

        foreach ($quantities as $variantId => $quantity) {
            $variant = $variants->get($variantId);
            $errorField = $this->multipleGarments ? 'garments' : 'quantity';
            $existingQuantity = $cart->lines->where('purchasable_type', $variant->getMorphClass())
                ->where('purchasable_id', $variant->id)->sum('quantity');

            if (! StorefrontCatalog::price($variant, $this->multipleGarments ? 1 : $quantity)) {
                $this->addError($errorField, $this->multipleGarments
                    ? 'El precio no está disponible. Contacta con la tienda.'
                    : 'Price unavailable. Please contact the store.');

                return;
            }

            if (! $forQuote && ! $variant->canBeFulfilledAtQuantity($existingQuantity + $quantity)) {
                $this->addError($errorField, 'No hay existencias suficientes para todas las unidades de esta talla.');

                return;
            }
        }

        $storedFiles = [];

        try {
            DB::transaction(function () use ($cart, $validated, $garments, $variants, $forQuote, &$storedFiles): void {
                foreach ($garments as $garment) {
                    $options = [];

                    foreach ($validated['selection'] as $key) {
                        $kind = ProductPersonalization::OPTIONS[$key]['kind'];
                        $option = [];

                        if ($kind === 'text') {
                            $option['value'] = trim($garment['name']);
                        } elseif ($kind === 'number') {
                            $option['value'] = $garment['number'];
                        } elseif ($kind === 'image' && isset($validated['images'][$key])) {
                            $image = $validated['images'][$key];
                            $path = $image->storeAs('personalizations', Str::random(40).'.'.$image->guessExtension(), 'local');
                            if ($path === false) {
                                throw new RuntimeException('No se ha podido guardar la imagen de personalización.');
                            }
                            $storedFiles[] = $path;
                            $option['file'] = $path;
                        }

                        $options[$key] = $option;
                    }

                    $notes = $this->personalizationOptions ? trim($validated['personalizationNotes'] ?? '') : '';
                    $meta = $options || $notes ? ['personalization' => array_filter([
                        'options' => $options,
                        'notes' => $notes,
                        'no_returns_accepted' => $options ? true : null,
                    ], fn ($value): bool => $value !== null)] : [];
                    if ($forQuote) {
                        $meta['quote_only'] = true;
                    }
                    $cart->add($variants->get($garment['variant']), $garment['quantity'] ?? 1, $meta);
                }
            });
        } catch (CartException $exception) {
            $this->cleanupStoredFiles($storedFiles);
            $this->addError($this->multipleGarments ? 'garments' : 'quantity', $exception->getMessage());

            return;
        } catch (Throwable $exception) {
            $this->cleanupStoredFiles($storedFiles);

            throw $exception;
        }
        $this->reset(['selection', 'playerName', 'playerNumber', 'images', 'personalizationNotes', 'acceptsNoReturns', 'multipleGarments', 'garments']);
        $this->dispatch('add-to-cart');
        $this->redirectRoute($checkout && ! $forQuote ? 'checkout.view' : 'search.view', navigate: true);
    }

    private function cleanupStoredFiles(array $storedFiles): void
    {
        if ($storedFiles && ! Storage::disk('local')->delete($storedFiles)) {
            report(new RuntimeException('No se han podido eliminar las imágenes de una personalización fallida.'));
        }
    }

    /**
     * @return list<string>
     */
    private function errorSummary(): array
    {
        if (! $this->showErrorSummary) {
            return [];
        }

        return collect($this->getErrorBag()->messages())
            ->flatMap(function (array $messages, string $key): array {
                $prefix = preg_match('/^(garments|quoteGarments)\.(\d+)\./', $key, $match)
                    ? ($match[1] === 'garments' ? 'Prenda ' : 'Talla ').((int) $match[2] + 1).': '
                    : '';

                return array_map(fn (string $message): string => $prefix.$message, $messages);
            })
            ->unique()
            ->values()
            ->all();
    }

    public function render(): View
    {
        return view('livewire.components.add-to-cart', [
            'errorSummary' => $this->errorSummary(),
        ]);
    }
}
