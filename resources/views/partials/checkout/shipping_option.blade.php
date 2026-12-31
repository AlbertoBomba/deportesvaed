<form wire:submit="saveShippingOption"
      class="checkout-panel scroll-mt-[var(--store-sticky-offset)]" data-checkout-step="{{ $step }}">
    <div class="flex flex-wrap items-center justify-between gap-4 px-6 pt-6 pb-1 last:pb-6 sm:px-8">
        <h2 class="panel-title flex items-center gap-4">
            <x-player-shirt :number="$step" :active="$currentStep >= $step" /> Método de envío
        </h2>

        @if ($currentStep > $step)
            <button class="button-secondary min-h-11"
                    type="button"
                    wire:click.prevent="$set('currentStep', {{ $step }})">
                Editar
            </button>
        @endif
    </div>

    @if ($currentStep >= $step)
        <div class="p-6 sm:p-8 sm:pt-6">
            @if ($currentStep == $step)
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @forelse ($this->shippingOptions as $option)
                        <label class="choice-card flex-row items-center gap-4" for="{{ $option->getIdentifier() }}">
                            <span class="choice-icon"><x-store-icon name="truck" class="size-6" /></span>
                            <span class="min-w-0 flex-1 font-black">{{ $option->getName() }}</span>
                            <span class="text-lg font-black tabular-nums">{{ $option->getPrice()->formatted() }}</span>
                            <input class="size-5 shrink-0"
                                   type="radio"
                                   wire:model.live="chosenShipping"
                                   name="shippingOption"
                                   value="{{ $option->getIdentifier() }}"
                                   id="{{ $option->getIdentifier() }}" />
                        </label>
                    @empty
                        <p class="col-span-full text-sm text-amber-800" role="alert">
                            No hay métodos de envío disponibles para esta dirección. Contacta con la tienda.
                        </p>
                    @endforelse
                </div>

                @if ($errors->has('chosenShipping'))
                    <p class="mt-4 text-sm text-red-700">
                        {{ $errors->first('chosenShipping') }}
                    </p>
                @endif
            @elseif($currentStep > $step && $this->shippingOption)
                <dl class="flex max-w-md flex-wrap text-sm">
                    <dt class="w-1/2 font-medium">
                        {{ $this->shippingOption->getDescription() }}
                    </dt>

                    <dd class="w-1/2 text-right">
                        {{ $this->shippingOption->getPrice()->formatted() }}
                    </dd>
                </dl>
            @endif

            @if ($step == $currentStep)
                <div class="mt-7">
                    <button class="button-primary min-h-14 w-full text-base sm:w-auto"
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="saveShippingOption"
                            @disabled($this->shippingOptions->isEmpty())
                            wire:key="shipping_submit_btn">
                        <span wire:loading.remove.delay
                              wire:target="saveShippingOption">
                            Confirmar envío
                        </span>
                        <span wire:loading.delay
                              wire:target="saveShippingOption">
                            <svg class="w-5 h-5 text-white animate-spin"
                                 xmlns="http://www.w3.org/2000/svg"
                                 fill="none"
                                 viewBox="0 0 24 24">
                                <circle class="opacity-25"
                                        cx="12"
                                        cy="12"
                                        r="10"
                                        stroke="currentColor"
                                        stroke-width="4"></circle>
                                <path class="opacity-75"
                                      fill="currentColor"
                                      d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                </path>
                            </svg>
                        </span>
                    </button>
                </div>
            @endif
        </div>
    @endif
</form>
