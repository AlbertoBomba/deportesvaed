<?php

namespace App\Support;

use Illuminate\Support\Facades\Config;
use Lunar\DataTypes\Price;
use Lunar\Models\Cart;
use Lunar\Models\Currency;
use Lunar\Validation\BaseValidator;

class MinimumOrder extends BaseValidator
{
    public static function amount(?Cart $cart): Price
    {
        $currency = $cart?->currency ?? Currency::getDefault();

        return new Price(
            intdiv(Config::integer('lunar.cart.minimum_order_cents') * $currency->factor + 50, 100),
            $currency,
        );
    }

    public static function remaining(?Cart $cart): Price
    {
        $minimum = self::amount($cart);
        $productsTotal = $cart?->calculate()->lines->sum('total.value') ?? 0;

        return new Price(max(0, $minimum->value - $productsTotal), $minimum->currency);
    }

    public function validate(): bool
    {
        $cart = $this->parameters['cart'];
        $remaining = self::remaining($cart);

        if ($remaining->value > 0) {
            return $this->fail('cart', 'El pedido mínimo es de '.self::amount($cart)->formatted()
                .' en productos con IVA, después de descuentos y sin envío. Te faltan '
                .$remaining->formatted().' para poder comprar.');
        }

        return $this->pass();
    }
}
