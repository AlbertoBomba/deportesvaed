@php($scrollTo ??= 'body')
@php($scroll = $scrollTo === false ? '' : "(\$el.closest('{$scrollTo}') || document.querySelector('{$scrollTo}')).scrollIntoView()")
@php($suffix = $paginator->getPageName() === 'page' ? '' : '.'.$paginator->getPageName())

<div>
    @if ($paginator->hasPages())
        <nav class="flex flex-col items-center justify-between gap-5 border-t border-ink/15 pt-6 sm:flex-row" aria-label="Paginación">
            <p class="text-sm text-muted">Del <strong class="text-ink">{{ $paginator->firstItem() }}</strong> al <strong class="text-ink">{{ $paginator->lastItem() }}</strong> de <strong class="text-ink">{{ $paginator->total() }}</strong></p>
            <div class="flex flex-wrap items-center justify-center gap-2">
                <button type="button" wire:click="previousPage('{{ $paginator->getPageName() }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" dusk="previousPage{{ $suffix }}"
                    @disabled($paginator->onFirstPage()) class="button-secondary size-12 px-0 disabled:pointer-events-none" aria-label="Página anterior"><x-store-icon class="rotate-180" /></button>
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span class="px-1" aria-hidden="true">{{ $element }}</span>
                    @else
                        @foreach ($element as $page => $url)
                            @if ($page === $paginator->currentPage())
                                <span wire:key="paginator-{{ $paginator->getPageName() }}-page{{ $page }}" class="flex size-12 items-center justify-center rounded-full bg-accent font-black text-white" aria-current="page">{{ $page }}</span>
                            @else
                                <button type="button" wire:key="paginator-{{ $paginator->getPageName() }}-page{{ $page }}" wire:click="gotoPage({{ $page }}, '{{ $paginator->getPageName() }}')" x-on:click="{{ $scroll }}" class="flex size-12 items-center justify-center rounded-full font-bold hover:bg-ink hover:text-white" aria-label="Ir a la página {{ $page }}">{{ $page }}</button>
                            @endif
                        @endforeach
                    @endif
                @endforeach
                <button type="button" wire:click="nextPage('{{ $paginator->getPageName() }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" dusk="nextPage{{ $suffix }}"
                    @disabled(! $paginator->hasMorePages()) class="button-secondary size-12 px-0 disabled:pointer-events-none" aria-label="Página siguiente"><x-store-icon /></button>
            </div>
        </nav>
    @endif
</div>
