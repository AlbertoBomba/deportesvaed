<?php

namespace App\Support;

use Lunar\Validation\CartLine\CartLineStock;

class QuoteCartLineStock extends CartLineStock
{
    public function validate(): bool
    {
        $meta = $this->parameters['meta'] ?? null;
        if ($meta === null && isset($this->parameters['cartLineId'])) {
            $meta = $this->parameters['cart']->lines
                ->firstWhere('id', $this->parameters['cartLineId'])?->meta;
        }

        if (data_get($meta, 'quote_only') === true) {
            return $this->pass();
        }

        return parent::validate();
    }
}
