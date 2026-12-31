<?php

namespace App\Support;

use Lunar\Validation\BaseValidator;

class PurchaseStock extends BaseValidator
{
    public function validate(): bool
    {
        if (! ProductPersonalization::stockIsAvailable($this->parameters['cart'])) {
            return $this->fail('cart', 'No hay existencias suficientes para comprar todas las unidades. Puedes solicitar un presupuesto desde el carrito.');
        }

        return $this->pass();
    }
}
