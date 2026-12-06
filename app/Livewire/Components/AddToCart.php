<?php

namespace App\Livewire\Components;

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
use Lunar\Models\Contracts\Currency;
use Lunar\Models\ProductVariant;
use RuntimeException;
use Throwable;

class AddToCart extends Component
{
    use WithFileUploads;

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

    public bool $multipleGarments = false;

    public array $garments = [];

    public function updatedImages(mixed $value, ?string $key): void
    {
        if ($key !== null) {
            $this->resetValidation('images.'.$key);
        }
    }

    public function getAvailableVariantsProperty(): Collection
    {
        return $this->purchasable->product->variants()->with(['values', 'prices.currency'])->get();
    }

    public function startGarmentList(): void
    {
        $this->multipleGarments = true;
        $this->garments = [[
            'variant' => $this->purchasable->id,
            'name' => $this->playerName,
            'number' => $this->playerNumber,
        ]];
    }

    public function addGarment(): void
    {
        if (count($this->garments) >= 100) {
            $this->addError('garments', 'Puedes añadir hasta 100 prendas cada vez.');

            return;
        }

        $this->garments[] = ['variant' => $this->purchasable->id, 'name' => '', 'number' => ''];
    }

    public function removeGarment(int $index): void
    {
        if (count($this->garments) > 1) {
            unset($this->garments[$index]);
            $this->garments = array_values($this->garments);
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

    public function getPersonalizedUnitPriceProperty(): ?Price
    {
        $quantity = filter_var($this->quantity, FILTER_VALIDATE_INT);

        if ($this->multipleGarments || $quantity === false || $quantity < 1 || $quantity > 10000) {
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

        if ($this->multipleGarments) {
            if (count($this->garments) < 1 || count($this->garments) > 100) {
                return null;
            }

            $variants = $this->availableVariants->keyBy('id');
            $items = [];
            foreach ($this->garments as $garment) {
                $variantId = is_array($garment) ? ($garment['variant'] ?? null) : null;
                $variant = is_int($variantId) || is_string($variantId) ? $variants->get($variantId) : null;
                if (! $variant) {
                    return null;
                }
                $items[] = ['variant' => $variant, 'quantity' => 1];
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
            $base += $price['base'] * $quantity;
            $personalization += $price['personalization'] * $quantity;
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
        $selection = array_filter($this->selection, fn ($key): bool => is_string($key) && isset($this->personalizationOptions[$key]));
        if (! $selection) {
            return null;
        }

        $price = $this->priceAmounts($variant, $quantity);
        if (! $price) {
            return null;
        }

        return new Price($price['base'] + $price['personalization'], $price['currency']);
    }

    /**
     * @return array{base: int, personalization: int, currency: Currency}|null
     */
    private function priceAmounts(ProductVariant $variant, int $quantity): ?array
    {
        $matched = StorefrontCatalog::price($variant, $quantity);
        if (! $matched) {
            return null;
        }

        $price = $matched->priceExTax();
        $selection = array_filter($this->selection, fn ($key): bool => is_string($key) && isset($this->personalizationOptions[$key]));
        if ($selection && ($price->currency->code !== 'EUR' || prices_inc_tax())) {
            return null;
        }

        return [
            'base' => (int) round($price->value / $variant->getUnitQuantity()),
            'personalization' => ProductPersonalization::price(array_fill_keys($selection, []), $price->currency->factor),
            'currency' => $price->currency,
        ];
    }

    public function rules(): array
    {
        $rules = [
            'quantity' => $this->multipleGarments ? ['exclude'] : ['required', 'integer', 'min:1', 'max:10000'],
            'selection' => ['array'],
            'selection.*' => ['string', 'distinct', Rule::in(array_keys($this->personalizationOptions))],
            'playerName' => ! $this->multipleGarments && in_array('back_name', $this->selection, true) ? ['required', 'string', 'max:50'] : ['exclude'],
            'playerNumber' => ! $this->multipleGarments && in_array('back_number', $this->selection, true) ? ['required', 'string', 'regex:/^[0-9]+$/', 'max:10'] : ['exclude'],
            'garments' => $this->multipleGarments ? ['required', 'array', 'min:1', 'max:100'] : ['exclude'],
            'garments.*.variant' => $this->multipleGarments ? ['required', 'integer', Rule::in($this->availableVariants->modelKeys())] : ['exclude'],
            'garments.*.name' => $this->multipleGarments && in_array('back_name', $this->selection, true) ? ['required', 'string', 'max:50'] : ['exclude'],
            'garments.*.number' => $this->multipleGarments && in_array('back_number', $this->selection, true) ? ['required', 'string', 'regex:/^[0-9]+$/', 'max:10'] : ['exclude'],
            'images' => ['array'],
            'personalizationNotes' => ['nullable', 'string', 'max:500'],
        ];

        foreach (['back_sponsor', 'front_crest', 'front_sponsor'] as $key) {
            $rules["images.{$key}"] = in_array($key, $this->selection, true)
                ? ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120']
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
            'garments.*.name.max' => 'El nombre no puede superar 50 caracteres.',
            'garments.*.number.required' => 'Introduce el dorsal.',
            'garments.*.number.regex' => 'El dorsal solo puede contener números.',
            'garments.*.number.max' => 'El dorsal no puede superar 10 cifras.',
            'images.*.image' => 'La imagen debe ser un archivo PNG o JPG.',
            'images.*.mimes' => 'La imagen debe ser un archivo PNG o JPG.',
            'images.*.max' => 'La imagen no puede superar 5 MB. Contacta con la tienda para enviarla por otro medio.',
        ];
    }

    public function addToCart(bool $checkout = false): void
    {
        abort_unless($this->purchasable && StorefrontCatalog::products()
            ->whereKey($this->purchasable->product_id)->exists(), 404);

        $this->purchasable->unsetRelation('product');
        unset($this->personalizationOptions);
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

            if (! $variant->canBeFulfilledAtQuantity($existingQuantity + $quantity)) {
                $this->addError($errorField, 'No hay existencias suficientes para todas las unidades de esta talla.');

                return;
            }
        }

        $storedFiles = [];

        try {
            DB::transaction(function () use ($cart, $validated, $garments, $variants, &$storedFiles): void {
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
                    $meta = $options || $notes ? ['personalization' => ['options' => $options, 'notes' => $notes]] : [];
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
        $this->reset(['selection', 'playerName', 'playerNumber', 'images', 'personalizationNotes', 'multipleGarments', 'garments']);
        $this->dispatch('add-to-cart');
        $this->redirectRoute($checkout ? 'checkout.view' : 'search.view', navigate: true);
    }

    private function cleanupStoredFiles(array $storedFiles): void
    {
        if ($storedFiles && ! Storage::disk('local')->delete($storedFiles)) {
            report(new RuntimeException('No se han podido eliminar las imágenes de una personalización fallida.'));
        }
    }

    public function render(): View
    {
        return view('livewire.components.add-to-cart');
    }
}
