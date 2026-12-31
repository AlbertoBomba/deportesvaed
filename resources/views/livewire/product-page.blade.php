<section class="store-container py-6 lg:py-8">
    <nav class="mb-6 flex flex-wrap gap-2 text-xs font-semibold text-muted" aria-label="Ruta de navegación">
        <a href="{{ route('home') }}" wire:navigate class="hover:text-accent">Inicio</a><span aria-hidden="true">/</span>
        <a href="{{ route('search.view') }}" wire:navigate class="hover:text-accent">La colección</a><span aria-hidden="true">/</span>
        <span aria-current="page">{{ $this->product->translateAttribute('name') }}</span>
    </nav>

    <div class="grid items-start gap-8 lg:grid-cols-12 xl:gap-12">
        {{-- COLUMNA IZQUIERDA: Galería de imágenes --}}
        <div class="min-w-0 lg:sticky lg:top-[var(--store-sticky-offset)] lg:col-span-6 2xl:col-span-7" x-data="{ activeImage: @js($this->image?->getAvailableUrl(['large', 'medium'])) }" wire:key="gallery_{{ $this->variant?->id ?? 'unavailable' }}">
            <div class="relative isolate flex aspect-square w-full items-center justify-center overflow-hidden rounded-2xl bg-[#eeeee8] lg:aspect-auto lg:h-[min(78vh,56rem)]">
                <span class="absolute inset-y-0 -right-16 -z-10 w-40 -skew-x-12 bg-accent/20" aria-hidden="true"></span>
                @if ($this->image)
                    <img class="max-h-full max-w-full object-contain p-6 mix-blend-multiply sm:p-10"
                        src="{{ $this->image->getAvailableUrl(['large', 'medium']) }}"
                        x-bind:src="activeImage"
                        alt="{{ $this->product->translateAttribute('name') }}"
                        width="800" height="1000" fetchpriority="high" />
                @else
                    <div class="flex flex-col items-center gap-4 text-muted">
                        <x-store-icon name="bag" class="size-16 opacity-40" />
                        <p class="text-sm">Imagen no disponible</p>
                    </div>
                @endif
            </div>

            @if ($this->image && $this->images->isNotEmpty())
                <div class="mt-4 flex gap-3 overflow-x-auto p-1" aria-label="Imágenes del producto">
                    @foreach ($this->images as $image)
                        <button class="size-20 shrink-0 overflow-hidden rounded-lg border-2 bg-[#eeeee8] sm:size-24" type="button" wire:key="image_{{ $image->id }}"
                            x-on:click="activeImage = @js($image->getAvailableUrl(['large', 'medium']))"
                            x-bind:class="activeImage === @js($image->getAvailableUrl(['large', 'medium'])) ? 'border-accent' : 'border-transparent'"
                            x-bind:aria-pressed="activeImage === @js($image->getAvailableUrl(['large', 'medium']))"
                            aria-label="Ver imagen {{ $loop->iteration }}">
                            <img class="h-full w-full object-contain p-2 mix-blend-multiply" src="{{ $image->getAvailableUrl(['small']) }}" alt="" loading="lazy" width="100" height="100" />
                        </button>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- COLUMNA DERECHA: Información y compra --}}
        <div class="min-w-0 lg:col-span-6 2xl:col-span-5">
            <p class="eyebrow flex items-center gap-2.5"><span class="h-3 w-6 -skew-x-12 bg-accent" aria-hidden="true"></span>{{ $this->product->brand?->name ?? 'Tu próxima equipación' }}</p>
            <h1 class="display-title mt-4 text-4xl break-words text-balance sm:text-5xl 2xl:text-6xl">
                {{ $this->product->translateAttribute('name') }}
            </h1>
            <p class="mt-3 text-xs text-muted">Referencia: {{ $this->variant?->sku ?? '—' }}</p>

            @if ($this->variant)
                <div class="mt-6 text-3xl font-black tabular-nums">
                    @if (\App\Support\ProductPersonalization::available($this->product))
                        <x-product-price :product="$this->product" />
                    @else
                        <x-product-price :variant="$this->variant" />
                    @endif
                </div>
            @endif

            <div class="my-6 h-1 w-20 -skew-x-12 bg-accent" aria-hidden="true"></div>

            @unless (\App\Support\ProductPersonalization::available($this->product))
                <div class="space-y-6">
                    @foreach ($this->productOptions as $option)
                        <fieldset>
                            <legend class="text-base font-black uppercase italic">{{ $option['option']->translate('name') }}</legend>
                            <div class="mt-3 flex flex-wrap gap-2" x-data="{ selectedOption: @entangle('selectedOptionValues').live }">
                                @foreach ($option['values'] as $value)
                                    <button class="min-h-13 min-w-15 rounded-xl border-2 px-5 text-base font-bold transition-colors" type="button"
                                        wire:click="$set('selectedOptionValues.{{ $option['option']->id }}', {{ $value->id }})"
                                        x-bind:aria-pressed="Object.values(selectedOption || {}).map(Number).includes({{ $value->id }})"
                                        x-bind:class="Object.values(selectedOption || {}).map(Number).includes({{ $value->id }}) ? 'border-accent bg-accent text-white' : 'border-ink/20 bg-white hover:border-ink'">
                                        {{ $value->translate('name') }}
                                    </button>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            @endunless

            <div class="mt-8">
                @if ($this->variant)
                    @if (\App\Support\ProductPersonalization::available($this->product))
                        <livewire:components.add-to-cart :purchasable="$this->product->variants->first()" :wire:key="'personalizable-'.$this->product->id" />
                    @elseif ($this->variant->canBeFulfilledAtQuantity(1))
                        <livewire:components.add-to-cart :purchasable="$this->variant" :wire:key="$this->variant->id" />
                    @endif
                    @unless ($this->variant->canBeFulfilledAtQuantity(1))
                        <div class="mt-5">
                            <livewire:components.quote-request :purchasable="$this->variant" :wire:key="'out-of-stock-quote-'.$this->variant->id" />
                        </div>
                    @endunless
                @else
                    <p class="rounded-xl bg-orange-50 p-4 text-sm text-orange-900" role="status">Esta combinación no está disponible.</p>
                @endif
            </div>

            <a class="mt-6 inline-flex items-center gap-3 text-xs font-semibold hover:text-accent" href="{{ route('search.view') }}" wire:navigate>
                Seguir explorando <x-store-icon class="size-4" />
            </a>
        </div>
    </div>

    <details class="mt-10 overflow-hidden rounded-2xl border border-ink/10 bg-white" open>
        <summary class="bg-ink px-6 py-4 text-lg font-black text-white uppercase italic">Detalles del producto</summary>
        <div class="product-description max-w-5xl p-6 sm:p-8">{!! $this->description !!}</div>
    </details>
</section>
