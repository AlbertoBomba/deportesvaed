<?php

namespace App\Support;

use App\Models\DesignQuote;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lunar\Facades\CartSession;
use Lunar\Models\Cart;
use Lunar\Models\CartLine;
use Lunar\Models\ProductVariant;

class CartQuotes
{
    public function fromCart(Cart $cart, string $name, string $email, string $phone): DesignQuote
    {
        return DB::transaction(function () use ($cart, $name, $email, $phone): DesignQuote {
            $cart = Cart::query()->lockForUpdate()->findOrFail($cart->id);
            abort_if($cart->completedOrders()->exists(), 409);

            if ($id = data_get($cart->meta, 'quote_request_id')) {
                return DesignQuote::query()->findOrFail($id);
            }

            $quote = $this->create($cart, $name, $email, $phone);
            $cart->update(['meta' => [
                ...($cart->meta?->getArrayCopy() ?? []),
                'quote_request_id' => $quote->id,
            ]]);
            $cart->clear();

            return $quote;
        });
    }

    public function fromProduct(ProductVariant $variant, int $quantity, string $name, string $email, string $phone): DesignQuote
    {
        $variant->refresh();
        if ($variant->canBeFulfilledAtQuantity(1)) {
            throw ValidationException::withMessages(['quoteRequest' => 'Este producto vuelve a tener existencias. Puedes añadirlo al carrito.']);
        }

        return DB::transaction(fn (): DesignQuote => $this->create($this->productCart($variant, $quantity), $name, $email, $phone));
    }

    public function productCart(ProductVariant $variant, int $quantity): Cart
    {
        abort_unless(StorefrontCatalog::products()->whereKey($variant->product_id)->exists(), 404);
        if ($quantity < 1 || $quantity > 10000 || ! StorefrontCatalog::price($variant, $quantity)) {
            throw ValidationException::withMessages(['quantity' => 'No se puede presupuestar esa cantidad con los precios disponibles. Contacta con la tienda.']);
        }

        $cart = new Cart(['channel_id' => CartSession::getChannel()->id]);
        $cart->setRelation('currency', CartSession::getCurrency());
        $line = new CartLine(['quantity' => $quantity]);
        $line->setRelation('cart', $cart);
        $line->setRelation('purchasable', $variant);
        $cart->setRelation('lines', new Collection([$line]));

        return $cart->calculate();
    }

    private function create(Cart $cart, string $name, string $email, string $phone): DesignQuote
    {
        $cart->loadMissing(['lines.purchasable.product', 'lines.purchasable.values']);
        if ($cart->lines->isEmpty() || $cart->lines->count() > 100) {
            throw ValidationException::withMessages(['quoteRequest' => 'El presupuesto debe contener entre 1 y 100 líneas de productos.']);
        }
        if ($cart->currency->code !== 'EUR' || (int) $cart->currency->factor !== 100) {
            throw ValidationException::withMessages(['quoteRequest' => 'Los presupuestos solo están disponibles en euros.']);
        }
        (new MinimumOrder)->using(cart: $cart->calculate())->validate();
        app(DesignQuotes::class)->throttleRequest($email);

        $images = [];
        $items = [];
        $visibleProductIds = StorefrontCatalog::products()
            ->whereKey($cart->lines->pluck('purchasable.product_id')->unique())->pluck('id');
        foreach ($cart->lines as $line) {
            $variant = $line->purchasable;
            abort_unless($variant instanceof ProductVariant && $visibleProductIds->contains($variant->product_id), 404);
            $personalization = data_get($line->meta, 'personalization', []);
            foreach (ProductPersonalization::OPTIONS as $key => $option) {
                $path = data_get($personalization, "options.{$key}.file");
                if ($option['kind'] === 'image' && is_string($path)) {
                    $images[$path] = ['path' => $path, 'name' => $option['zone'].' - '.$option['label']];
                }
            }
            $net = $line->total->value - $line->taxAmount->value;
            $items[] = [
                'key' => (string) Str::uuid(),
                'variant_id' => $variant->id,
                'quantity' => $line->quantity,
                'unit_price' => intdiv($net + intdiv($line->quantity, 2), $line->quantity),
                'product_name' => $variant->getDescription(),
                'option' => $variant->getOption(),
                'sku' => $variant->sku,
                'option_value_ids' => $variant->values->pluck('id')->sort()->values()->all(),
                'personalization' => $personalization,
            ];
        }

        $quote = DesignQuote::create([
            'origin' => 'manual',
            'status' => 'requested',
            'channel_id' => $cart->channel_id,
            'product_name' => count($items) === 1 ? $items[0]['product_name'] : 'Varios productos',
            'name' => trim($name),
            'email' => trim($email),
            'phone' => trim($phone),
            'description' => 'Solicitud de presupuesto personalizado. Los precios se revisarán antes de enviar la oferta.',
            'garments' => $items,
            'images' => array_values($images),
            'shipping_amount' => 0,
            'total_amount' => null,
            'vat_basis_points' => null,
        ]);
        app(OrderConfirmationEmails::class)->recordQuoteRequest($quote);

        return $quote;
    }
}
