<div>
    <x-filament::section>
        <x-slot name="heading">Precio de compra y margen</x-slot>
        <p>Importes sin IVA. El margen se calcula sobre el precio de venta guardado, sin descuentos adicionales.</p>
        <div class="mt-4">
            <label for="purchase-cost-{{ $variantId }}">Precio de compra por unidad (€)</label>
            <x-filament::input.wrapper :valid="! $errors->has('purchaseCost')">
                <x-filament::input id="purchase-cost-{{ $variantId }}" type="number" min="0" step="0.01" wire:model="purchaseCost" />
            </x-filament::input.wrapper>
            @error('purchaseCost') <p role="alert">{{ $message }}</p> @enderror
        </div>
        <div class="mt-4">
            <x-filament::button type="button" wire:click="saveCost">Guardar precio de compra</x-filament::button>
            <x-filament::button type="button" color="gray" wire:click="$refresh">Actualizar márgenes</x-filament::button>
        </div>
        <div class="mt-4 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr><th>Grupo de clientes</th><th>Cantidad mínima</th><th>Precio de venta</th><th>Margen</th></tr>
                </thead>
                <tbody>
                    @forelse ($prices as $price)
                        <tr>
                            <td>{{ $price['group'] }}</td>
                            <td>{{ $price['quantity'] }}</td>
                            <td>{{ $price['price'] }}</td>
                            <td>{{ $price['margin'] ?? 'No disponible' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No hay precios de venta en euros guardados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="mt-4">Guarda el precio de compra para calcular los márgenes. Si cambias otros precios, guarda los cambios y actualiza los márgenes.</p>
    </x-filament::section>
</div>
