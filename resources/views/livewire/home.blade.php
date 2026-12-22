<div>
    <x-welcome-banner />

    <x-home-categories />

    <div class="store-container">
        <div class="grid gap-5 border-b border-ink/15 py-6 sm:grid-cols-3 sm:gap-8">
            @foreach (['01' => ['Elige tu ropa', 'Usa la cabeza, no las ganas'], '02' => ['Dinos escudo, logo, sponsor..', 'Dinos todo lo que quieras personalizar'], '03' => ['¡Empieza el partido!', 'Parece un profesional, aunque seas un paquete.. ¡¡Disfruta!!']] as $number => [$title, $description])
                <div class="flex items-start gap-4">
                    <span class="eyebrow pt-1 text-accent">{{ $number }}</span>
                    <div><p class="text-sm font-bold">{{ $title }}</p><p class="mt-1 text-xs leading-5 text-muted">{{ $description }}</p></div>
                </div>
            @endforeach
        </div>

        <section class="py-14 sm:py-20" aria-labelledby="latest-products">
            <div class="flex flex-wrap items-end justify-between gap-5">
                <div><p class="eyebrow text-muted">Venga, campeón: mirar no cuenta como entrenar.</p><h2 id="latest-products" class="display-title mt-3 text-4xl sm:text-5xl">Elige algo. O sigue mirando.</h2></div>
                <a class="flex items-center gap-3 border-b border-ink pb-2 text-xs font-bold" href="{{ route('search.view') }}" wire:navigate>Ver la colección (sin excusas) <x-store-icon class="size-4" /></a>
            </div>
            <div class="mt-9 grid grid-cols-2 gap-x-4 gap-y-9 md:grid-cols-3 lg:grid-cols-4 lg:gap-x-6">
                @forelse ($products as $product)
                    <x-product-card :product="$product" />
                @empty
                    <div class="empty-state"><x-store-icon name="bag" class="size-9" /><p>Hoy no hay nada. Vaya, justo cuando ibas a entrenar.</p><p class="text-sm">Vuelve pronto. La excusa no te la podemos quitar.</p></div>
                @endforelse
            </div>
        </section>

        <section class="mb-16 grid overflow-hidden rounded-2xl bg-[#e8e8de] md:grid-cols-[1fr_auto]">
            <div class="p-8 sm:p-12"><p class="eyebrow text-muted">Que se note quién manda en la pista</p><h2 class="display-title mt-5 text-4xl sm:text-6xl">Que os reconozcan<br><span class="text-accent">antes del marcador.</span></h2><p class="mt-5 max-w-lg text-sm leading-7 text-muted">Desde La Puebla de Montalbán ayudamos a escuelas y clubes de pádel y otros deportes de toda la provincia de Toledo a vestir sus colores. Te atendemos por teléfono, videollamada o en reuniones presenciales. Sí, en persona: todavía existe.</p></div>
            <div class="flex items-end p-8 pt-0 sm:p-12 md:pl-0"><a class="button-secondary" href="{{ route('category.view', 'personalizacion') }}" wire:navigate>Personaliza el equipo <x-store-icon /></a></div>
        </section>
    </div>
</div>
