<form wire:submit="requestQuote" class="space-y-5">
    <div class="rounded-xl border border-ink/15 bg-white p-4">
        <h2 class="text-lg font-bold">Solicita presupuesto de tu diseño</h2>
        <p class="mt-2 text-sm text-muted">Producto: {{ $purchasable->product->translateAttribute('name') }}.</p>
        <p class="mt-2 text-xs text-muted">Envíanos tus imágenes y las prendas que necesitas. Revisaremos el diseño y te enviaremos un presupuesto final con IVA y envío incluidos. Todavía no realizas una compra.</p>
    </div>
    <div x-data="{ uploading: false, progress: 0, loaded: false, failed: false, tooLarge: false, invalidType: false, tooMany: false }"
        x-on:livewire-upload-start="uploading = true; loaded = false; failed = false; progress = 0; tooLarge = Array.from($event.target.files).some(file => file.size >= imageLimitBytes); invalidType = Array.from($event.target.files).some(file => file.type !== '' && !['image/png', 'image/jpeg'].includes(file.type)); tooMany = $wire.designImages.length + $event.target.files.length > 8"
        x-on:livewire-upload-progress="progress = $event.detail.progress"
        x-on:livewire-upload-finish="uploading = false; loaded = !tooLarge && !invalidType && !tooMany && $wire.pendingDesignImages.length === 0; if (!loaded) failedUploads.pendingDesignImages = true; $nextTick(() => $refs.designFiles.value = '')"
        x-on:livewire-upload-error="uploading = false; failed = true"
        x-on:livewire-upload-cancel="uploading = false; failed = true">
        <label for="design-images-{{ $purchasable->id }}" class="block text-sm font-semibold">Imágenes de tu diseño</label>
        <input id="design-images-{{ $purchasable->id }}" type="file" multiple accept="image/png,image/jpeg" wire:model="pendingDesignImages"
            x-ref="designFiles" x-bind:disabled="uploading" wire:loading.attr="disabled" wire:target="removeDesignImage"
            class="mt-2 block w-full text-xs file:mr-3 file:cursor-pointer file:rounded-full file:border-0 file:bg-accent file:px-4 file:py-2 file:font-semibold file:text-white" />
        <p class="mt-2 text-xs text-muted">De 1 a 8 imágenes PNG o JPG, de menos de {{ \App\Support\ProductPersonalization::IMAGE_LIMIT_MB }} MB cada una. Puedes añadirlas de una en una o seleccionar varias; las anteriores se conservan.</p>
        <div x-cloak x-show="uploading" class="mt-2 text-xs" role="status">
            <span>Subiendo imágenes: <span x-text="progress"></span>%</span>
            <progress class="mt-1 block w-full" max="100" x-bind:value="progress" aria-label="Progreso de carga del diseño"></progress>
        </div>
        <p x-cloak x-show="failed" class="mt-2 text-xs text-red-700" role="alert">No se han podido cargar las imágenes. Comprueba que sean PNG o JPG de menos de {{ \App\Support\ProductPersonalization::IMAGE_LIMIT_MB }} MB.</p>
        <p x-cloak x-show="tooLarge" class="mt-2 text-xs text-red-700" role="alert">Cada imagen debe pesar menos de {{ \App\Support\ProductPersonalization::IMAGE_LIMIT_MB }} MB.</p>
        <p x-cloak x-show="invalidType" class="mt-2 text-xs text-red-700" role="alert">Cada imagen debe ser PNG o JPG.</p>
        <p x-cloak x-show="tooMany" class="mt-2 text-xs text-red-700" role="alert">Puedes subir hasta 8 imágenes. Quita alguna antes de añadir más.</p>
        @if ($designImages)
            <p class="mt-2 text-xs font-semibold text-green-700" role="status">✓ {{ count($designImages) }} archivos cargados; se validarán al enviar.</p>
            <ul class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
                @foreach ($designImages as $index => $image)
                    @if ($image instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile)
                        <li wire:key="design-image-{{ $image->getFilename() }}" class="min-w-0 rounded-lg border border-ink/15 p-2">
                            @if (in_array($image->getMimeType(), ['image/png', 'image/jpeg'], true) && $image->isPreviewable())
                                <img src="{{ $image->temporaryUrl() }}" alt="Vista previa de {{ $image->getClientOriginalName() }}" class="h-32 w-full rounded bg-white object-contain" />
                            @endif
                            <p class="mt-1 break-all text-xs text-muted">{{ $image->getClientOriginalName() }}</p>
                            <button type="button" wire:click="removeDesignImage({{ $index }})" x-bind:disabled="uploading"
                                wire:loading.attr="disabled" wire:target="removeDesignImage"
                                aria-label="Quitar {{ $image->getClientOriginalName() }}" class="mt-2 text-xs font-semibold text-accent">Quitar imagen</button>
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
    </div>
    <fieldset class="space-y-3">
        <legend class="text-sm font-semibold">Tallas y unidades</legend>
        @foreach ($quoteGarments as $index => $garment)
            <div class="grid gap-3 rounded-xl border border-ink/15 p-4 sm:grid-cols-[1fr_6rem_auto]" wire:key="quote-garment-{{ $index }}">
                <div>
                    <label for="quote-variant-{{ $index }}" class="block text-xs">Talla y color</label>
                    <select id="quote-variant-{{ $index }}" wire:model="quoteGarments.{{ $index }}.variant" class="mt-1 w-full rounded-lg border border-ink/20 p-2 text-sm">
                        @foreach ($this->availableVariants as $variant)
                            <option value="{{ $variant->id }}">{{ $variant->getOption() ?: $variant->sku }}</option>
                        @endforeach
                    </select>
                    @error('quoteGarments.'.$index.'.variant')<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="quote-units-{{ $index }}" class="block text-xs">Unidades</label>
                    <input id="quote-units-{{ $index }}" type="number" min="1" max="100" wire:model="quoteGarments.{{ $index }}.quantity" class="mt-1 w-full rounded-lg border border-ink/20 p-2 text-sm" />
                    @error('quoteGarments.'.$index.'.quantity')<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                </div>
                <button type="button" wire:click="removeQuoteGarment({{ $index }})" class="self-center text-xs font-semibold text-accent">Eliminar</button>
            </div>
        @endforeach
        <button type="button" wire:click="addQuoteGarment" class="button-secondary">Añadir talla y unidades</button>
        @error('quoteGarments')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
    </fieldset>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label for="quote-name" class="block text-xs font-semibold">Nombre</label>
            <input id="quote-name" type="text" maxlength="255" autocomplete="name" wire:model="quoteName" class="mt-1 w-full rounded-lg border border-ink/20 p-3 text-sm" />
            @error('quoteName')<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="quote-email" class="block text-xs font-semibold">Correo electrónico</label>
            <input id="quote-email" type="email" maxlength="255" autocomplete="email" wire:model="quoteEmail" class="mt-1 w-full rounded-lg border border-ink/20 p-3 text-sm" />
            @error('quoteEmail')<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="quote-phone" class="block text-xs font-semibold">Teléfono</label>
            <input id="quote-phone" type="tel" maxlength="50" autocomplete="tel" wire:model="quotePhone" class="mt-1 w-full rounded-lg border border-ink/20 p-3 text-sm" />
            @error('quotePhone')<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
        </div>
    </div>
    <div>
        <label for="quote-description" class="block text-xs font-semibold">Descripción del diseño y dónde colocarlo</label>
        <textarea id="quote-description" maxlength="5000" rows="4" wire:model="quoteDescription" class="mt-1 w-full rounded-lg border border-ink/20 p-3 text-sm"></textarea>
        @error('quoteDescription')<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
    </div>
    <p class="text-xs text-muted">Usaremos tus datos para gestionar esta solicitud. Recibirás un enlace privado para consultar el estado y aceptar el presupuesto.</p>
    <button type="submit" class="button-primary w-full" wire:loading.attr="disabled" wire:target="requestQuote"
        x-bind:disabled="Object.keys(pendingUploads).length > 0 || Boolean(failedUploads.pendingDesignImages) || $wire.pendingDesignImages.length > 0">
        <span wire:loading.remove wire:target="requestQuote">Solicitar presupuesto</span>
        <span wire:loading wire:target="requestQuote" role="status">Enviando solicitud…</span>
    </button>
    @error('designMode')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
</form>
