<div>
    <x-welcome-banner />

    <x-home-categories />

    <section class="w-full  border-ink/15 bg-gradient-to-b from-black via-ink via-80% to-transparent">
        <div class="grid w-full gap-5 px-5 py-6 sm:grid-cols-3 sm:gap-8 sm:px-8 lg:px-14">
            @foreach (['01' => ['Elige tu ropa', 'Usa la cabeza, no las ganas'], '02' => ['Dinos escudo, logo, sponsor..', 'Dinos todo lo que quieras personalizar'], '03' => ['¡Empieza el partido!', 'Seguro que perderás el partido, asique pierde con estilo.']] as $number => [$title, $description])
                <div class="flex items-start gap-4">
                    <span class="eyebrow pt-1 text-white">{{ $number }}</span>
                    <div><p class="text-sm font-bold text-white">{{ $title }}</p><p class="mt-1 text-xs leading-5 text-white/70">{{ $description }}</p></div>
                </div>
            @endforeach
        </div>
    </section>

    <div class="store-container">
        <section class="py-14 sm:py-20" aria-labelledby="latest-products">
            <div class="flex flex-wrap items-end justify-between gap-5">
                <div><p class="eyebrow text-muted">Venga, campeón: mirar no cuenta como entrenar.</p><h2 id="latest-products" class="display-title mt-3 text-4xl sm:text-5xl">pilla algo, o si siendo un triste</h2></div>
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
            <div class="p-8 sm:p-12"><p class="eyebrow text-muted">¿Por qué somos diferentes?</p><h2 class="display-title mt-5 text-4xl sm:text-6xl">Muy sencillo...<br><span class="text-accent">Somos personas, y tratamos con personas.</span></h2><p class="mt-5 max-w-lg text-sm leading-7 text-muted">Desde La Puebla de Montalbán - Toledo ayudamos a escuelas y clubes de pádel, otros deportes... Incluso al equipo de 12 mataos que busca la escusa de el partido para tomar 4 cervezas después del partido. Sí, ayudamos a todo tipo de equipos de toda la provincia de Toledo a vestir sus colores. Te atendemos por teléfono, videollamada o en reuniones presenciales. Sí, en persona: todavía existe.</p></div>
            <div class="flex items-end p-8 pt-0 sm:p-12 md:pl-0"><a class="button-secondary" href="{{ route('category.view', 'personalizacion') }}" wire:navigate>Personaliza el equipo <x-store-icon /></a></div>
        </section>

        <section class="mb-16 grid overflow-hidden  bg-black text-white lg:grid-cols-2" aria-labelledby="amateur-sport-title">
            <figure class="relative min-w-0">
                <img src="{{ asset('images/category-customization-pexels-33650428.jpg') }}"
                    alt="Preparación de una camiseta en una prensa de personalización textil"
                    width="900" height="800" loading="lazy"
                    class="aspect-[4/3] w-full object-cover lg:absolute lg:inset-0 lg:h-full lg:aspect-auto" />

            </figure>

            <div class="min-w-0 space-y-8 p-6 sm:p-10 lg:p-12">
                <header class="space-y-4">
                    <p class="eyebrow text-orange-300">Amateur en la liga. Profesional en los detalles.</p>
                    <h2 id="amateur-sport-title" class="display-title text-4xl sm:text-5xl">Profesionalizamos el deporte <span class="text-orange-300">amateur y modesto.</span></h2>
                    <p class="text-sm leading-7 text-white/80">No hace falta jugar en primera para vestir y entrenar como un equipo de verdad. Acercamos materiales de calidad y una personalización cuidada a clubes, escuelas y equipos que lo dan todo, sea cual sea su categoría.</p>
                </header>

                <div class="space-y-4">
                    <h3 class="text-lg font-bold">La técnica adecuada para cada prenda.</h3>
                    <dl class="space-y-4 text-sm leading-6">
                        <div>
                            <dt class="font-bold text-orange-300">Vinilo PU</dt>
                            <dd class="mt-1 text-white/80">Para nombres, dorsales y diseños sencillos, con un acabado flexible.</dd>
                        </div>
                        <div>
                            <dt class="font-bold text-orange-300">DTF</dt>
                            <dd class="mt-1 text-white/80">Para escudos, patrocinadores y diseños a todo color con más detalle.</dd>
                        </div>
                        <div>
                            <dt class="font-bold text-orange-300">Sublimación parcial</dt>
                            <dd class="mt-1 text-white/80">Para personalizar zonas de prendas claras de poliéster compatibles, integrando el diseño en el tejido.</dd>
                        </div>
                    </dl>
                </div>

                <div class="space-y-3 border-t border-white/20 pt-6">
                    <h3 class="text-lg font-bold">Primero lo probamos. Después te lo contamos.</h3>
                    <p class="text-sm leading-7 text-white/80">Todos los productos de la web los hemos probado antes. Así podemos darte una descripción clara, sencilla y precisa: para qué sirve mejor cada prenda o material de entrenamiento, qué puedes esperar y cuándo elegirlo. Sin tecnicismos de más. Sin venderte humo.</p>
                </div>

                <a class="inline-flex min-h-12 items-center justify-center gap-3 rounded-full bg-white px-6 py-3 text-sm font-bold text-black transition-colors hover:bg-orange-300"
                    href="{{ route('category.view', 'personalizacion') }}" wire:navigate>Viste a tu equipo <x-store-icon /></a>
            </div>
        </section>
    </div>
</div>
