<div class="space-y-3">
    @if ($purchasable)
        <p class="text-sm text-muted">Sin existencias. Puedes solicitar un presupuesto sin realizar una compra.</p>
        <label for="quote-quantity-{{ $this->getId() }}" class="block text-sm font-bold">Unidades a presupuestar</label>
        <input id="quote-quantity-{{ $this->getId() }}" type="number" min="1" max="10000" step="1" wire:model.live="quantity"
            class="h-12 w-full rounded-xl border border-ink/20 bg-white px-4 text-base" />
    @endif
    <button type="button" class="button-secondary w-full disabled:cursor-not-allowed disabled:opacity-50"
        wire:click="$toggle('formVisible')" aria-controls="quote-form-{{ $this->getId() }}" aria-expanded="{{ $formVisible ? 'true' : 'false' }}"
        @disabled(! $remaining || $remaining->value > 0)>
        {{ $purchasable ? 'Pedir presupuesto de este producto' : 'Solo quiero pedir presupuesto personalizado' }}
    </button>
    @if (! $remaining)
        <p class="text-xs text-accent" role="status">Revisa la cantidad y los precios disponibles o contacta con la tienda.</p>
    @elseif ($remaining->value > 0)
        <p class="text-xs text-accent" role="status">Te faltan {{ $remaining->formatted() }} para solicitar presupuesto (mínimo con IVA, tras descuentos y sin envío).</p>
    @endif
    @error('quantity')<p class="text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
    @error('quoteRequest')<p class="text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
    @if ($formVisible)
        <form id="quote-form-{{ $this->getId() }}" wire:submit="requestQuote" class="space-y-4 rounded-xl border border-ink/15 bg-white p-4">
            <p class="text-sm text-muted">Revisaremos los precios y te enviaremos un enlace para aprobar el presupuesto. No se creará ningún pedido todavía.</p>
            <div>
                <label for="quote-name-{{ $this->getId() }}" class="block text-sm font-bold">Nombre</label>
                <input id="quote-name-{{ $this->getId() }}" type="text" maxlength="255" autocomplete="name" required wire:model="quoteName"
                    @if ($errors->has('quoteName')) aria-invalid="true" @endif class="mt-1 h-12 w-full rounded-xl border border-ink/20 px-4 text-base" />
                @error('quoteName')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="quote-email-{{ $this->getId() }}" class="block text-sm font-bold">Correo electrónico</label>
                <input id="quote-email-{{ $this->getId() }}" type="email" maxlength="255" autocomplete="email" required wire:model="quoteEmail"
                    @if ($errors->has('quoteEmail')) aria-invalid="true" @endif class="mt-1 h-12 w-full rounded-xl border border-ink/20 px-4 text-base" />
                @error('quoteEmail')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="quote-phone-{{ $this->getId() }}" class="block text-sm font-bold">Teléfono</label>
                <input id="quote-phone-{{ $this->getId() }}" type="tel" maxlength="50" autocomplete="tel" required wire:model="quotePhone"
                    @if ($errors->has('quotePhone')) aria-invalid="true" @endif class="mt-1 h-12 w-full rounded-xl border border-ink/20 px-4 text-base" />
                @error('quotePhone')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="button-primary w-full" wire:loading.attr="disabled" wire:target="requestQuote">
                <span wire:loading.remove wire:target="requestQuote">Solicitar presupuesto</span>
                <span wire:loading wire:target="requestQuote" role="status">Guardando solicitud…</span>
            </button>
        </form>
    @endif
</div>
