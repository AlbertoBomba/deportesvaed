<div>
    <label @class([
        'flex cursor-pointer items-start gap-3 rounded-xl border p-3 text-sm',
        'border-ink/15 bg-ink/5' => ! $errors->has('acceptsNoReturns'),
        $invalid => $errors->has('acceptsNoReturns'),
    ])>
        <input type="checkbox" wire:model="acceptsNoReturns" class="mt-0.5 size-5 shrink-0 accent-ink"
            @if ($errors->has('acceptsNoReturns')) aria-invalid="true" @endif aria-describedby="no-returns-help-{{ $purchasable->id }}" />
        <span id="no-returns-help-{{ $purchasable->id }}">
            Entiendo que los productos personalizados pueden quedar excluidos del derecho de desistimiento. Esto no afecta a mis derechos legales si el producto tiene defectos o no es conforme.
            <a href="{{ route('personalized-returns.view') }}" target="_blank" rel="noopener" class="font-semibold text-accent underline">Ver condiciones</a>
        </span>
    </label>
    @error('acceptsNoReturns')<p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
</div>
