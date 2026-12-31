<div class="sticky top-[var(--store-navigation-bottom,0px)] z-30 bg-ink text-white shadow-lg shadow-black/20" data-minimum-order-bar
    x-data="{
        observer: null,
        init() {
            this.observer = new ResizeObserver(() => {
                document.documentElement.style.setProperty('--minimum-order-bar-height', `${this.$el.offsetHeight}px`);
            });
            this.observer.observe(this.$el);
        },
        destroy() {
            this.observer.disconnect();
            document.documentElement.style.removeProperty('--minimum-order-bar-height');
        }
    }">
    @php($isReached = $remaining->value <= 0)
    <div class="store-container flex items-center gap-3 py-2.5 sm:gap-4">
        <span @class(['flex size-10 shrink-0 -skew-x-6 items-center justify-center rounded-xl motion-safe:transition-colors motion-safe:duration-500', 'bg-emerald-600' => $isReached, 'bg-accent' => ! $isReached]) aria-hidden="true">
            <x-store-icon :name="$isReached ? 'check' : 'bag'" />
        </span>
        <div class="min-w-0 flex-1" role="status" aria-live="polite" aria-atomic="true">
            @if ($isReached)
                <p class="text-base leading-tight font-black tracking-tight uppercase italic sm:text-lg">¡Pedido mínimo alcanzado!</p>
                <p class="mt-0.5 text-[11px] leading-4 text-white/75 sm:text-xs">Ya puedes comprar o solicitar presupuesto.</p>
            @else
                <p class="text-base leading-tight font-black tracking-tight uppercase italic sm:text-lg">
                    Te faltan <span class="whitespace-nowrap text-orange-300 tabular-nums">{{ $remaining->formatted() }}</span>
                    <span class="max-sm:hidden">para poder comprar</span>
                </p>
                <p class="mt-0.5 text-[11px] leading-4 text-white/75 sm:text-xs">
                    Mínimo <strong class="text-white">{{ $minimum->formatted() }}</strong> · IVA incluido, <span class="max-sm:hidden">tras descuentos y </span>sin envío
                </p>
            @endif
        </div>
        <span @class(['shrink-0 text-xl font-black tracking-tight tabular-nums italic sm:text-2xl', 'text-emerald-300' => $isReached]) aria-hidden="true">{{ (int) floor($progress) }}%</span>
    </div>
    <div class="h-1.5 w-full bg-white/15"
        role="progressbar" aria-label="Progreso del pedido mínimo" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($progress, 2) }}">
        <div @class(['relative h-full rounded-r-full bg-linear-to-r transition-[width] duration-700 ease-out motion-reduce:transition-none', 'from-emerald-600 to-emerald-300' => $isReached, 'from-accent to-orange-300' => ! $isReached]) style="width: {{ $progress }}%">
            @if ($progress > 0 && ! $isReached)
                <span class="absolute top-1/2 right-0 size-3 -translate-y-1/2 rounded-full bg-white ring-4 ring-accent/50" aria-hidden="true"></span>
            @endif
        </div>
    </div>
</div>
