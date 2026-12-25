<form wire:submit="requestQuote" class="space-y-6">
    <p class="rounded-2xl bg-ink p-5 text-base text-white">Sube tu diseño y te enviamos un presupuesto con IVA y envío incluidos. <span class="font-semibold">Sin compromiso.</span></p>
    <div x-data="{ uploading: false, progress: 0, loaded: false, failed: false, tooLarge: false, invalidType: false, tooMany: false }"
        x-on:livewire-upload-start="uploading = true; loaded = false; failed = false; progress = 0; tooLarge = Array.from($event.target.files).some(file => file.size >= imageLimitBytes); invalidType = Array.from($event.target.files).some(file => file.type !== '' && !['image/png', 'image/jpeg'].includes(file.type)); tooMany = $wire.designImages.length + $event.target.files.length > 8"
        x-on:livewire-upload-progress="progress = $event.detail.progress"
        x-on:livewire-upload-finish="uploading = false; loaded = !tooLarge && !invalidType && !tooMany && $wire.pendingDesignImages.length === 0; if (!loaded) failedUploads.pendingDesignImages = true; $nextTick(() => $refs.designFiles.value = '')"
        x-on:livewire-upload-error="uploading = false; failed = true"
        x-on:livewire-upload-cancel="uploading = false; failed = true">
        <p class="text-lg font-black uppercase italic"><span class="flex items-center gap-3"><x-player-shirt number="1" active /> Tu diseño</span></p>
        @php($imagesInvalid = $errors->has('designImages') || $errors->has('designImages.*') || $errors->has('pendingDesignImages') || $errors->has('pendingDesignImages.*'))
        <input id="design-images-{{ $purchasable->id }}" type="file" multiple accept="image/png,image/jpeg" wire:model="pendingDesignImages"
            x-ref="designFiles" x-bind:disabled="uploading" wire:loading.attr="disabled" wire:target="removeDesignImage"
            @if ($imagesInvalid) aria-invalid="true" @endif class="peer sr-only" />
        <label for="design-images-{{ $purchasable->id }}" @class([
            'mt-3 flex cursor-pointer flex-col items-center gap-1 rounded-2xl border-2 border-dashed bg-white p-8 text-center transition-colors hover:border-ink peer-focus-visible:ring-2 peer-focus-visible:ring-accent',
            'border-ink/30' => ! $imagesInvalid,
            $invalid => $imagesInvalid,
        ]) x-bind:class="(failed || tooLarge || invalidType || tooMany) && 'border-red-600 bg-red-50'">
            <x-store-icon name="download" class="size-9 rotate-180 text-accent" />
            <span class="font-black">{{ $designImages ? '+ Añadir más imágenes' : 'Subir imágenes' }}</span>
            <span class="text-xs text-muted">Hasta 8 · PNG o JPG · menos de {{ \App\Support\ProductPersonalization::IMAGE_LIMIT_MB }} MB</span>
        </label>
        <div x-cloak x-show="uploading" class="mt-2 text-xs" role="status">
            <span>Subiendo imágenes: <span x-text="progress"></span>%</span>
            <progress class="mt-1 block w-full" max="100" x-bind:value="progress" aria-label="Progreso de carga del diseño"></progress>
        </div>
        <p x-cloak x-show="failed" class="mt-2 text-xs text-red-700" role="alert">No se han podido cargar las imágenes. Comprueba que sean PNG o JPG de menos de {{ \App\Support\ProductPersonalization::IMAGE_LIMIT_MB }} MB.</p>
        <p x-cloak x-show="tooLarge" class="mt-2 text-xs text-red-700" role="alert">Cada imagen debe pesar menos de {{ \App\Support\ProductPersonalization::IMAGE_LIMIT_MB }} MB.</p>
        <p x-cloak x-show="invalidType" class="mt-2 text-xs text-red-700" role="alert">Cada imagen debe ser PNG o JPG.</p>
        <p x-cloak x-show="tooMany" class="mt-2 text-xs text-red-700" role="alert">Puedes subir hasta 8 imágenes. Quita alguna antes de añadir más.</p>
        @if ($designImages)
            <ul class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-4" aria-label="{{ count($designImages) }} imágenes cargadas">
                @foreach ($designImages as $index => $image)
                    @if ($image instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile)
                        <li wire:key="design-image-{{ $image->getFilename() }}" class="relative min-w-0 rounded-lg border border-ink/15 bg-white p-1">
                            @if (in_array($image->getMimeType(), ['image/png', 'image/jpeg'], true) && $image->isPreviewable())
                                <img src="{{ $image->temporaryUrl() }}" alt="Vista previa de {{ $image->getClientOriginalName() }}" class="aspect-square w-full rounded object-contain" />
                            @else
                                <p class="aspect-square break-all p-1 text-xs text-muted">{{ $image->getClientOriginalName() }}</p>
                            @endif
                            <button type="button" wire:click="removeDesignImage({{ $index }})" x-bind:disabled="uploading"
                                wire:loading.attr="disabled" wire:target="removeDesignImage"
                                aria-label="Quitar {{ $image->getClientOriginalName() }}"
                                class="absolute top-1 right-1 flex size-6 items-center justify-center rounded-full bg-ink/80 text-sm leading-none text-white hover:bg-red-700">×</button>
                        </li>
                    @endif
                @endforeach
            </ul>
            <button type="button" x-bind:disabled="uploading" class="mt-2 text-xs font-semibold text-accent"
                x-on:click="$wire.set('designImages', []); $wire.set('pendingDesignImages', []); $refs.designFiles.value = ''; loaded = false; failed = false; tooLarge = false; invalidType = false; tooMany = false; delete failedUploads.pendingDesignImages">Quitar todas las imágenes</button>
        @endif
        <button type="button" x-cloak x-show="!uploading && (failed || tooLarge || invalidType || tooMany || Boolean(failedUploads.pendingDesignImages) || $wire.pendingDesignImages.length > 0)" class="mt-2 text-xs font-semibold text-accent"
            x-on:click="$wire.set('pendingDesignImages', []); $refs.designFiles.value = ''; loaded = false; failed = false; tooLarge = false; invalidType = false; tooMany = false; delete failedUploads.pendingDesignImages">Descartar esta carga</button>
        @error('pendingDesignImages')<p class="mt-2 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
        @error('pendingDesignImages.*')<p class="mt-2 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
        @error('designImages')<p class="mt-2 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
        @error('designImages.*')<p class="mt-2 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
        <label for="quote-description" class="mt-4 block text-sm font-bold">¿Qué quieres y dónde va?</label>
        <textarea id="quote-description" maxlength="5000" rows="3" wire:model="quoteDescription" placeholder="Ej. escudo en el pecho y logo grande en la espalda"
            @if ($errors->has('quoteDescription')) aria-invalid="true" @endif
            @class(['mt-1 w-full rounded-xl border bg-white p-4 text-base', 'border-ink/20' => ! $errors->has('quoteDescription'), $invalid => $errors->has('quoteDescription')])></textarea>
        @error('quoteDescription')<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
    </div>

    <fieldset class="space-y-2">
        <legend class="w-full text-lg font-black uppercase italic"><span class="flex items-center gap-3"><x-player-shirt number="2" active /> Tallas y unidades</span></legend>
        @foreach ($quoteGarments as $index => $garment)
            <div class="grid grid-cols-[minmax(0,1fr)_5rem_auto] items-end gap-2" wire:key="quote-garment-{{ $index }}">
                <div>
                    <label for="quote-variant-{{ $index }}" class="block text-sm font-bold">Talla</label>
                    <select id="quote-variant-{{ $index }}" wire:model="quoteGarments.{{ $index }}.variant"
                        @if ($errors->has('quoteGarments.'.$index.'.variant')) aria-invalid="true" @endif
                        @class(['mt-1 h-12 w-full rounded-xl border px-3 text-base', 'border-ink/20 bg-white' => ! $errors->has('quoteGarments.'.$index.'.variant'), $invalid => $errors->has('quoteGarments.'.$index.'.variant')])>
                        @foreach ($this->availableVariants as $variant)
                            <option value="{{ $variant->id }}">{{ $variant->getOption() ?: $variant->sku }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="quote-units-{{ $index }}" class="block text-sm font-bold">Unidades</label>
                    <input id="quote-units-{{ $index }}" type="number" min="1" max="100" wire:model="quoteGarments.{{ $index }}.quantity"
                        @if ($errors->has('quoteGarments.'.$index.'.quantity')) aria-invalid="true" @endif
                        @class(['mt-1 h-12 w-full rounded-xl border px-3 text-base', 'border-ink/20' => ! $errors->has('quoteGarments.'.$index.'.quantity'), $invalid => $errors->has('quoteGarments.'.$index.'.quantity')]) />
                </div>
                <button type="button" wire:click="removeQuoteGarment({{ $index }})" aria-label="Eliminar talla {{ $index + 1 }}"
                    class="flex size-12 items-center justify-center rounded-full text-2xl text-accent hover:bg-ink/5">×</button>
                @error('quoteGarments.'.$index.'.variant')<p class="col-span-3 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                @error('quoteGarments.'.$index.'.quantity')<p class="col-span-3 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>
        @endforeach
        <button type="button" wire:click="addQuoteGarment" x-ref="quoteGarmentButton"
            @if ($errors->has('quoteGarments')) aria-invalid="true" @endif
            @class(['min-h-14 w-full rounded-2xl border-2 border-dashed p-3 font-bold transition-colors hover:border-ink', 'border-ink/25' => ! $errors->has('quoteGarments'), $invalid => $errors->has('quoteGarments')])>+ Añadir talla</button>
        @error('quoteGarments')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
    </fieldset>

    <fieldset>
        <legend class="w-full text-lg font-black uppercase italic"><span class="flex items-center gap-3"><x-player-shirt number="3" active /> Tus datos</span></legend>
        <div class="mt-2 grid gap-3 sm:grid-cols-2">
            @foreach ([
                ['quoteName', 'quote-name', 'Nombre', 'text', 'name', 255],
                ['quotePhone', 'quote-phone', 'Teléfono', 'tel', 'tel', 50],
                ['quoteEmail', 'quote-email', 'Correo electrónico', 'email', 'email', 255],
            ] as [$property, $id, $label, $type, $autocomplete, $maxlength])
                <div @class(['sm:col-span-2' => $property === 'quoteEmail'])>
                    <label for="{{ $id }}" class="block text-sm font-bold">{{ $label }}</label>
                    <input id="{{ $id }}" type="{{ $type }}" maxlength="{{ $maxlength }}" autocomplete="{{ $autocomplete }}" wire:model="{{ $property }}"
                        @if ($errors->has($property)) aria-invalid="true" @endif
                        @class(['mt-1 h-13 w-full rounded-xl border bg-white px-4 text-base', 'border-ink/20' => ! $errors->has($property), $invalid => $errors->has($property)]) />
                    @error($property)<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </div>
    </fieldset>

    <div class="space-y-3">
        @include('livewire.components.no-returns-consent')
        <button type="submit" class="button-primary w-full" wire:loading.attr="disabled" wire:target="requestQuote"
            x-bind:disabled="Object.keys(pendingUploads).length > 0 || Boolean(failedUploads.pendingDesignImages) || $wire.pendingDesignImages.length > 0">
            <span wire:loading.remove wire:target="requestQuote">Solicitar presupuesto</span>
            <span wire:loading wire:target="requestQuote" role="status">Enviando solicitud…</span>
        </button>
        <p class="text-center text-xs text-muted">Recibirás un enlace privado para seguir tu presupuesto.</p>
        @error('designMode')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
    </div>
</form>
