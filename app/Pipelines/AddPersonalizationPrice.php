<?php

namespace App\Pipelines;

use App\Support\ProductPersonalization;
use Closure;
use Lunar\DataTypes\Price;
use Lunar\Facades\Taxes;
use Lunar\Models\Contracts\CartLine;
use RuntimeException;

class AddPersonalizationPrice
{
    public function handle(CartLine $line, Closure $next): mixed
    {
        $options = data_get($line->meta, 'personalization.options', []);

        if (! $options) {
            return $next($line);
        }

        $cart = $line->cart;

        if ($cart->currency->code !== 'EUR' || prices_inc_tax()) {
            throw new RuntimeException('La personalización requiere precios en euros sin impuestos incluidos.');
        }

        $unitQuantity = $line->purchasable->getUnitQuantity();
        $amount = ProductPersonalization::price($options, $cart->currency->factor) * $unitQuantity;
        $price = $line->unitPrice->value + $amount;
        $tax = Taxes::setShippingAddress($cart->shippingAddress)
            ->setBillingAddress($cart->billingAddress)
            ->setCurrency($cart->currency)
            ->setPurchasable($line->purchasable)
            ->setCartLine($line)
            ->setTaxZone($cart->taxZone)
            ->getBreakdown($price)->amounts->sum('price.value');

        $line->unitPrice = new Price($price, $cart->currency, $unitQuantity);
        $line->unitPriceInclTax = new Price($price + $tax, $cart->currency, $unitQuantity);

        return $next($line);
    }
}
