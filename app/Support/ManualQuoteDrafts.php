<?php

namespace App\Support;

use App\Models\DesignQuote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Lunar\Models\Channel;
use Lunar\Models\ProductVariant;

class ManualQuoteDrafts
{
    public function save(array $data, ?DesignQuote $quote = null): DesignQuote
    {
        app(DesignQuotes::class)->authorizeStaff();

        foreach (['vat_percent', 'shipping_amount'] as $field) {
            $data[$field] = str_replace(',', '.', (string) ($data[$field] ?? ''));
        }
        foreach ($data['items'] ?? [] as $key => $item) {
            $data['items'][$key]['unit_price'] = str_replace(',', '.', (string) ($item['unit_price'] ?? ''));
        }
        $validated = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'message' => ['nullable', 'string', 'max:5000'],
            'vat_percent' => ['required', 'numeric', 'min:0', 'max:100', 'regex:/^\d+(\.\d{1,2})?$/'],
            'shipping_amount' => ['required', 'numeric', 'min:0', 'max:999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.variant_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
        ])->validate();

        return DB::transaction(function () use ($validated, $quote): DesignQuote {
            if ($quote) {
                $quote = DesignQuote::query()->lockForUpdate()->findOrFail($quote->id);
                if ($quote->origin !== 'manual' || $quote->status !== 'draft') {
                    throw ValidationException::withMessages(['items' => 'Este borrador ya no se puede modificar.']);
                }
            }
            $variants = ProductVariant::query()->with(['product', 'values'])
                ->whereIn('id', collect($validated['items'])->pluck('variant_id'))->get()->keyBy('id');
            $items = [];
            $subtotal = $this->cents($validated['shipping_amount']);
            foreach ($validated['items'] as $item) {
                $variant = $variants->get($item['variant_id']);
                if (! $variant || ! $variant->product || $variant->product->trashed()) {
                    throw ValidationException::withMessages(['items' => 'Uno de los productos ya no está disponible.']);
                }
                $unitPrice = $this->cents($item['unit_price']);
                $subtotal += $unitPrice * (int) $item['quantity'];
                $items[] = [
                    'variant_id' => $variant->id,
                    'quantity' => (int) $item['quantity'],
                    'unit_price' => $unitPrice,
                    'product_name' => $variant->getDescription(),
                    'option' => $variant->getOption(),
                    'sku' => $variant->sku,
                    'option_value_ids' => $variant->values->pluck('id')->sort()->values()->all(),
                ];
            }
            $vat = $this->cents($validated['vat_percent']);
            $total = $subtotal + intdiv($subtotal * $vat + 5000, 10000);
            if ($total < 1 || $total > 4294967295) {
                throw ValidationException::withMessages(['items' => 'El importe final debe ser mayor que cero y no superar el límite permitido.']);
            }
            $channel = $quote?->channel_id ?? Channel::getDefault()?->id;
            if (! $channel) {
                throw ValidationException::withMessages(['items' => 'Configura un canal predeterminado en Lunar.']);
            }

            $quote ??= new DesignQuote;
            $quote->fill([
                'origin' => 'manual',
                'status' => 'draft',
                'channel_id' => $channel,
                'product_name' => count($items) === 1 ? $items[0]['product_name'] : 'Varios productos',
                'name' => trim($validated['name']),
                'email' => trim($validated['email']),
                'phone' => trim($validated['phone'] ?? ''),
                'description' => '',
                'garments' => $items,
                'images' => [],
                'message' => $validated['message'] ?? null,
                'vat_basis_points' => $vat,
                'shipping_amount' => $this->cents($validated['shipping_amount']),
                'total_amount' => $total,
            ]);
            $quote->save();

            return $quote;
        });
    }

    private function cents(string $value): int
    {
        [$whole, $decimal] = array_pad(explode('.', $value, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($decimal, 2, '0');
    }
}
