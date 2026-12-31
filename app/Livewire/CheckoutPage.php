<?php

namespace App\Livewire;

use App\Support\MinimumOrder;
use App\Support\OrderConfirmationEmails;
use App\Support\ProductPersonalization;
use App\Support\StripeCheckout;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Lunar\DataTypes\ShippingOption;
use Lunar\Exceptions\Carts\CartException;
use Lunar\Facades\CartSession;
use Lunar\Facades\Payments;
use Lunar\Facades\ShippingManifest;
use Lunar\Models\Cart;
use Lunar\Models\Country;
use Lunar\Models\Order;
use RuntimeException;

class CheckoutPage extends Component
{
    public array $shipping = [];

    public array $billing = [];

    public int $currentStep = 1;

    public bool $shippingIsBilling = true;

    public ?string $chosenShipping = null;

    public string $paymentMethod = 'bank-transfer';

    #[Locked]
    public array $steps = [
        'shipping_address' => 1,
        'shipping_option' => 2,
        'billing_address' => 3,
        'payment' => 4,
    ];

    public function mount(): void
    {
        if (! $this->cart || $this->cart->lines->isEmpty()) {
            $this->redirectRoute('home');

            return;
        }

        if ($this->hasUnpricedPersonalization($this->cart)) {
            $this->addError('checkout', 'La personalización no está disponible en este momento. Contacta con la tienda.');
        }

        $this->shipping = $this->cart->shippingAddress?->only($this->addressFields()) ?? [];
        $this->billing = $this->cart->billingAddress?->only($this->addressFields()) ?? [];
        $this->determineCheckoutStep();
    }

    public function getCartProperty(): ?Cart
    {
        return CartSession::current();
    }

    public function determineCheckoutStep(): void
    {
        $this->currentStep = $this->cart->isShippable()
            ? $this->steps['shipping_address']
            : $this->steps['billing_address'];

        if ($this->cart->isShippable()) {
            if (! $this->cart->shippingAddress) {
                return;
            }

            $this->currentStep = $this->steps['shipping_option'];
            $this->chosenShipping = $this->shippingOption?->getIdentifier();

            if (! $this->shippingOption) {
                return;
            }

            $this->currentStep = $this->steps['billing_address'];
        }

        if ($this->cart->billingAddress) {
            $this->currentStep = $this->steps['payment'];
        }
    }

    public function saveAddress(string $type): void
    {
        abort_unless(in_array($type, ['shipping', 'billing'], true), 404);
        abort_unless($this->cart && $this->cart->lines->isNotEmpty(), 404);
        $this->{$type}['country_id'] = Country::query()->where('iso2', 'ES')->value('id');
        $validated = $this->validate($this->getAddressValidation($type))[$type];
        $cart = $this->cart;

        DB::transaction(function () use ($cart, $type, $validated): void {
            if ($type === 'shipping') {
                $cart->setShippingAddress([...$validated, 'shipping_option' => null]);

                if ($this->shippingIsBilling) {
                    $cart->setBillingAddress($validated);
                    $this->billing = $validated;
                }
            } else {
                $cart->setBillingAddress($validated);
            }
        });

        $this->refreshCart();
        $this->determineCheckoutStep();
        $this->dispatch('checkout-step-changed', step: $this->currentStep);
    }

    public function saveShippingOption(): void
    {
        abort_unless($this->cart?->shippingAddress, 404);
        $option = $this->shippingOptions->first(
            fn (ShippingOption $option) => $option->getIdentifier() === $this->chosenShipping
        );

        if (! $option) {
            throw ValidationException::withMessages([
                'chosenShipping' => 'Select an available shipping method.',
            ]);
        }

        try {
            $this->cart->setShippingOption($option);
        } catch (CartException $exception) {
            $this->addError('chosenShipping', $exception->getMessage());

            return;
        }

        $this->refreshCart();
        $this->determineCheckoutStep();
        $this->dispatch('checkout-step-changed', step: $this->currentStep);
    }

    public function checkout(StripeCheckout $stripeCheckout, OrderConfirmationEmails $confirmationEmails): void
    {
        $cart = $this->cart;
        abort_unless($cart && $cart->lines->isNotEmpty(), 404);

        if ($this->hasUnpricedPersonalization($cart)) {
            report(new RuntimeException('El cálculo del precio de personalización no está configurado en Lunar.'));
            $this->addError('checkout', 'La personalización no está disponible en este momento. Contacta con la tienda.');

            return;
        }

        try {
            $checkout = DB::transaction(function () use ($cart, $stripeCheckout, $confirmationEmails): array {
                $cart = Cart::query()->lockForUpdate()->findOrFail($cart->id);
                abort_if($cart->completedOrders()->exists(), 409);

                foreach (['billing', ...($cart->isShippable() ? ['shipping'] : [])] as $type) {
                    $address = $type === 'billing' ? $cart->billingAddress : $cart->shippingAddress;
                    Validator::make(
                        [$type => $address?->only($this->addressFields()) ?? []],
                        $this->getAddressValidation($type)
                    )->validate();
                }

                if ($cart->isShippable() && ! $cart->getShippingOption()) {
                    throw ValidationException::withMessages([
                        'checkout' => 'Select an available shipping method before placing your order.',
                    ]);
                }

                $this->validate([
                    'paymentMethod' => ['required', Rule::in(['bank-transfer', 'stripe'])],
                ]);

                if ($this->paymentMethod === 'stripe' && ! $stripeCheckout->isConfigured()) {
                    throw ValidationException::withMessages([
                        'paymentMethod' => 'El pago con tarjeta no está disponible en este momento. Contacta con la tienda.',
                    ]);
                }

                $accountHolder = trim((string) config('lunar.payments.types.bank-transfer.account_holder'));
                $iban = trim((string) config('lunar.payments.types.bank-transfer.iban'));

                if (
                    $this->paymentMethod === 'bank-transfer'
                    && ($accountHolder === '' || $iban === '')
                ) {
                    throw ValidationException::withMessages([
                        'checkout' => 'La transferencia bancaria no está disponible en este momento. Contacta con la tienda.',
                    ]);
                }

                if (! ProductPersonalization::stockIsAvailable($cart)) {
                    throw ValidationException::withMessages([
                        'checkout' => 'No hay existencias suficientes para todas las unidades de un producto.',
                    ]);
                }

                // Re-run Lunar's stock and availability validators, including resumed draft orders.
                $cart->updateLines($cart->lines->map(fn ($line) => [
                    'id' => $line->id,
                    'quantity' => $line->quantity,
                ]));

                $order = $cart->createOrder();

                if ($this->paymentMethod === 'stripe') {
                    $order->update([
                        'meta' => array_merge((array) $order->meta, ['payment_method' => 'stripe']),
                    ]);

                    return ['order_id' => $order->id, 'payment_method' => 'stripe'];
                }

                $payment = Payments::driver('bank-transfer')->order($order)->withData([
                    'meta' => [
                        'payment_method' => 'bank-transfer',
                        'bank_transfer' => ['account_holder' => $accountHolder, 'iban' => $iban],
                    ],
                ])->authorize();

                if (! $payment?->success || ! $payment->orderId) {
                    throw ValidationException::withMessages([
                        'checkout' => 'Your order could not be placed. Please try again.',
                    ]);
                }

                $confirmationEmails->recordOrder($order, 'order');
                $confirmationEmails->recordAdminOrder($order);

                return ['order_id' => $payment->orderId, 'payment_method' => 'bank-transfer'];
            });
        } catch (CartException $exception) {
            $this->addError('checkout', $exception->getMessage());

            return;
        }

        $orderId = $checkout['order_id'];

        if ($checkout['payment_method'] === 'stripe') {
            try {
                $order = Order::query()->findOrFail($orderId);
                $session = $stripeCheckout->createSession($order);
                $meta = (array) $order->meta;
                $meta['payment_method'] = 'stripe';
                $meta['stripe'] = [
                    'checkout_session_id' => $session['id'],
                    'checkout_url' => $session['url'],
                    'expires_at' => $session['expires_at'],
                ];

                DB::transaction(function () use ($order, $meta, $confirmationEmails): void {
                    $order->update([
                        'status' => 'awaiting-payment',
                        'placed_at' => now(),
                        'meta' => $meta,
                    ]);

                    $confirmationEmails->recordOrder($order, 'order');
                    $confirmationEmails->recordAdminOrder($order);
                });
            } catch (ConnectionException|RequestException $exception) {
                report($exception);
                $this->addError('checkout', 'No se pudo iniciar el pago con tarjeta. Inténtalo de nuevo.');

                return;
            }

            session()->put('storefront.order_id', $orderId);
            CartSession::forget(delete: false);
            $this->redirect($session['url']);

            return;
        }

        session()->put('storefront.order_id', $orderId);
        CartSession::forget(delete: false);
        $this->redirectRoute('checkout-success.view');
    }

    private function hasUnpricedPersonalization(Cart $cart): bool
    {
        return ! ProductPersonalization::pricingIsConfigured()
            && $cart->lines->contains(fn ($line): bool => (bool) data_get($line->meta, 'personalization.options', []));
    }

    public function getShippingOptionsProperty(): Collection
    {
        return $this->cart ? ShippingManifest::getOptions($this->cart) : collect();
    }

    public function getShippingOptionProperty(): ?ShippingOption
    {
        return $this->cart?->getShippingOption();
    }

    protected function getAddressValidation(string $type): array
    {
        return [
            "{$type}.first_name" => ['required', 'string', 'max:255'],
            "{$type}.last_name" => ['required', 'string', 'max:255'],
            "{$type}.line_one" => ['required', 'string', 'max:255'],
            "{$type}.country_id" => ['required', 'integer', Rule::exists(Country::class, 'id')->where('iso2', 'ES')],
            "{$type}.city" => ['required', 'string', 'max:255'],
            "{$type}.postcode" => ['required', 'string', 'max:50'],
            "{$type}.company_name" => ['nullable', 'string', 'max:255'],
            "{$type}.line_two" => ['nullable', 'string', 'max:255'],
            "{$type}.line_three" => ['nullable', 'string', 'max:255'],
            "{$type}.state" => ['nullable', 'string', 'max:255'],
            "{$type}.contact_email" => ['required', 'email', 'max:255'],
            "{$type}.contact_phone" => ['nullable', 'string', 'max:50'],
        ];
    }

    protected function addressFields(): array
    {
        return [
            'first_name', 'last_name', 'line_one', 'line_two', 'line_three',
            'country_id', 'city', 'postcode', 'company_name', 'state',
            'contact_email', 'contact_phone',
        ];
    }

    protected function refreshCart(): void
    {
        $this->cart?->refresh();
        unset($this->cart, $this->shippingOption, $this->shippingOptions);
        $this->dispatch('cartUpdated');
    }

    public function render(): View
    {
        return view('livewire.checkout-page', [
            'cart' => $this->cart,
            'minimumOrderRemaining' => MinimumOrder::remaining($this->cart),
            'stockIsAvailable' => ! $this->cart || ProductPersonalization::stockIsAvailable($this->cart),
        ])
            ->layout('layouts.checkout');
    }
}
