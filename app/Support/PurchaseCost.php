<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class PurchaseCost
{
    public const RULES = ['nullable', 'regex:/^\d{1,8}(\.\d{1,2})?$/'];

    public static function format(?int $cost): ?string
    {
        return $cost === null ? null : bcdiv((string) $cost, '100', 2);
    }

    public static function margin(mixed $sale, mixed $cost): ?string
    {
        if (! is_numeric($sale) || (float) $sale <= 0 || ! is_numeric($cost) || (float) $cost < 0) {
            return null;
        }

        return number_format((((float) $sale - (float) $cost) / (float) $sale) * 100, 2, ',', '.').' %';
    }

    public static function save(int $variantId, ?string $cost): void
    {
        if ($cost === null || $cost === '') {
            DB::table('variant_purchase_costs')->where('variant_id', $variantId)->delete();
        } else {
            DB::table('variant_purchase_costs')->updateOrInsert(
                ['variant_id' => $variantId],
                ['cost' => (int) bcmul($cost, '100', 0)],
            );
        }
    }
}
