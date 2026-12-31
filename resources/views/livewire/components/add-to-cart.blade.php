<div class="space-y-6"
    x-data="{
        pendingUploads: {},
        failedUploads: {},
        highlightGarmentButton: false,
        imageLimitBytes: {{ \App\Support\ProductPersonalization::IMAGE_LIMIT_BYTES }},
        focusFirstInvalid() {
            this.$nextTick(() => {
                const target = this.$root.querySelector('[aria-invalid=true]') ?? (this.highlightGarmentButton ? this.$refs.garmentButton : null);
                target?.scrollIntoView({ block: 'center', behavior: 'smooth' });
                target?.focus({ preventScroll: true });
            });
        },
    }"
    x-on:garment-required.window="highlightGarmentButton = true"
    x-on:livewire-upload-start="pendingUploads[$event.detail.property] = true; delete failedUploads[$event.detail.property]"
    x-on:livewire-upload-finish="delete pendingUploads[$event.detail.property]; if (Array.from($event.target.files).some(file => file.size >= imageLimitBytes || (file.type !== '' && !['image/png', 'image/jpeg'].includes(file.type)))) failedUploads[$event.detail.property] = true"
    x-on:livewire-upload-error="delete pendingUploads[$event.detail.property]; failedUploads[$event.detail.property] = true"
    x-on:livewire-upload-cancel="delete pendingUploads[$event.detail.property]; failedUploads[$event.detail.property] = true">
    @php($invalid = 'border-red-600 bg-red-50 ring-2 ring-red-600/20')
    @if ($errorSummary)
        <dialog wire:key="error-summary-{{ \Illuminate\Support\Str::random(12) }}" x-init="$el.showModal()" x-on:close="focusFirstInvalid()"
            class="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl p-6 shadow-xl backdrop:bg-black/50" aria-labelledby="error-summary-title">
            <div class="flex items-center gap-3">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-red-100 text-lg font-bold text-red-700" aria-hidden="true">!</span>
                <h2 id="error-summary-title" class="text-lg font-bold">Falta completar algunos datos</h2>
            </div>
            <ul class="mt-4 space-y-2 text-sm">
                @foreach ($errorSummary as $message)
                    <li class="flex gap-2"><span class="text-red-700" aria-hidden="true">•</span><span>{{ $message }}</span></li>
                @endforeach
            </ul>
            <button type="button" autofocus class="button-primary mt-6 w-full" x-on:click="$el.closest('dialog').close()">Revisar</button>
        </dialog>
    @endif

    @if ($this->personalizationOptions)
        <fieldset>
            <legend class="text-lg font-black uppercase italic">¿Cómo la quieres?</legend>
            <div class="mt-3 grid grid-cols-2 gap-3">
                <label class="choice-card gap-2 p-4">
                    <input type="radio" class="sr-only" wire:model.live="designMode" value="0" x-bind:disabled="Object.keys(pendingUploads).length > 0" />
                    <span class="choice-icon size-10"><x-store-icon name="shirt" /></span>
                    <span class="block font-black">Personalizar aquí</span>
                    <span class="block text-sm text-muted">Nombre, dorsal y logos</span>
                </label>
                <label class="choice-card gap-2 p-4">
                    <input type="radio" class="sr-only" wire:model.live="designMode" value="1" x-bind:disabled="Object.keys(pendingUploads).length > 0" />
                    <span class="choice-icon size-10"><x-store-icon name="download" class="rotate-180" /></span>
                    <span class="block font-black">Subir mi diseño</span>
                    <span class="block text-sm text-muted">Te enviamos presupuesto</span>
                </label>
            </div>
        </fieldset>
        @if ($this->colorValues->isNotEmpty())
            <fieldset>
                <legend class="text-lg font-black uppercase italic">Color</legend>
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach ($this->colorValues as $color)
                        <button type="button" wire:click="selectColor({{ $color['value']->id }})"
                            x-bind:disabled="Object.keys(pendingUploads).length > 0"
                            aria-pressed="{{ $selectedColor === $color['value']->id ? 'true' : 'false' }}"
                            @class([
                                'flex w-24 flex-col items-center gap-1.5 rounded-xl border-2 bg-white p-2 text-xs font-bold transition-colors',
                                'border-accent' => $selectedColor === $color['value']->id,
                                'border-ink/10 hover:border-ink/50' => $selectedColor !== $color['value']->id,
                            ])>
                            @if ($color['variant']->images->first())
                                <img src="{{ $color['variant']->images->first()->getAvailableUrl(['small']) }}" alt="" class="size-18 rounded-lg bg-[#eeeee8] object-contain mix-blend-multiply" />
                            @endif
                            {{ $color['value']->translate('name') }}
                        </button>
                    @endforeach
                </div>
            </fieldset>
        @endif
    @endif

    @if ($designMode && $this->personalizationOptions)
        @include('livewire.components.design-quote-request')
    @else
        @if ($this->personalizationOptions)
            <fieldset @class(['space-y-3 rounded-2xl', 'p-3 '.$invalid => $errors->has('selection') || $errors->has('selection.*')])>
                <legend class="text-lg font-black uppercase italic">Personalización <span class="text-sm font-normal text-muted normal-case not-italic">(opcional)</span></legend>
                @foreach (collect($this->personalizationOptions)->groupBy('zone', preserveKeys: true) as $zone => $options)
                    <div class="rounded-2xl border border-ink/10 bg-white p-4">
                        <div class="flex items-center justify-between gap-3">
                            <p class="font-black">{{ $zone }}</p>
                            @if ($this->zonePriceLabel)
                                <span class="rounded-full bg-orange-50 px-2.5 py-1 text-xs font-bold text-orange-900">+{{ $this->zonePriceLabel }} / prenda · IVA incluido</span>
                            @endif
                        </div>
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach ($options as $key => $option)
                                <label wire:key="personalization-{{ $key }}" class="inline-flex min-h-11 cursor-pointer items-center rounded-full border-2 border-ink/20 px-4 text-sm font-semibold transition-colors hover:border-ink has-checked:border-accent has-checked:bg-accent has-checked:text-white has-focus-visible:ring-2 has-focus-visible:ring-accent has-disabled:cursor-not-allowed has-disabled:opacity-50">
                                    <input type="checkbox" class="sr-only" value="{{ $key }}" wire:model.live="selection"
                                        x-bind:disabled="Boolean(pendingUploads['images.{{ $key }}'])"
                                        x-on:change="if (!$event.target.checked) delete failedUploads['images.{{ $key }}']" />
                                    {{ $option['label'] }}
                                </label>
                            @endforeach
                        </div>
                        @foreach ($options as $key => $option)
                            @if (in_array($key, $selection, true) && $option['kind'] === 'image')
                                <div wire:key="personalization-image-{{ $key }}" class="mt-3"
                                    x-data="{ uploading: false, uploaded: false, tooLarge: false, invalidType: false, failed: false, progress: 0 }"
                                    x-on:livewire-upload-start="uploading = true; uploaded = false; failed = false; tooLarge = $event.target.files[0].size >= imageLimitBytes; invalidType = $event.target.files[0].type !== '' && !['image/png', 'image/jpeg'].includes($event.target.files[0].type); progress = 0"
                                    x-on:livewire-upload-progress="progress = $event.detail.progress"
                                    x-on:livewire-upload-finish="uploading = false; uploaded = !tooLarge && !invalidType"
                                    x-on:livewire-upload-cancel="uploading = false; uploaded = false; failed = true"
                                    x-on:livewire-upload-error="uploading = false; uploaded = false; failed = true; $wire.set('images.{{ $key }}', null)">
                                    @php($hasPreview = ($images[$key] ?? null) instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile && in_array($images[$key]->getMimeType(), ['image/png', 'image/jpeg'], true) && $images[$key]->isPreviewable())
                                    <input id="personalization-image-{{ $key }}-{{ $purchasable->id }}" class="peer sr-only" type="file" accept="image/png,image/jpeg"
                                        wire:model="images.{{ $key }}" x-ref="file" x-bind:disabled="uploading"
                                        @if ($errors->has('images.'.$key)) aria-invalid="true" @endif />
                                    <div @class([
                                        'flex items-center gap-3 rounded-xl border-2 border-dashed p-2 peer-focus-visible:ring-2 peer-focus-visible:ring-accent',
                                        'border-ink/20' => ! $errors->has('images.'.$key),
                                        $invalid => $errors->has('images.'.$key),
                                    ]) x-bind:class="(tooLarge || invalidType || failed) && 'border-red-600 bg-red-50'">
                                        @if ($hasPreview)
                                            <img src="{{ $images[$key]->temporaryUrl() }}" alt="Vista previa de {{ $images[$key]->getClientOriginalName() }}"
                                                x-show="!tooLarge && !invalidType && !failed" class="size-14 shrink-0 rounded-lg border border-ink/15 bg-white object-contain" />
                                        @endif
                                        <label for="personalization-image-{{ $key }}-{{ $purchasable->id }}" class="min-w-0 flex-1 cursor-pointer text-xs">
                                            <span class="block font-semibold">
                                                @if ($hasPreview)
                                                    <span class="text-green-700">✓</span> <span class="break-all">{{ $images[$key]->getClientOriginalName() }}</span>
                                                @else
                                                    Subir imagen de {{ \Illuminate\Support\Str::lower($option['label']) }}
                                                @endif
                                            </span>
                                            <span class="text-muted">{{ $hasPreview ? 'Pulsa para cambiarla' : 'Opcional · PNG o JPG · menos de '.\App\Support\ProductPersonalization::IMAGE_LIMIT_MB.' MB' }}</span>
                                        </label>
                                        <button x-cloak x-show="!uploading && (uploaded || failed || tooLarge || invalidType || Boolean($wire.images['{{ $key }}']))" type="button"
                                            class="shrink-0 rounded-full px-2 py-1 text-xs font-semibold text-accent hover:bg-ink/5"
                                            x-on:click="$wire.set('images.{{ $key }}', null); $refs.file.value = ''; uploaded = false; failed = false; tooLarge = false; invalidType = false; delete failedUploads['images.{{ $key }}']">Quitar imagen</button>
                                    </div>
                                    <div x-cloak x-show="uploading" class="mt-2 text-xs" role="status">
                                        <span>Subiendo imagen: <span x-text="progress"></span>%</span>
                                        <progress class="mt-1 block w-full" max="100" x-bind:value="progress" aria-label="Progreso de carga de la imagen"></progress>
                                    </div>
                                    <p x-cloak x-show="uploaded" class="sr-only" role="status">Imagen cargada</p>
                                    <p x-cloak x-show="tooLarge" class="mt-1 text-xs text-red-700" role="alert">La imagen debe pesar menos de {{ \App\Support\ProductPersonalization::IMAGE_LIMIT_MB }} MB. Si es mayor, contacta con la tienda.</p>
                                    <p x-cloak x-show="invalidType && !tooLarge" class="mt-1 text-xs text-red-700" role="alert">La imagen debe ser un archivo PNG o JPG.</p>
                                    <p x-cloak x-show="failed && !tooLarge && !invalidType" class="mt-1 text-xs text-red-700" role="alert">No se ha podido cargar la imagen. Vuelve a intentarlo.</p>
                                    @error('images.'.$key)<p x-show="!tooLarge && !invalidType && !failed" class="mt-1 text-xs text-red-700" role="alert">No se ha podido utilizar la imagen. Debe ser PNG o JPG y pesar menos de {{ \App\Support\ProductPersonalization::IMAGE_LIMIT_MB }} MB.</p>@enderror
                                </div>
                            @elseif (in_array($key, $selection, true) && $option['kind'] === 'contact')
                                <p class="mt-2 text-xs text-muted">{{ $option['label'] }}: lo concretamos contigo.</p>
                            @endif
                        @endforeach
                    </div>
                @endforeach
                @error('selection')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                @error('selection.*')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
            </fieldset>

            <div class="space-y-3">
                <div class="flex items-baseline justify-between gap-3">
                    <p class="text-lg font-black uppercase italic">Prendas</p>
                    @if (array_intersect(['back_name', 'back_number'], $selection))
                        <p class="text-xs text-muted">Una fila por jugador</p>
                    @endif
                </div>
                @foreach ($garments as $index => $garment)
                    @php($rowHasErrors = $errors->has('garments.'.$index.'.*'))
                    <fieldset wire:key="garment-{{ $index }}" @class(['rounded-2xl border p-4', 'border-ink/10 bg-white' => ! $rowHasErrors, 'border-red-600 bg-red-50/50' => $rowHasErrors])>
                        <legend class="sr-only">Prenda {{ $index + 1 }}</legend>
                        <div class="mb-3 flex items-center justify-between gap-3 text-sm">
                            <span class="flex items-center gap-2 font-black"><x-player-shirt :number="$index + 1" active /> Prenda {{ $index + 1 }}</span>
                            <span class="flex items-center gap-3">
                                @if ($this->garmentPersonalizedPrices[$index] ?? null)
                                    <span class="font-semibold">{{ $this->garmentPersonalizedPrices[$index]->formatted() }} <span class="font-normal text-muted">IVA incluido</span></span>
                                @endif
                                <button type="button" class="min-h-11 font-semibold text-accent" wire:click="removeGarment({{ $index }})" aria-label="Eliminar prenda {{ $index + 1 }}">Eliminar</button>
                            </span>
                        </div>
                        <div class="grid grid-cols-[6.5rem_minmax(0,1fr)] gap-2 sm:grid-cols-[7rem_minmax(0,1fr)_5rem]">
                            <div>
                                <label class="block text-xs font-bold" for="garment-variant-{{ $index }}">Talla</label>
                                <select id="garment-variant-{{ $index }}" wire:model.live="garments.{{ $index }}.variant"
                                    @if ($errors->has('garments.'.$index.'.variant')) aria-invalid="true" @endif
                                    @class(['mt-1 h-12 w-full rounded-xl border px-3 text-base', 'border-ink/20 bg-white' => ! $errors->has('garments.'.$index.'.variant'), $invalid => $errors->has('garments.'.$index.'.variant')])>
                                    @foreach ($this->availableVariants as $variant)
                                        <option value="{{ $variant->id }}">{{ $variant->getOption() ?: $variant->sku }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @if (in_array('back_name', $selection, true))
                                <div>
                                    <label class="block text-xs font-bold" for="garment-name-{{ $index }}">Nombre</label>
                                    <input id="garment-name-{{ $index }}" type="text" maxlength="13" placeholder="Ej. GARCÍA Máx. 13 caracteres" wire:model="garments.{{ $index }}.name"
                                        @if ($errors->has('garments.'.$index.'.name')) aria-invalid="true" @endif
                                        @class(['mt-1 h-12 w-full rounded-xl border px-3 text-base uppercase', 'border-ink/20' => ! $errors->has('garments.'.$index.'.name'), $invalid => $errors->has('garments.'.$index.'.name')]) />
                                </div>
                            @endif
                            @if (in_array('back_number', $selection, true))
                                <div>
                                    <label class="block text-xs font-bold" for="garment-number-{{ $index }}">Dorsal</label>
                                    <input id="garment-number-{{ $index }}" type="text" inputmode="numeric" maxlength="2" placeholder="10" wire:model="garments.{{ $index }}.number"
                                        x-on:input.capture="$el.value = $el.value.replace(/[^0-9]/g, '')"
                                        @if ($errors->has('garments.'.$index.'.number')) aria-invalid="true" @endif
                                        @class(['mt-1 h-12 w-full rounded-xl border px-3 text-base', 'border-ink/20' => ! $errors->has('garments.'.$index.'.number'), $invalid => $errors->has('garments.'.$index.'.number')]) />
                                </div>
                            @endif
                        </div>
                        @foreach (['variant', 'name', 'number'] as $field)
                            @error('garments.'.$index.'.'.$field)<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                        @endforeach
                    </fieldset>
                @endforeach
                <button type="button" x-ref="garmentButton" wire:click="addGarment"
                    class="min-h-14 w-full rounded-2xl border-2 border-dashed border-ink/30 p-3 font-bold transition-colors hover:border-ink"
                    x-bind:class="highlightGarmentButton ? 'motion-safe:animate-pulse border-accent text-accent ring-2 ring-accent' : ''"
                    x-on:click="highlightGarmentButton = false">+ Añadir prenda</button>
                @error('garments')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>

            <details class="group" @if ($personalizationNotes !== '' || $errors->has('personalizationNotes')) open @endif>
                <summary class="cursor-pointer text-sm font-semibold text-accent">Añadir observaciones</summary>
                <label for="personalization-notes-{{ $purchasable->id }}" class="sr-only">Observaciones</label>
                <textarea id="personalization-notes-{{ $purchasable->id }}" maxlength="500" rows="3" wire:model="personalizationNotes"
                    placeholder="Tipografía, colores, otro diseño…"
                    @if ($errors->has('personalizationNotes')) aria-invalid="true" @endif
                    @class(['mt-2 w-full rounded-xl border p-3 text-base', 'border-ink/20' => ! $errors->has('personalizationNotes'), $invalid => $errors->has('personalizationNotes')])></textarea>
                @error('personalizationNotes')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
            </details>
        @else
            <div class="w-24 shrink-0">
                <label for="quantity-{{ $purchasable->id }}" class="mb-2 block text-xs font-semibold">Cantidad</label>
                <input type="number" id="quantity-{{ $purchasable->id }}" min="1" max="10000" step="1" wire:model.live="quantity"
                    @if ($errors->has('quantity')) aria-invalid="true" @endif
                    @class(['h-14 w-full rounded-xl border px-3 text-center text-lg font-bold', 'border-ink/20 bg-white' => ! $errors->has('quantity'), $invalid => $errors->has('quantity')]) />
            </div>
        @endif

        @php($summary = $this->selectionSummary)
        @if ($selection)
            @include('livewire.components.no-returns-consent')
        @endif
        <div class="@container rounded-2xl border border-ink/10 bg-white p-5">
            <div class="@2xl:flex @2xl:items-center @2xl:gap-4">
                <div class="@2xl:min-w-0 @2xl:flex-1" aria-live="polite">
                    @if ($summary)
                        <div class="flex items-baseline justify-between gap-4">
                            <p class="text-lg font-black uppercase italic">Tu selección</p>
                            <p class="text-xs text-muted">{{ $summary['quantity'] }} {{ $summary['quantity'] === 1 ? 'unidad' : 'unidades' }}</p>
                        </div>
                        <dl class="mt-3 space-y-1 text-sm">
                            <div class="flex justify-between gap-4"><dt class="text-muted">Precio web con IVA</dt><dd>{{ $summary['base']->formatted() }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-muted">Personalización con IVA</dt><dd>{{ $summary['personalization']->formatted() }}</dd></div>
                            <div class="flex justify-between gap-4 border-t border-ink/15 pt-3 text-lg"><dt class="font-black">Total prendas con IVA</dt><dd class="font-black tabular-nums">{{ $summary['total']->formatted() }}</dd></div>
                        </dl>
                        <p class="mt-2 text-xs text-muted">Antes de descuentos y gastos de envío. El importe puede variar según el carrito y la dirección de entrega.</p>
                    @elseif ($this->personalizationOptions && ! $garments)
                        <p class="text-lg font-black uppercase italic">Tu selección</p>
                        <p class="mt-1 text-xs text-muted">Añade una prenda para calcular el importe.</p>
                    @else
                        <p class="text-lg font-black uppercase italic">Tu selección</p>
                        <p class="mt-1 text-xs text-red-700">No se puede calcular el importe. Revisa las tallas y cantidades o contacta con la tienda.</p>
                    @endif
                </div>
                @if ($this->requiresQuote)
                    <div class="mt-4 grid gap-3 @2xl:mt-0">
                        <p class="text-sm text-muted" role="status">No hay existencias suficientes para esta selección. Añádela al carrito para solicitar un presupuesto junto con otros productos. El mínimo de 65 € se comprueba al solicitarlo.</p>
                        <button type="button" class="button-secondary w-full" wire:click="addToCart(false, true)" wire:loading.attr="disabled" wire:target="addToCart" x-bind:disabled="Object.keys(pendingUploads).length > 0 || Object.keys(failedUploads).length > 0">
                            <span wire:loading.remove wire:target="addToCart">Añadir al carrito para presupuesto</span><span wire:loading wire:target="addToCart" role="status">Añadiendo…</span>
                        </button>
                    </div>
                @else
                    <div class="mt-4 grid gap-3 sm:grid-cols-2 @2xl:mt-0">
                        <button type="button" class="button-secondary w-full" wire:click="addToCart(false)" wire:loading.attr="disabled" wire:target="addToCart" x-bind:disabled="Object.keys(pendingUploads).length > 0 || Object.keys(failedUploads).length > 0">
                            <span wire:loading.remove wire:target="addToCart">Añadir y seguir comprando</span><span wire:loading wire:target="addToCart" role="status">Añadiendo…</span>
                        </button>
                        <button type="button" class="button-primary w-full" wire:click="addToCart(true)" wire:loading.attr="disabled" wire:target="addToCart" x-bind:disabled="Object.keys(pendingUploads).length > 0 || Object.keys(failedUploads).length > 0">
                            <span wire:loading.remove wire:target="addToCart">Tramitar compra</span><span wire:loading wire:target="addToCart" role="status">Añadiendo…</span>
                        </button>
                    </div>
                @endif
            </div>
        </div>
        @error('quantity')<p class="rounded-lg bg-red-50 p-3 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
    @endif
</div>
