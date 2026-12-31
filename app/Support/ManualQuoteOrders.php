<?php

namespace App\Support;

use App\Models\DesignQuote;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lunar\Actions\Orders\GenerateOrderReference;
use Lunar\Base\ValueObjects\Cart\TaxBreakdown;
use Lunar\Base\ValueObjects\Cart\TaxBreakdownAmount;
use Lunar\DataTypes\Price;
use Lunar\Facades\Payments;
use Lunar\Models\Currency;
use Lunar\Models\Order;
use Lunar\Models\ProductVariant;

class ManualQuoteOrders
{
    public function create(DesignQuote $quote, array $address, string $method, ?array $items = null, ?int $shippingAmount = null, ?int $totalAmount = null): Order
    {
        $items ??= $quote->garments;
        $shippingAmount ??= $quote->shipping_amount;
        $totalAmount ??= $quote->total_amount;
        $currency = Currency::query()->where('code', 'EUR')->first();
        if (! $currency || (int) $currency->factor !== 100) {
            throw ValidationException::withMessages(['accept' => 'No se puede tramitar el presupuesto en euros.']);
        }

        $variants = $this->availableVariants($quote, $items);

        $productNet = collect($items)->sum(fn (array $item): int => $item['unit_price'] * $item['quantity']);
        $net = $productNet + $shippingAmount;
        $tax = intdiv($net * $quote->vat_basis_points + 5000, 10000);
        $productTax = intdiv($productNet * $quote->vat_basis_points + 5000, 10000);
        $shippingTax = $tax - $productTax;
        if ($net + $tax !== $totalAmount) {
            throw ValidationException::withMessages(['accept' => 'Los importes del presupuesto no coinciden. Contacta con la tienda.']);
        }

        $order = Order::create([
            'channel_id' => $quote->channel_id,
            'status' => config('lunar.orders.draft_status'),
            'customer_reference' => 'Presupuesto #'.$quote->id,
            'sub_total' => $productNet,
            'discount_total' => 0,
            'discount_breakdown' => [],
            'shipping_total' => $shippingAmount + $shippingTax,
            'tax_total' => $tax,
            'tax_breakdown' => $this->taxBreakdown($tax, $quote, $currency),
            'total' => $totalAmount,
            'currency_code' => 'EUR',
            'exchange_rate' => 1,
            'notes' => $quote->message,
            'meta' => ['design_quote_id' => $quote->id, 'payment_method' => $method],
        ]);
        $order->update(['reference' => app(GenerateOrderReference::class)->execute($order)]);

        $runningNet = 0;
        $runningTax = 0;
        foreach ($items as $item) {
            $variant = $variants->get($item['variant_id']);
            $quantity = (int) $item['quantity'];
            $unitPrice = (int) $item['unit_price'];
            $runningNet += $unitPrice * $quantity;
            $cumulativeTax = intdiv($runningNet * $quote->vat_basis_points + 5000, 10000);
            $lineTax = $cumulativeTax - $runningTax;
            $runningTax = $cumulativeTax;
            $unitTax = intdiv($lineTax, $quantity);
            $extraUnits = $lineTax % $quantity;
            foreach ([[$quantity - $extraUnits, $unitTax], [$extraUnits, $unitTax + 1]] as [$count, $taxPerUnit]) {
                if ($count === 0) {
                    continue;
                }
                $subtotal = $unitPrice * $count;
                $groupTax = $taxPerUnit * $count;
                $order->lines()->create([
                    'purchasable_type' => $variant->getMorphClass(),
                    'purchasable_id' => $variant->id,
                    'type' => $variant->getType(),
                    'description' => $item['product_name'],
                    'identifier' => $item['sku'],
                    'option' => $item['option'],
                    'unit_quantity' => 1,
                    'unit_price' => $unitPrice,
                    'quantity' => $count,
                    'sub_total' => $subtotal,
                    'discount_total' => 0,
                    'tax_total' => $groupTax,
                    'tax_breakdown' => $this->taxBreakdown($groupTax, $quote, $currency),
                    'total' => $subtotal + $groupTax,
                    'meta' => ['design_quote_id' => $quote->id, 'personalization' => $item['personalization'] ?? []],
                ]);
            }
        }
        if ($shippingAmount > 0) {
            $order->lines()->create([
                'purchasable_type' => null,
                'purchasable_id' => null,
                'type' => 'shipping',
                'description' => 'Envío presupuestado',
                'identifier' => 'manual-quote-shipping',
                'option' => '',
                'unit_quantity' => 1,
                'unit_price' => $shippingAmount,
                'quantity' => 1,
                'sub_total' => $shippingAmount,
                'discount_total' => 0,
                'tax_total' => $shippingTax,
                'tax_breakdown' => $this->taxBreakdown($shippingTax, $quote, $currency),
                'total' => $shippingAmount + $shippingTax,
                'meta' => ['design_quote_id' => $quote->id],
            ]);
        }
        foreach (['billing', 'shipping'] as $type) {
            $order->addresses()->create([
                ...$address,
                'type' => $type,
                'contact_email' => $quote->email,
                'contact_phone' => $address['contact_phone'] ?? $quote->phone,
            ]);
        }

        if ($method === 'bank-transfer') {
            $accountHolder = trim((string) config('lunar.payments.types.bank-transfer.account_holder'));
            $iban = trim((string) config('lunar.payments.types.bank-transfer.iban'));
            if ($accountHolder === '' || $iban === '') {
                throw ValidationException::withMessages(['accept' => 'La transferencia bancaria no está disponible.']);
            }
            $payment = Payments::driver('bank-transfer')->order($order)->withData(['meta' => [
                'payment_method' => 'bank-transfer',
                'bank_transfer' => ['account_holder' => $accountHolder, 'iban' => $iban],
            ]])->authorize();
            if (! $payment?->success || $payment->orderId !== $order->id) {
                throw ValidationException::withMessages(['accept' => 'No se ha podido crear el pedido.']);
            }
        } else {
            $order->update([
                'status' => $method === 'shared' ? 'payment-received' : 'awaiting-payment',
                'placed_at' => now(),
            ]);
        }

        $quote->update(['order_id' => $order->id]);
        app(OrderConfirmationEmails::class)->recordOrder($order, 'order');

        return $order;
    }

    public function availableVariants(DesignQuote $quote, ?array $items = null): Collection
    {
        $items ??= $quote->garments;
        $variants = ProductVariant::query()->with(['product', 'values'])
            ->whereIn('id', collect($items)->pluck('variant_id'))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $quantities = collect($items)->groupBy('variant_id')->map(fn ($rows): int => $rows->sum('quantity'));
        foreach ($items as $item) {
            $variant = $variants->get($item['variant_id']);
            if (! $variant || ! $variant->product || $variant->product->trashed()
                || ! $variant->canBeFulfilledAtQuantity($quantities[$item['variant_id']])
                || $variant->values->pluck('id')->sort()->values()->all() !== $item['option_value_ids']) {
                throw ValidationException::withMessages(['accept' => 'Un producto ha cambiado o no tiene existencias suficientes. Contacta con la tienda.']);
            }
        }

        return $variants;
    }

    public function recordPayments(DesignQuote $quote, Order $order): void
    {
        $shares = DB::table('manual_quote_shares')->where('design_quote_id', $quote->id)->get();
        foreach ($shares as $share) {
            if (! $share->paid_at) {
                continue;
            }
            if ($share->paid_method === 'manual') {
                $order->transactions()->firstOrCreate([
                    'driver' => 'manual',
                    'reference' => 'manual-quote-share-'.$share->id,
                ], [
                    'success' => true, 'type' => 'capture', 'amount' => $share->amount,
                    'status' => 'succeeded', 'meta' => ['manual_quote_share_id' => $share->id],
                ]);
            }
            $attempts = DB::table('manual_quote_payment_attempts')
                ->where('manual_quote_share_id', $share->id)->where('status', 'paid')->get();
            foreach ($attempts as $attempt) {
                $order->transactions()->firstOrCreate([
                    'driver' => 'stripe',
                    'reference' => $attempt->stripe_payment_intent,
                ], [
                    'success' => true, 'type' => 'capture', 'amount' => $share->amount,
                    'status' => 'succeeded',
                    'meta' => ['manual_quote_share_id' => $share->id, 'checkout_session_id' => $attempt->stripe_session_id],
                ]);
            }
        }
    }

    private function taxBreakdown(int $amount, DesignQuote $quote, Currency $currency): TaxBreakdown
    {
        return new TaxBreakdown(collect([new TaxBreakdownAmount(
            price: new Price($amount, $currency),
            identifier: 'manual-quote-vat',
            description: 'IVA del presupuesto',
            percentage: $quote->vat_basis_points / 100,
        )]));
    }
}
