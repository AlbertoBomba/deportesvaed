<div x-data="{ linesVisible: @entangle('linesVisible').live }">
    <button type="button" class="relative flex size-12 items-center justify-center rounded-full bg-ink text-white transition-colors hover:bg-accent"
        x-on:click="linesVisible = !linesVisible" x-bind:aria-expanded="linesVisible" aria-controls="shopping-bag" aria-label="Abrir mi bolsa">
        <x-store-icon name="bag" />
        @if (count($lines))<span class="absolute -top-1 -right-1 flex min-w-6 items-center justify-center rounded-full bg-accent px-1 text-xs leading-6 font-black text-white ring-2 ring-paper">{{ collect($lines)->sum('quantity') }}</span>@endif
    </button>
    <dialog id="shopping-bag" wire:ignore.self x-effect="linesVisible ? ($el.open || $el.showModal()) : $el.close()" x-on:close="linesVisible = false" x-on:click.self="linesVisible = false"
        class="fixed inset-y-0 right-0 left-auto m-0 h-dvh max-h-none w-full max-w-[32rem] bg-paper text-ink shadow-2xl backdrop:bg-black/60 motion-safe:transition-transform motion-safe:duration-300 motion-safe:starting:open:translate-x-full"
        aria-labelledby="shopping-bag-title">
        <div class="flex h-full flex-col">
            <div class="relative isolate flex items-center justify-between gap-4 overflow-hidden bg-ink px-5 py-5 text-white sm:px-7">
                <span class="absolute inset-y-0 right-24 -z-10 w-20 -skew-x-12 bg-accent/60" aria-hidden="true"></span>
                <h2 id="shopping-bag-title" class="display-title text-3xl">Tu bolsa</h2>
                <button type="button" class="flex size-11 items-center justify-center rounded-full bg-white/15 hover:bg-white hover:text-ink" aria-label="Cerrar bolsa" x-on:click="linesVisible = false"><x-store-icon name="close" /></button>
            </div>

            @if ($this->cart && count($lines))
                <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 py-5 sm:px-7">
                    @error('cart')<p class="mb-4 rounded-xl border-l-4 border-red-600 bg-red-50 p-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror
                    <ul class="space-y-3">
                        @foreach ($lines as $index => $line)
                            <li class="rounded-2xl border border-ink/10 bg-white p-3" wire:key="line_{{ $line['id'] }}">
                                <div class="flex gap-4">
                                    <div class="flex size-24 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-[#eeeee8] sm:size-28">
                                        @if ($line['thumbnail'])<img class="h-full w-full object-contain p-2 mix-blend-multiply" src="{{ $line['thumbnail'] }}" alt="{{ $line['description'] }}" />@else<x-store-icon name="shirt" class="size-10 text-muted" />@endif
                                    </div>
                                    <div class="flex min-w-0 flex-1 flex-col">
                                        <div class="flex items-start justify-between gap-2">
                                            <p class="leading-tight font-black uppercase italic">{{ $line['description'] }}</p>
                                            <button class="-mt-1.5 -mr-1 flex size-10 shrink-0 items-center justify-center rounded-full text-muted hover:bg-ink/5 hover:text-accent" type="button" wire:click="removeLine('{{ $line['id'] }}')" aria-label="Eliminar {{ $line['description'] }}"><x-store-icon name="trash" /></button>
                                        </div>
                                        @if ($line['options'])<p class="mt-1 text-sm text-muted">{{ $line['options'] }}</p>@endif
                                        @if ($line['for_quote'])<p class="mt-1 text-xs font-bold text-accent">Añadido para presupuesto</p>@endif
                                        @foreach ($line['personalization'] as $detail)
                                            <p class="mt-1 text-xs text-muted">{{ $detail }}</p>
                                        @endforeach
                                        <div class="mt-auto flex flex-wrap items-center justify-between gap-3 pt-3">
                                            <div class="flex items-center rounded-full border border-ink/20">
                                                <button type="button" class="flex size-10 items-center justify-center rounded-full text-xl font-bold hover:bg-ink hover:text-white disabled:opacity-40" aria-label="Quitar una unidad de {{ $line['description'] }}"
                                                    @disabled((int) $line['quantity'] <= 1) wire:loading.attr="disabled" wire:target="updateLines, removeLine"
                                                    x-on:click="$wire.lines[{{ $index }}].quantity = Math.max(1, Number($wire.lines[{{ $index }}].quantity) - 1); $wire.updateLines()">−</button>
                                                <label for="cart-quantity-{{ $line['id'] }}" class="sr-only">Cantidad de {{ $line['description'] }}</label>
                                                <input id="cart-quantity-{{ $line['id'] }}" class="no-spinner h-10 w-12 bg-transparent text-center text-base font-black" type="number" min="1" max="10000" step="1" wire:model="lines.{{ $index }}.quantity" wire:change="updateLines" />
                                                <button type="button" class="flex size-10 items-center justify-center rounded-full text-xl font-bold hover:bg-ink hover:text-white disabled:opacity-40" aria-label="Añadir una unidad de {{ $line['description'] }}"
                                                    wire:loading.attr="disabled" wire:target="updateLines, removeLine"
                                                    x-on:click="$wire.lines[{{ $index }}].quantity = Number($wire.lines[{{ $index }}].quantity) + 1; $wire.updateLines()">+</button>
                                            </div>
                                            <p class="sm:text-right"><span class="block text-lg font-black tabular-nums">{{ $line['sub_total'] }}</span><span class="block text-xs text-muted">{{ $line['unit_price'] }} por unidad</span></p>
                                        </div>
                                    </div>
                                </div>
                                @foreach ($errors->get('lines.'.$index.'.quantity') as $error)<p class="mt-3 text-sm text-red-700" role="alert">{{ $error }}</p>@endforeach
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div class="border-t border-ink/10 bg-white px-5 py-5 sm:px-7">
                    <dl class="flex items-baseline justify-between gap-4"><dt class="font-bold">Subtotal</dt><dd class="text-3xl font-black tabular-nums" wire:loading.class="opacity-50" wire:target="updateLines, removeLine">{{ $this->cart->subTotal->formatted() }}</dd></dl>
                    <p class="mt-1 text-xs text-muted">Envío e impuestos calculados al finalizar la compra.</p>
                    @if ($minimumOrderRemaining->value > 0)
                        <p class="mt-3 text-sm font-bold text-accent" role="status">Te faltan {{ $minimumOrderRemaining->formatted() }} en productos para poder comprar (IVA incluido, tras descuentos y sin envío).</p>
                    @endif
                    @if (! $stockIsAvailable)
                        <p class="mt-3 text-sm font-bold text-accent" role="status">Hay productos sin existencias suficientes. Puedes solicitar un presupuesto, pero no finalizar la compra.</p>
                    @endif
                    @if ($minimumOrderRemaining->value > 0 || ! $stockIsAvailable)
                        <button class="button-primary mt-4 min-h-14 w-full text-base disabled:cursor-not-allowed disabled:opacity-50" type="button" disabled>Finalizar compra <x-store-icon /></button>
                    @else
                        <a class="button-primary mt-4 min-h-14 w-full text-base" href="{{ route('checkout.view') }}" wire:navigate>Finalizar compra <x-store-icon /></a>
                    @endif
                    <div class="mt-3">
                        <livewire:components.quote-request wire:key="cart-quote-request" />
                    </div>
                    <a class="mt-3 flex min-h-11 items-center justify-center text-sm font-semibold underline underline-offset-4 hover:text-accent" href="{{ route('search.view') }}" wire:navigate>Seguir comprando</a>
                </div>
            @else
                <div class="flex flex-1 flex-col items-center justify-center gap-4 px-6 text-center">
                    <x-store-icon name="shirt" class="size-24 text-accent" />
                    <p class="panel-title">Tu bolsa espera su primer fichaje.</p>
                    <p class="text-muted">Encuentra algo que te mueva.</p>
                    <a class="button-primary mt-2" href="{{ route('search.view') }}" wire:navigate>Ver la colección <x-store-icon /></a>
                </div>
            @endif
        </div>
    </dialog>
</div>
