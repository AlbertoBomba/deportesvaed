<?php

namespace App\Livewire\Components;

use App\Support\ProductPersonalization;
use App\Support\StorefrontCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Lunar\Exceptions\Carts\CartException;
use Lunar\Facades\CartSession;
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

    public function rules(): array
    {
        $rules = [
            'quantity' => 'required|integer|min:1|max:10000',
            'selection' => ['array'],
            'selection.*' => ['string', 'distinct', Rule::in(array_keys($this->personalizationOptions))],
            'playerName' => in_array('back_name', $this->selection, true) ? ['required', 'string', 'max:50'] : ['exclude'],
            'playerNumber' => in_array('back_number', $this->selection, true) ? ['required', 'string', 'regex:/^[0-9]+$/', 'max:10'] : ['exclude'],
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
            'images.*.image' => 'La imagen debe ser un archivo PNG o JPG.',
            'images.*.mimes' => 'La imagen debe ser un archivo PNG o JPG.',
            'images.*.max' => 'La imagen no puede superar 5 MB. Contacta con la tienda para enviarla por otro medio.',
        ];
    }

    public function addToCart(): void
    {
        abort_unless($this->purchasable && StorefrontCatalog::products()
            ->whereKey($this->purchasable->product_id)->exists(), 404);

        $this->purchasable->unsetRelation('product');
        unset($this->personalizationOptions);
        $validated = $this->validate();

        if ($this->selection && (prices_inc_tax() || CartSession::manager()->currency->code !== 'EUR')) {
            $this->addError('selection', 'La personalización no está disponible en este momento. Contacta con la tienda.');

            return;
        }

        if (! StorefrontCatalog::price($this->purchasable, (int) $this->quantity)) {
            $this->addError('quantity', 'Price unavailable. Please contact the store.');

            return;
        }

        $cart = CartSession::manager();
        $existingQuantity = $cart->lines->where('purchasable_type', $this->purchasable->getMorphClass())
            ->where('purchasable_id', $this->purchasable->id)->sum('quantity');

        if (! $this->purchasable->canBeFulfilledAtQuantity($existingQuantity + (int) $this->quantity)) {
            $this->addError('quantity', 'No hay existencias suficientes para todas las unidades de este producto.');

            return;
        }

        $storedFiles = [];

        try {
            DB::transaction(function () use ($cart, $validated, &$storedFiles): void {
                $options = [];

                foreach ($validated['selection'] as $key) {
                    $kind = ProductPersonalization::OPTIONS[$key]['kind'];
                    $option = [];

                    if ($kind === 'text') {
                        $option['value'] = trim($validated['playerName']);
                    } elseif ($kind === 'number') {
                        $option['value'] = $validated['playerNumber'];
                    } elseif ($kind === 'image' && isset($validated['images'][$key])) {
                        $path = $validated['images'][$key]->store('personalizations', 'local');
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
                $cart->add($this->purchasable, (int) $this->quantity, $meta);
            });
        } catch (CartException $exception) {
            $this->cleanupStoredFiles($storedFiles);
            $this->addError('quantity', $exception->getMessage());

            return;
        } catch (Throwable $exception) {
            $this->cleanupStoredFiles($storedFiles);

            throw $exception;
        }
        $this->reset(['selection', 'playerName', 'playerNumber', 'images', 'personalizationNotes']);
        $this->dispatch('add-to-cart');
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
