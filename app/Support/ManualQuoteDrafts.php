<?php

namespace App\Support;

use App\Models\DesignQuote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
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
            'items.*.key' => ['nullable', 'uuid', 'distinct'],
            'items.*.variant_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
        ])->validate();

        return DB::transaction(function () use ($validated, $quote): DesignQuote {
            if ($quote) {
                $quote = DesignQuote::query()->lockForUpdate()->findOrFail($quote->id);
                if ($quote->origin !== 'manual' || ! in_array($quote->status, ['draft', 'requested'], true)) {
                    throw ValidationException::withMessages(['items' => 'Este borrador ya no se puede modificar.']);
                }
            }
            $variants = ProductVariant::query()->with(['product', 'values'])
                ->whereIn('id', collect($validated['items'])->pluck('variant_id'))->get()->keyBy('id');
            $items = [];
            $existingItems = collect($quote?->garments ?? [])->filter(fn (array $item): bool => isset($item['key']))->keyBy('key');
            $subtotal = $this->cents($validated['shipping_amount']);
            foreach ($validated['items'] as $item) {
                $variant = $variants->get($item['variant_id']);
                if (! $variant || ! $variant->product || $variant->product->trashed()) {
                    throw ValidationException::withMessages(['items' => 'Uno de los productos ya no está disponible.']);
                }
                $unitPrice = $this->cents($item['unit_price']);
                $original = isset($item['key']) ? $existingItems->get($item['key']) : null;
                if (isset($item['key']) && ! $original) {
                    throw ValidationException::withMessages(['items' => 'Una línea del presupuesto ha cambiado. Recarga la página.']);
                }
                if (! empty($original['personalization']) && $original['variant_id'] !== $variant->id) {
                    throw ValidationException::withMessages(['items' => 'No cambies la variante de una prenda personalizada. Elimina la línea y añade otra si necesitas sustituirla.']);
                }
                $subtotal += $unitPrice * (int) $item['quantity'];
                $items[] = [
                    'key' => $original['key'] ?? (string) Str::uuid(),
                    'variant_id' => $variant->id,
                    'quantity' => (int) $item['quantity'],
                    'unit_price' => $unitPrice,
                    'product_name' => $variant->getDescription(),
                    'option' => $variant->getOption(),
                    'sku' => $variant->sku,
                    'option_value_ids' => $variant->values->pluck('id')->sort()->values()->all(),
                    'personalization' => $original['personalization'] ?? [],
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
                'status' => $quote->exists ? $quote->status : 'draft',
                'channel_id' => $channel,
                'product_name' => count($items) === 1 ? $items[0]['product_name'] : 'Varios productos',
                'name' => trim($validated['name']),
                'email' => trim($validated['email']),
                'phone' => trim($validated['phone'] ?? ''),
                'description' => $quote->description ?? '',
                'garments' => $items,
                'images' => $quote->images ?? [],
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
