<div x-data="{ pendingUploads: {}, failedUploads: {} }"
    x-on:livewire-upload-start="pendingUploads[$event.detail.property] = true; delete failedUploads[$event.detail.property]"
    x-on:livewire-upload-finish="delete pendingUploads[$event.detail.property]; if ($event.target.files[0].size > 5 * 1024 * 1024 || ($event.target.files[0].type !== '' && !['image/png', 'image/jpeg'].includes($event.target.files[0].type))) failedUploads[$event.detail.property] = true"
    x-on:livewire-upload-error="delete pendingUploads[$event.detail.property]; failedUploads[$event.detail.property] = true"
    x-on:livewire-upload-cancel="delete pendingUploads[$event.detail.property]; failedUploads[$event.detail.property] = true">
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
                                <input type="checkbox" value="{{ $key }}" wire:model.live="selection"
                                    x-bind:disabled="Boolean(pendingUploads['images.{{ $key }}'])"
                                    x-on:change="if (!$event.target.checked) delete failedUploads['images.{{ $key }}']" />
                                {{ $option['label'] }}
                            </label>
                            @if (in_array($key, $selection, true))
                                @if ($key === 'back_name')
                                    @unless ($multipleGarments)
                                        <label for="player-name-{{ $purchasable->id }}" class="mt-2 block text-xs">Nombre del jugador</label>
                                        <input id="player-name-{{ $purchasable->id }}" class="mt-1 w-full rounded-lg border border-ink/20 p-2 text-sm" type="text" maxlength="50" wire:model="playerName" />
                                        @error('playerName')<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                                    @endunless
                                @elseif ($key === 'back_number')
                                    @unless ($multipleGarments)
                                        <label for="player-number-{{ $purchasable->id }}" class="mt-2 block text-xs">Número</label>
                                        <input id="player-number-{{ $purchasable->id }}" class="mt-1 w-full rounded-lg border border-ink/20 p-2 text-sm" type="text" inputmode="numeric" maxlength="10" wire:model="playerNumber" />
                                        @error('playerNumber')<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                                    @endunless
                                @elseif ($option['kind'] === 'image')
                                    <div x-data="{ uploading: false, uploaded: false, tooLarge: false, invalidType: false, failed: false, progress: 0 }"
                                        x-on:livewire-upload-start="uploading = true; uploaded = false; failed = false; tooLarge = $event.target.files[0].size > 5 * 1024 * 1024; invalidType = $event.target.files[0].type !== '' && !['image/png', 'image/jpeg'].includes($event.target.files[0].type); progress = 0"
                                        x-on:livewire-upload-progress="progress = $event.detail.progress"
                                        x-on:livewire-upload-finish="uploading = false; uploaded = !tooLarge && !invalidType"
                                        x-on:livewire-upload-cancel="uploading = false; uploaded = false; failed = true"
                                        x-on:livewire-upload-error="uploading = false; uploaded = false; failed = true; $wire.set('images.{{ $key }}', null)">
                                        <label for="personalization-image-{{ $key }}-{{ $purchasable->id }}" class="mt-2 block text-xs">Imagen opcional (PNG o JPG, máximo 5 MB)</label>
                                        <input id="personalization-image-{{ $key }}-{{ $purchasable->id }}" class="mt-2 block w-full text-xs file:mr-3 file:cursor-pointer file:rounded-full file:border-0 file:bg-accent file:px-4 file:py-2 file:font-semibold file:text-white hover:file:bg-ink" type="file" accept="image/png,image/jpeg" wire:model="images.{{ $key }}" x-ref="file" x-bind:disabled="uploading" />
                                        <div x-cloak x-show="uploading" class="mt-2 text-xs" role="status">
                                            <span>Subiendo imagen: <span x-text="progress"></span>%</span>
                                            <progress class="mt-1 block w-full" max="100" x-bind:value="progress" aria-label="Progreso de carga de la imagen"></progress>
                                        </div>
                                        <p x-cloak x-show="uploaded" class="mt-2 text-xs font-semibold text-green-700" role="status">✓ Imagen cargada</p>
                                        <p x-cloak x-show="tooLarge" class="mt-2 text-xs text-red-700" role="alert">La imagen no puede superar 5 MB. Contacta con la tienda para enviarla por otro medio.</p>
                                        <p x-cloak x-show="invalidType && !tooLarge" class="mt-2 text-xs text-red-700" role="alert">La imagen debe ser un archivo PNG o JPG.</p>
                                        <p x-cloak x-show="failed && !tooLarge && !invalidType" class="mt-2 text-xs text-red-700" role="alert">No se ha podido cargar la imagen. Comprueba el archivo y vuelve a intentarlo.</p>
                                        <button x-cloak x-show="!uploading && (uploaded || failed || tooLarge || invalidType)" type="button" class="mt-2 text-xs font-semibold text-accent"
                                            x-on:click="$wire.set('images.{{ $key }}', null); $refs.file.value = ''; uploaded = false; failed = false; tooLarge = false; invalidType = false; delete failedUploads['images.{{ $key }}']">Quitar imagen</button>
                                        <p class="mt-1 text-xs text-muted">Si supera 5 MB, envíanosla por otro medio tras contactar con la tienda.</p>
                                        @error('images.'.$key)<p x-show="!tooLarge && !invalidType && !failed" class="mt-1 text-xs text-red-700" role="alert">No se ha podido utilizar la imagen. Debe ser PNG o JPG y no superar 5 MB.</p>@enderror
                                    </div>
                                @else
                                    <p class="mt-1 text-xs text-muted">Concretaremos el diseño por contacto directo.</p>
                                @endif
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach
            <p class="text-sm font-semibold" aria-live="polite">Personalización: {{ $this->personalizationCharge }} € por prenda, sin impuestos.</p>
            @if ($this->personalizedUnitPrice)
                <p class="text-sm font-semibold" aria-live="polite">Precio por prenda con personalización: {{ $this->personalizedUnitPrice->formatted() }} <span class="text-xs font-normal text-muted">(sin impuestos y antes de descuentos)</span></p>
            @endif
            <label for="personalization-notes-{{ $purchasable->id }}" class="block text-xs font-semibold">Observaciones o solicitud de otro diseño</label>
            <textarea id="personalization-notes-{{ $purchasable->id }}" class="w-full rounded-lg border border-ink/20 p-3 text-sm" maxlength="500" wire:model="personalizationNotes"></textarea>
            <p class="text-xs text-muted">Los detalles de otros diseños se acordarán por contacto directo.</p>
            @error('personalizationNotes')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
            @error('selection')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
            @error('selection.*')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
        </fieldset>
    @endif
    @if ($this->personalizationOptions && ! $multipleGarments)
        <button type="button" class="button-secondary mb-4" wire:click="startGarmentList">Añadir varias prendas con nombres y tallas diferentes</button>
    @endif
    @if ($multipleGarments)
        <div class="mb-6 space-y-4">
            <p class="text-sm font-semibold">Prendas</p>
            <p class="text-xs text-muted">Las opciones, imágenes y observaciones se aplicarán a todas las prendas. Introduce la talla, nombre y dorsal de cada una en la lista; cambiar la talla de arriba reinicia la lista.</p>
            @foreach ($garments as $index => $garment)
                <fieldset class="space-y-2 rounded-xl border border-ink/15 p-4" wire:key="garment-{{ $index }}">
                    <legend class="text-sm font-semibold">Prenda {{ $index + 1 }}</legend>
                    <label class="block text-xs" for="garment-variant-{{ $index }}">Talla o variante</label>
                    <select id="garment-variant-{{ $index }}" class="w-full rounded-lg border border-ink/20 p-2 text-sm" wire:model.live="garments.{{ $index }}.variant">
                        @foreach ($this->availableVariants as $variant)
                            <option value="{{ $variant->id }}">{{ $variant->getOption() ?: $variant->sku }}</option>
                        @endforeach
                    </select>
                    @error('garments.'.$index.'.variant')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                    @if ($this->garmentPersonalizedPrices[$index] ?? null)
                        <p class="text-xs font-semibold">Precio por prenda con personalización: {{ $this->garmentPersonalizedPrices[$index]->formatted() }} (sin impuestos y antes de descuentos)</p>
                    @endif
                    @if (in_array('back_name', $selection, true))
                        <label class="block text-xs" for="garment-name-{{ $index }}">Nombre del jugador</label>
                        <input id="garment-name-{{ $index }}" class="w-full rounded-lg border border-ink/20 p-2 text-sm" type="text" maxlength="50" wire:model="garments.{{ $index }}.name" />
                        @error('garments.'.$index.'.name')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                    @endif
                    @if (in_array('back_number', $selection, true))
                        <label class="block text-xs" for="garment-number-{{ $index }}">Dorsal</label>
                        <input id="garment-number-{{ $index }}" class="w-full rounded-lg border border-ink/20 p-2 text-sm" type="text" inputmode="numeric" maxlength="10" wire:model="garments.{{ $index }}.number" />
                        @error('garments.'.$index.'.number')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                    @endif
                    @if (count($garments) > 1)
                        <button type="button" class="text-xs font-semibold text-accent" wire:click="removeGarment({{ $index }})">Eliminar prenda</button>
                    @endif
                </fieldset>
            @endforeach
            <button type="button" class="button-secondary" wire:click="addGarment">Añadir otra prenda</button>
            @error('garments')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
        </div>
    @endif
    @unless ($multipleGarments)
        <div class="w-24 shrink-0">
            <label for="quantity-{{ $purchasable->id }}" class="mb-2 block text-xs font-semibold">Cantidad</label>
            <input class="min-h-13 w-full rounded-full border border-ink/20 bg-white px-3 py-3.5 text-center text-sm" type="number"
                id="quantity-{{ $purchasable->id }}" min="1" max="10000" step="1" wire:model.live="quantity" />
        </div>
    @endunless
    @php($summary = $this->selectionSummary)
    <div class="@container mt-4 rounded-2xl border border-ink/15 bg-white p-4">
        <div class="@2xl:flex @2xl:items-center @2xl:gap-4">
            <div class="@2xl:min-w-0 @2xl:flex-1" aria-live="polite">
                <p class="text-sm font-bold">Tu selección</p>
                @if ($summary)
                    <p class="mt-1 text-xs text-muted">{{ $summary['quantity'] }} {{ $summary['quantity'] === 1 ? 'unidad' : 'unidades' }}</p>
                    <dl class="mt-4 space-y-2 text-sm">
                        <div class="flex justify-between gap-4"><dt>Precio web sin IVA</dt><dd class="font-semibold">{{ $summary['base']->formatted() }}</dd></div>
                        <div class="flex justify-between gap-4"><dt>Personalización sin IVA</dt><dd class="font-semibold">{{ $summary['personalization']->formatted() }}</dd></div>
                        <div class="flex justify-between gap-4 border-t border-ink/15 pt-2"><dt>Total prendas sin IVA</dt><dd class="font-bold">{{ $summary['total']->formatted() }}</dd></div>
                    </dl>
                    <p class="mt-2 text-xs text-muted">Importe estimado antes de descuentos. El carrito aplicará los precios y descuentos vigentes.</p>
                @else
                    <p class="mt-2 text-xs text-red-700">No se puede calcular el importe. Revisa las tallas y cantidades o contacta con la tienda.</p>
                @endif
            </div>
            <div class="mt-4 grid gap-3 sm:grid-cols-2 @2xl:mt-0">
                <button type="button" class="button-secondary w-full" wire:click="addToCart(false)" wire:loading.attr="disabled" wire:target="addToCart" x-bind:disabled="Object.keys(pendingUploads).length > 0 || Object.keys(failedUploads).length > 0">
                    <span wire:loading.remove wire:target="addToCart">Añadir y seguir comprando</span><span wire:loading wire:target="addToCart" role="status">Añadiendo…</span>
                </button>
                <button type="button" class="button-primary w-full" wire:click="addToCart(true)" wire:loading.attr="disabled" wire:target="addToCart" x-bind:disabled="Object.keys(pendingUploads).length > 0 || Object.keys(failedUploads).length > 0">
                    <span wire:loading.remove wire:target="addToCart">Tramitar compra</span><span wire:loading wire:target="addToCart" role="status">Añadiendo…</span>
                </button>
            </div>
        </div>
    </div>
    @error('quantity')<p class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
</div>
