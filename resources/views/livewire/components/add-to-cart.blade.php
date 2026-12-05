<div>
    @if ($this->personalizationOptions)
        <fieldset class="mb-6 space-y-4">
            <legend class="text-sm font-bold">Personaliza tu prenda</legend>
            <p class="text-xs text-muted">Opcional. 2 € por zona y prenda, sin impuestos, aunque elijas varias opciones en la misma zona.</p>
            @foreach (collect($this->personalizationOptions)->groupBy('zone', preserveKeys: true) as $zone => $options)
                <div class="space-y-3 rounded-xl border border-ink/15 p-4">
                    <p class="text-sm font-bold">{{ $zone }}</p>
                    @foreach ($options as $key => $option)
                        <div wire:key="personalization-{{ $key }}">
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" value="{{ $key }}" wire:model.live="selection" />
                                {{ $option['label'] }}
                            </label>
                            @if (in_array($key, $selection, true))
                                @if ($key === 'back_name')
                                    <label for="player-name-{{ $purchasable->id }}" class="mt-2 block text-xs">Nombre del jugador</label>
                                    <input id="player-name-{{ $purchasable->id }}" class="mt-1 w-full rounded-lg border border-ink/20 p-2 text-sm" type="text" maxlength="50" wire:model="playerName" />
                                    @error('playerName')<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                                @elseif ($key === 'back_number')
                                    <label for="player-number-{{ $purchasable->id }}" class="mt-2 block text-xs">Número</label>
                                    <input id="player-number-{{ $purchasable->id }}" class="mt-1 w-full rounded-lg border border-ink/20 p-2 text-sm" type="text" inputmode="numeric" maxlength="10" wire:model="playerNumber" />
                                    @error('playerNumber')<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                                @elseif ($option['kind'] === 'image')
                                    <label for="personalization-image-{{ $key }}-{{ $purchasable->id }}" class="mt-2 block text-xs">Imagen opcional (PNG o JPG, máximo 5 MB)</label>
                                    <input id="personalization-image-{{ $key }}-{{ $purchasable->id }}" class="mt-2 block w-full text-xs file:mr-3 file:cursor-pointer file:rounded-full file:border-0 file:bg-accent file:px-4 file:py-2 file:font-semibold file:text-white hover:file:bg-ink" type="file" accept="image/png,image/jpeg" wire:model="images.{{ $key }}" />
                                    <p class="mt-1 text-xs text-muted">Si supera 5 MB, envíanosla por otro medio tras contactar con la tienda.</p>
                                    @error('images.'.$key)<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                                @else
                                    <p class="mt-1 text-xs text-muted">Concretaremos el diseño por contacto directo.</p>
                                @endif
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach
            <p class="text-sm font-semibold" aria-live="polite">Personalización: {{ $this->personalizationCharge }} € por prenda, sin impuestos.</p>
            <label for="personalization-notes-{{ $purchasable->id }}" class="block text-xs font-semibold">Observaciones o solicitud de otro diseño</label>
            <textarea id="personalization-notes-{{ $purchasable->id }}" class="w-full rounded-lg border border-ink/20 p-3 text-sm" maxlength="500" wire:model="personalizationNotes"></textarea>
            <p class="text-xs text-muted">Los detalles de otros diseños se acordarán por contacto directo.</p>
            @error('personalizationNotes')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
            @error('selection')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
            @error('selection.*')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
        </fieldset>
    @endif
    <div class="flex items-end gap-3">
        <div class="w-24 shrink-0">
            <label for="quantity-{{ $purchasable->id }}" class="mb-2 block text-xs font-semibold">Cantidad</label>
            <input class="min-h-13 w-full rounded-full border border-ink/20 bg-white px-3 py-3.5 text-center text-sm" type="number"
                id="quantity-{{ $purchasable->id }}" min="1" max="10000" step="1" wire:model.live="quantity" />
        </div>
        <button type="button" class="button-primary min-h-13 flex-1" wire:click="addToCart" wire:loading.attr="disabled" wire:target="addToCart,images">
            <span wire:loading.remove wire:target="addToCart">Añadir a mi bolsa</span><span wire:loading wire:target="addToCart" role="status">Añadiendo…</span><x-store-icon name="bag" />
        </button>
    </div>
    @error('quantity')<p class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
</div>
