<?php

namespace App\Support;

use App\Models\DesignQuote;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lunar\Actions\Orders\GenerateOrderReference;
use Lunar\Base\ValueObjects\Cart\TaxBreakdown;
use Lunar\Base\ValueObjects\Cart\TaxBreakdownAmount;
use Lunar\DataTypes\Price;
use Lunar\Facades\CartSession;
use Lunar\Facades\Payments;
use Lunar\Models\Currency;
use Lunar\Models\Order;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;
use RuntimeException;
use Throwable;

class DesignQuotes
{
    public function throttleRequest(string $email): void
    {
        $emailKey = 'design-quote-email:'.hash('sha256', Str::lower($email));
        $ipKey = 'design-quote-ip:'.hash('sha256', (string) request()->ip());
        if (RateLimiter::tooManyAttempts($emailKey, 5) || RateLimiter::tooManyAttempts($ipKey, 10)) {
            throw ValidationException::withMessages(['quoteEmail' => 'Has enviado varias solicitudes. Espera una hora antes de enviar otra.']);
        }
        RateLimiter::hit($emailKey, 3600);
        RateLimiter::hit($ipKey, 3600);
    }

    public function request(Product $product, array $data): DesignQuote
    {
        $variants = $product->variants()->with('values')->get()->keyBy('id');
        $garments = [];
        foreach ($data['quoteGarments'] as $garment) {
            $variant = $variants->get($garment['variant']);
            if (! $variant) {
                throw ValidationException::withMessages(['quoteGarments' => 'Selecciona una variante de este producto.']);
            }
            $garments[] = [
                'variant_id' => $variant->id,
                'quantity' => (int) $garment['quantity'],
                'option' => $variant->getOption(),
                'option_value_ids' => $variant->values->pluck('id')->sort()->values()->all(),
                'sku' => $variant->sku,
            ];
        }

        $paths = [];
        try {
            return DB::transaction(function () use ($product, $data, $garments, &$paths): DesignQuote {
                $images = [];
                foreach ($data['designImages'] as $image) {
                    $path = $image->store('design-quotes', 'local');
                    if ($path === false) {
                        throw new RuntimeException('No se ha podido guardar una imagen del diseño.');
                    }
                    $paths[] = $path;
                    $images[] = ['path' => $path, 'name' => $image->getClientOriginalName()];
                }

                $quote = DesignQuote::create([
                    'product_id' => $product->id,
                    'channel_id' => CartSession::getChannel()->id,
                    'product_name' => $product->translateAttribute('name'),
                    'name' => trim($data['quoteName']),
                    'email' => trim($data['quoteEmail']),
                    'phone' => trim($data['quotePhone']),
                    'description' => trim($data['quoteDescription']),
                    'garments' => $garments,
                    'images' => $images,
                    'status' => 'requested',
                ]);
                app(OrderConfirmationEmails::class)->recordQuoteRequest($quote);

                return $quote;
            });
        } catch (Throwable $exception) {
            if ($paths && ! Storage::disk('local')->delete($paths)) {
                report(new RuntimeException('No se han podido limpiar las imágenes de una solicitud fallida.'));
            }
            throw $exception;
        }
    }

    public function issue(DesignQuote $quote, array $data): DesignQuote
    {
        $this->authorizeStaff();
        foreach (['total_amount', 'vat_percent'] as $field) {
            $data[$field] = str_replace(',', '.', (string) ($data[$field] ?? ''));
        }
        $data = Validator::make($data, [
            'total_amount' => ['required', 'numeric', 'min:0.01', 'max:999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'vat_percent' => ['required', 'numeric', 'min:0', 'max:100', 'regex:/^\d+(\.\d{1,2})?$/'],
            'message' => ['required', 'string', 'max:5000'],
        ], [
            'total_amount.*' => 'Introduce el importe final en euros, con un máximo de dos decimales.',
            'vat_percent.*' => 'Introduce el porcentaje de IVA incluido, entre 0 y 100.',
            'message.*' => 'Introduce las condiciones del presupuesto (máximo 5000 caracteres).',
        ])->validate();

        return DB::transaction(function () use ($quote, $data): DesignQuote {
            $quote = DesignQuote::query()->lockForUpdate()->findOrFail($quote->id);
            $this->assertEditable($quote);
            $quote->update([
                'total_amount' => $this->hundredths($data['total_amount']),
                'vat_basis_points' => $this->hundredths($data['vat_percent']),
                'message' => $data['message'],
                'status' => 'quoted',
                'revision' => $quote->revision + 1,
                'offered_at' => now(),
                'emailed_at' => null,
            ]);
            app(OrderConfirmationEmails::class)->recordQuoteUpdate($quote);

            return $quote;
        });
    }

    public function renew(DesignQuote $quote): DesignQuote
    {
        $this->authorizeStaff();

        return DB::transaction(function () use ($quote): DesignQuote {
            $quote = DesignQuote::query()->lockForUpdate()->findOrFail($quote->id);
            if (! $quote->offerHasExpired() || $quote->order_id !== null || $quote->payment_method !== null) {
                throw ValidationException::withMessages(['quotation' => 'Solo se pueden renovar presupuestos caducados y sin aceptar.']);
            }
            $quote->update([
                'token' => Str::random(64),
                'revision' => $quote->revision + 1,
                'offered_at' => now(),
                'emailed_at' => null,
            ]);
            app(OrderConfirmationEmails::class)->recordQuoteUpdate($quote);

            return $quote;
        });
    }

    public function changeStatus(DesignQuote $quote, string $status): void
    {
        $this->authorizeStaff();
        abort_unless(in_array($status, ['reviewing', 'closed'], true), 422);
        DB::transaction(function () use ($quote, $status): void {
            $quote = DesignQuote::query()->lockForUpdate()->findOrFail($quote->id);
            $this->assertEditable($quote);
            $quote->update(['status' => $status]);
        });
    }

    public function sendUpdate(DesignQuote $quote): void
    {
        app(QuoteMailDelivery::class)->ensureConfigured();
        Mail::to($quote->email)->send(new DesignQuoteMail($quote));
        $quote->update(['emailed_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $address
     */
    public function createOrder(DesignQuote $quote, array $address, string $method): Order
    {
        return DB::transaction(function () use ($quote, $address, $method): Order {
            $accountHolder = trim((string) config('lunar.payments.types.bank-transfer.account_holder'));
            $iban = trim((string) config('lunar.payments.types.bank-transfer.iban'));
            if ($method === 'bank-transfer' && ($accountHolder === '' || $iban === '')) {
                throw ValidationException::withMessages(['accept' => 'La transferencia bancaria no está disponible en este momento. Contacta con la tienda.']);
            }
            $currency = Currency::query()->where('code', 'EUR')->first();
            if (! $currency || (int) $currency->factor !== 100) {
                throw ValidationException::withMessages(['accept' => 'No se puede tramitar el presupuesto en euros. Contacta con la tienda.']);
            }

            $variants = $this->availableVariants($quote);
            $quantities = $this->quantities($quote);

            $net = intdiv($quote->total_amount * 10000 + intdiv(10000 + $quote->vat_basis_points, 2), 10000 + $quote->vat_basis_points);
            $tax = $quote->total_amount - $net;
            $order = Order::create([
                'channel_id' => $quote->channel_id,
                'status' => config('lunar.orders.draft_status'),
                'customer_reference' => 'Presupuesto #'.$quote->id,
                'sub_total' => $net,
                'discount_total' => 0,
                'discount_breakdown' => [],
                'shipping_total' => 0,
                'tax_total' => $tax,
                'tax_breakdown' => $this->taxBreakdown($tax, $quote, $currency),
                'total' => $quote->total_amount,
                'currency_code' => 'EUR',
                'exchange_rate' => 1,
                'notes' => $quote->message,
                'meta' => ['design_quote_id' => $quote->id, 'shipping_included' => true, 'payment_method' => $method],
            ]);
            $order->update(['reference' => app(GenerateOrderReference::class)->execute($order)]);

            // Allocate the agreed job total across garments without losing rounding cents.
            $unitCount = $quantities->sum();
            $unit = 0;
            foreach ($quantities as $id => $quantity) {
                $variant = $variants->get($id);
                $groups = [];
                for ($index = 0; $index < $quantity; $index++, $unit++) {
                    $base = intdiv($net, $unitCount) + ($unit < $net % $unitCount ? 1 : 0);
                    $unitTax = intdiv($tax, $unitCount) + ($unit < $tax % $unitCount ? 1 : 0);
                    $key = $base.':'.$unitTax;
                    $groups[$key] = [
                        'base' => $base,
                        'tax' => $unitTax,
                        'quantity' => ($groups[$key]['quantity'] ?? 0) + 1,
                    ];
                }
                foreach ($groups as $group) {
                    $subtotal = $group['base'] * $group['quantity'];
                    $lineTax = $group['tax'] * $group['quantity'];
                    $order->lines()->create([
                        'purchasable_type' => $variant->getMorphClass(),
                        'purchasable_id' => $variant->id,
                        'type' => $variant->getType(),
                        'description' => $quote->product_name.' — Diseño presupuestado',
                        'identifier' => $variant->getIdentifier(),
                        'option' => $variant->getOption(),
                        'unit_quantity' => 1,
                        'unit_price' => $group['base'],
                        'quantity' => $group['quantity'],
                        'sub_total' => $subtotal,
                        'discount_total' => 0,
                        'tax_total' => $lineTax,
                        'tax_breakdown' => $this->taxBreakdown($lineTax, $quote, $currency),
                        'total' => $subtotal + $lineTax,
                        'meta' => ['design_quote_id' => $quote->id],
                    ]);
                }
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
                $payment = Payments::driver('bank-transfer')->order($order)->withData([
                    'meta' => [
                        'payment_method' => 'bank-transfer',
                        'bank_transfer' => ['account_holder' => $accountHolder, 'iban' => $iban],
                    ],
                ])->authorize();
                if (! $payment?->success || $payment->orderId !== $order->id) {
                    throw ValidationException::withMessages(['accept' => 'No se ha podido crear el pedido. Vuelve a intentarlo.']);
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
        });
    }

    /**
     * @return EloquentCollection<int, ProductVariant>
     */
    public function availableVariants(DesignQuote $quote): EloquentCollection
    {
        if (! $quote->product_id || ! StorefrontCatalog::products()->whereKey($quote->product_id)->exists()) {
            throw ValidationException::withMessages(['accept' => 'Este producto ya no está disponible. Contacta con la tienda.']);
        }
        $quantities = $this->quantities($quote);
        $variants = ProductVariant::query()->where('product_id', $quote->product_id)
            ->whereIn('id', $quantities->keys())->with('values')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        foreach ($quantities->keys() as $id) {
            if (! $variants->has($id)) {
                throw ValidationException::withMessages(['accept' => 'Un producto del presupuesto ya no está disponible. Contacta con la tienda.']);
            }
        }
        foreach ($quote->garments as $garment) {
            if ($variants->get($garment['variant_id'])->values->pluck('id')->sort()->values()->all() !== $garment['option_value_ids']) {
                throw ValidationException::withMessages(['accept' => 'Las tallas o colores del producto han cambiado. Contacta con la tienda para revisar el presupuesto.']);
            }
        }

        return $variants;
    }

    public function reject(DesignQuote $quote, int $revision): void
    {
        DB::transaction(function () use ($quote, $revision): void {
            $quote = DesignQuote::query()->lockForUpdate()->findOrFail($quote->id);
            $this->assertCurrentOffer($quote, $revision);
            $quote->update(['status' => 'rejected']);
        });
    }

    public function imagePath(DesignQuote $quote, int $index): string
    {
        $path = $quote->images[$index]['path'] ?? null;
        abort_unless(is_string($path) && preg_match('/\A(design-quotes|personalizations)\/[a-zA-Z0-9]+\.(jpg|jpeg|png)\z/i', $path), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return $path;
    }

    public function authorizeStaff(): void
    {
        abort_unless(Auth::guard('staff')->user()?->can('sales:manage-orders'), 403);
    }

    private function assertEditable(DesignQuote $quote): void
    {
        if ($quote->origin !== 'design' || ! in_array($quote->status, ['requested', 'reviewing', 'quoted'], true)) {
            throw ValidationException::withMessages(['quotation' => 'Este presupuesto ya no se puede modificar.']);
        }
    }

    private function assertCurrentOffer(DesignQuote $quote, int $revision): void
    {
        if ($quote->status !== 'quoted' || $quote->revision !== $revision || ! $quote->total_amount || $quote->vat_basis_points === null) {
            throw ValidationException::withMessages(['accept' => 'El presupuesto ha cambiado o ya no está disponible. Recarga la página.']);
        }
    }

    /**
     * @return Collection<int, int>
     */
    private function quantities(DesignQuote $quote): Collection
    {
        return collect($quote->garments)->groupBy('variant_id')->map(fn (Collection $rows): int => $rows->sum('quantity'));
    }

    private function hundredths(string $value): int
    {
        [$whole, $decimal] = array_pad(explode('.', $value, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($decimal, 2, '0');
    }

    private function taxBreakdown(int $amount, DesignQuote $quote, Currency $currency): TaxBreakdown
    {
        return new TaxBreakdown(collect([new TaxBreakdownAmount(
            price: new Price($amount, $currency),
            identifier: 'design-quote-vat',
            description: 'IVA incluido en el presupuesto',
            percentage: $quote->vat_basis_points / 100,
        )]));
    }
}
