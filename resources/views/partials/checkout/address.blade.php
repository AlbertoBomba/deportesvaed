@php
    $autocomplete = [
        'first_name' => 'given-name', 'last_name' => 'family-name', 'company_name' => 'organization', 'contact_phone' => 'tel',
        'contact_email' => 'email', 'line_one' => 'address-line1', 'line_two' => 'address-line2', 'line_three' => 'address-line3',
        'city' => 'address-level2', 'state' => 'address-level1', 'postcode' => 'postal-code',
    ];
@endphp
<form wire:submit="saveAddress('{{ $type }}')" class="checkout-panel">
    <div class="flex flex-wrap items-center justify-between gap-4 px-6 pt-6 pb-1 last:pb-6 sm:px-8">
        <h2 class="panel-title flex items-center gap-4"><x-player-shirt :number="$step" :active="$currentStep >= $step" />{{ $type === 'shipping' ? 'Dirección de envío' : 'Datos de facturación' }}</h2>
        @if ($type === 'shipping' && $step === $currentStep)
            <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-semibold">
                <input type="checkbox" class="size-5" wire:model="shippingIsBilling">
                Usar para facturación
            </label>
        @endif
        @if ($currentStep > $step)
            <button type="button" class="button-secondary min-h-11"
                    wire:click="$set('currentStep', {{ $step }})">Editar</button>
        @endif
    </div>
    @if ($currentStep >= $step)
        <div class="p-6 sm:p-8 sm:pt-6">
            @if ($currentStep === $step)
                <div class="grid grid-cols-1 gap-x-4 gap-y-5 sm:grid-cols-2">
                    @foreach ([
                        'first_name' => 'Nombre', 'last_name' => 'Apellidos',
                        'company_name' => 'Empresa (opcional)', 'contact_phone' => 'Teléfono (opcional)',
                        'contact_email' => 'Correo electrónico', 'line_one' => 'Dirección',
                        'line_two' => 'Piso, puerta, etc. (opcional)', 'line_three' => 'Información adicional (opcional)',
                        'city' => 'Ciudad', 'state' => 'Provincia (opcional)', 'postcode' => 'Código postal',
                    ] as $field => $label)
                        <x-input.group :label="$label" :errors="$errors->get($type.'.'.$field)"
                                       :required="in_array($field, ['first_name', 'last_name', 'contact_email', 'line_one', 'city', 'postcode'])">
                            <x-input.text wire:model="{{ $type }}.{{ $field }}"
                                          :error="$errors->has($type.'.'.$field)"
                                          :type="$field === 'contact_email' ? 'email' : ($field === 'contact_phone' ? 'tel' : 'text')"
                                          :autocomplete="$type.' '.$autocomplete[$field]" />
                        </x-input.group>
                    @endforeach
                    <x-input.group label="País" :errors="$errors->get($type.'.country_id')" required>
                        <select class="field"
                                wire:model="{{ $type }}.country_id">
                            <option value="">Selecciona un país</option>
                            @foreach ($this->countries as $country)
                                <option value="{{ $country->id }}">{{ $country->native ?: $country->name }}</option>
                            @endforeach
                        </select>
                    </x-input.group>
                </div>
                <button class="button-primary mt-7 min-h-14 w-full text-base sm:w-auto"
                        type="submit" wire:loading.attr="disabled" wire:target="saveAddress">
                    Guardar y continuar <x-store-icon class="size-4" />
                </button>
            @else
                <div class="grid gap-x-8 gap-y-1 text-sm sm:grid-cols-2">
                    @foreach (['first_name', 'last_name', 'company_name', 'line_one', 'line_two', 'line_three', 'city', 'state', 'postcode', 'contact_email', 'contact_phone'] as $field)
                        @if (! empty($this->{$type}[$field]))
                            <p>{{ $this->{$type}[$field] }}</p>
                        @endif
                    @endforeach
                    @php($country = $this->countries->firstWhere('id', $this->{$type}['country_id'] ?? null))
                    <p>{{ $country?->native ?: $country?->name }}</p>
                </div>
            @endif
        </div>
    @endif
</form>
