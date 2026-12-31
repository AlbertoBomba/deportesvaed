<div x-data
    x-on:checkout-step-changed="$root.querySelector(`[data-checkout-step='${$event.detail.step}']`)?.scrollIntoView({ block: 'start', behavior: 'instant' })">
    <x-page-hero compact image="images/category-customization-pexels-33650428.jpg" eyebrow="Un paso más hacia tu próxima meta" title="Ya casi es tuyo"
        :step="$cart && $cart->lines->isNotEmpty() && $cart->isShippable() ? $currentStep : null" :steps="['Dirección', 'Envío', 'Factura', 'Pago']" steps-label="Pasos de la compra">
        <x-slot:description><p>Completa tus datos y revisa tu pedido antes de confirmarlo.</p></x-slot:description>
    </x-page-hero>

    <div class="store-container py-8 lg:py-12">
        @if ($errors->any())
            <ul class="mb-6 rounded-xl border-l-4 border-red-600 bg-red-50 p-4 text-sm text-red-800" role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
        @if ($cart && $cart->lines->isNotEmpty())
        <div class="mb-6 rounded-2xl border border-ink/10 bg-white p-5">
            @unless ($stockIsAvailable)
                <p class="mb-4 text-sm font-bold text-accent" role="status">Hay productos sin existencias suficientes. Puedes solicitar un presupuesto, pero no finalizar la compra.</p>
            @endunless
            <livewire:components.quote-request wire:key="checkout-quote-request" />
        </div>
        <div class="grid grid-cols-1 items-start gap-8 lg:grid-cols-12 xl:gap-10">
            <aside class="checkout-panel min-w-0 lg:sticky lg:top-[var(--store-sticky-offset)] lg:order-last lg:col-span-5 xl:col-span-4" aria-labelledby="checkout-summary">
                <div class="panel-header">
                    <h2 id="checkout-summary" class="text-lg font-black uppercase italic">Tu equipación</h2>
                    <span class="rounded-full bg-white/15 px-3 py-1 text-xs font-bold">{{ $cart->lines->sum('quantity') }} uds.</span>
                </div>
                <div class="space-y-6 px-6 py-6">
                <div class="flow-root">
                    <div class="-my-4 divide-y divide-ink/10">
                        @foreach ($cart->lines as $line)
                            <div class="flex items-center py-4"
                                 wire:key="cart_line_{{ $line->id }}">
                                @if ($line->purchasable->getThumbnail())
                                    <img class="size-20 shrink-0 rounded-xl bg-[#eeeee8] object-contain p-1.5 mix-blend-multiply"
                                         src="{{ $line->purchasable->getThumbnail()->getUrl() }}"
                                         alt="{{ $line->purchasable->getDescription() }}" />
                                @else
                                    <span class="flex size-20 shrink-0 items-center justify-center rounded-xl bg-[#eeeee8] text-muted"><x-store-icon name="shirt" class="size-9" /></span>
                                @endif

                                <div class="ml-4 min-w-0 flex-1">
                                    <p class="leading-tight font-black uppercase italic">
                                        {{ $line->purchasable->getDescription() }}
                                    </p>

                                    <span class="block mt-1 text-xs text-muted">
                                        {{ $line->quantity }} × {{ $line->unitPrice->formatted() }} = {{ $line->subTotal->formatted() }}
                                    </span>
                                    @if ($personalizationOptions = data_get($line->meta, 'personalization.options', []))
                                        @php($personalizationCharge = new \Lunar\DataTypes\Price(\App\Support\ProductPersonalization::price($personalizationOptions, $cart->currency->factor), $cart->currency))
                                        <p class="mt-1 text-xs text-muted">Recargo de personalización: {{ $personalizationCharge->formatted() }} por prenda (sin impuestos y antes de descuentos).</p>
                                    @endif
                                    @foreach (\App\Support\ProductPersonalization::summary(data_get($line->meta, 'personalization', [])) as $detail)
                                        <p class="mt-1 text-xs text-muted">{{ $detail }}</p>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="border-t border-ink/10 pt-4">
                    <dl class="-mt-4 -mb-4 text-sm divide-y divide-ink/10">
                        <div class="flex flex-wrap py-4">
                            <dt class="w-1/2 font-medium">
                                Subtotal
                            </dt>

                            <dd class="w-1/2 text-right">
                                {{ $cart->subTotal->formatted() }}
                            </dd>
                        </div>

                        @if ($this->shippingOption)
                            <div class="flex flex-wrap py-4">
                                <dt class="w-1/2 font-medium">
                                    {{ $this->shippingOption->getDescription() }}
                                </dt>

                                <dd class="w-1/2 text-right">
                                    {{ $this->shippingOption->getPrice()->formatted() }}
                                </dd>
                            </div>
                        @endif

                        @foreach ($cart->taxBreakdown->amounts as $tax)
                            <div class="flex flex-wrap py-4">
                                <dt class="w-1/2 font-medium">
                                    {{ $tax->description }}
                                </dt>

                                <dd class="w-1/2 text-right">
                                    {{ $tax->price->formatted() }}
                                </dd>
                            </div>
                        @endforeach

                        <div class="flex flex-wrap items-baseline py-4">
                            <dt class="w-1/2 text-xl font-black">
                                Total
                            </dt>

                            <dd class="w-1/2 text-right text-3xl font-black tabular-nums">
                                {{ $cart->total->formatted() }}
                            </dd>
                        </div>
                    </dl>
                </div>
                </div>
            </aside>

            <div class="min-w-0 space-y-6 lg:col-span-7 xl:col-span-8">
                @if ($cart->isShippable())
                    @include('partials.checkout.address', [
                        'type' => 'shipping',
                        'step' => $steps['shipping_address'],
                    ])

                    @include('partials.checkout.shipping_option', [
                        'step' => $steps['shipping_option'],
                    ])
                @endif

                @include('partials.checkout.address', [
                    'type' => 'billing',
                    'step' => $steps['billing_address'],
                ])

                @include('partials.checkout.payment', [
                    'step' => $steps['payment'],
                ])
            </div>
        </div>
        @else
            <div class="empty-state"><x-store-icon name="shirt" class="size-14 text-accent" /><h2 class="panel-title text-ink">Tu bolsa está vacía.</h2><a href="{{ route('search.view') }}" class="button-primary" wire:navigate>Encuentra tu equipación <x-store-icon /></a></div>
        @endif
    </div>
</div>
