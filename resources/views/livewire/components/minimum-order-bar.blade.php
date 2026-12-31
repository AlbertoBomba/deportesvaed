<div class="sticky top-[var(--store-navigation-bottom,0px)] z-30 border-b border-white/15 bg-ink text-white" data-minimum-order-bar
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
    <div class="store-container flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-6">
        <p class="text-center text-xs leading-5 sm:text-left sm:text-sm" role="status" aria-live="polite" aria-atomic="true">
            @if ($remaining->value > 0)
                Pedido mínimo: <strong>{{ $minimum->formatted() }}</strong>.
                Te faltan <strong>{{ $remaining->formatted() }}</strong> para poder comprar.
            @else
                <strong>¡Pedido mínimo alcanzado!</strong> Ya tienes el importe necesario para comprar o solicitar presupuesto.
            @endif
            <span class="block text-[10px] text-white/75 sm:inline sm:text-xs">IVA incluido, tras descuentos y sin envío.</span>
        </p>
        <div class="h-1.5 w-full shrink-0 overflow-hidden rounded-full bg-white/20 sm:w-40"
            role="progressbar" aria-label="Progreso del pedido mínimo" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($progress, 2) }}">
            <div class="h-full rounded-full bg-accent transition-[width] motion-reduce:transition-none" style="width: {{ $progress }}%"></div>
        </div>
    </div>
</div>
