@php
    $groups = [
        [
            'class' => 'sm:grid-cols-2 lg:grid-cols-[7fr_5fr]',
            'size' => 'aspect-[5/4] sm:aspect-[4/3]',
            'title-size' => 'sm:text-3xl lg:text-4xl',
            'categories' => [
                'futbol' => ['Fútbol', 'El VAR no te va a salvar de ese control.', 'Equipación para jugar en equipo. El talento no viene incluido.', 'images/category-football-pexels-38259022.jpg', 'lg:h-96 lg:pr-14 xl:pr-14'],
                'padel' => ['Pádel', 'Dos puntos buenos y ya te crees Coello. Baja a pista.', 'Palas y ropa para cada partido. La bandeja ya es cosa tuya.', 'images/category-padel-pexels-35248374.jpg', 'lg:-ml-8 lg:mt-16 lg:h-80 lg:w-[calc(100%+2rem)]'],
            ],
        ],
        [
            'class' => 'sm:grid-cols-3 lg:grid-cols-[1.15fr_0.85fr_1fr]',
            'size' => 'aspect-[5/3] sm:aspect-[4/3]',
            'title-size' => 'sm:text-3xl lg:text-xl xl:text-2xl 2xl:text-3xl',
            'categories' => [
                'baloncesto' => ['Baloncesto', 'Te eligieron por alto. Ahora toca aprender a tirar.', 'Camisetas y balones. Los triples no están garantizados.', 'images/category-basketball-pexels-974498.jpg', 'lg:h-80 lg:pr-14 xl:pr-14'],
                'atletismo' => ['Atletismo', 'Tu reloj dice «ritmo suave». Tu ego dice «maratón».', 'Ropa y zapatillas para cada kilómetro. Sí, cada uno.', 'images/category-athletics-pexels-8533790.jpg', 'lg:-ml-8 lg:mt-10 lg:h-72 lg:w-[calc(100%+2rem)] lg:pr-14 xl:pr-14'],
                'balonmano' => ['Balonmano', 'Tres pasos. Un salto. Todo por el equipo.', 'Ropa y balones para darlo todo en la pista.', 'images/category-handball-pexels-25048041.jpg', 'lg:-ml-8 lg:mt-4 lg:h-[19rem] lg:w-[calc(100%+2rem)]'],
            ],
        ],
        [
            'class' => 'sm:grid-cols-2 lg:grid-cols-[7fr_5fr]',
            'size' => 'aspect-[5/4] sm:aspect-[4/3]',
            'title-size' => 'sm:text-3xl lg:text-4xl',
            'categories' => [
                'running' => ['Running', 'Kilómetros sí. Excusas, las justas.', 'Ropa y equipación para disfrutar de cada salida.', 'images/running-editorial.jpg', 'lg:h-80 lg:pr-14 xl:pr-14'],
                'voleibol' => ['Voleibol', 'Tres toques para hacerlo fácil. O casi.', 'Balones y ropa para compartir cada punto.', 'images/category-volleyball-pexels-30290766.jpg', 'lg:-ml-8 lg:mt-10 lg:h-72 lg:w-[calc(100%+2rem)]'],
            ],
        ],
    ];
@endphp

<section class="w-full overflow-x-clip py-14 sm:py-20 lg:bg-black lg:py-6 lg:text-white" aria-labelledby="home-categories-title">
    <div class="flex flex-wrap items-end justify-between gap-5 px-5 sm:px-8 lg:px-14">
        <div>
            <p class="eyebrow text-accent lg:text-orange-300">¿Sigues entrenando con la camiseta de la ferretería? Puedes hacerlo mejor.</p>
            <h2 id="home-categories-title" class="display-title mt-3 text-4xl sm:text-5xl">A ver qué excusa te queda.</h2>
        </div>
        <p class="max-w-xs text-sm leading-6 text-muted lg:text-white/80">Talento no vendemos. Lo demás, igual sí.</p>
    </div>

    <div class="mt-9 space-y-4 sm:space-y-5 lg:mt-6 lg:space-y-6">
        @foreach ($groups as $group)
            <div class="grid grid-cols-1 gap-4 sm:gap-5 lg:gap-0 {{ $group['class'] }}">
                @foreach ($group['categories'] as $key => [$title, $eyebrow, $description, $image, $desktopLayout])
                    <a
                        href="{{ route('category.view', $key) }}" wire:navigate
                        class="group relative isolate flex {{ $group['size'] }} flex-col justify-between overflow-hidden rounded-2xl bg-ink p-5 text-white shadow-sm focus-visible:outline-offset-[-4px] motion-safe:transition motion-safe:duration-300 motion-safe:hover:z-10 motion-safe:hover:scale-[1.02] motion-safe:hover:shadow-xl motion-safe:focus-visible:z-10 sm:p-6 lg:aspect-auto lg:min-w-0 lg:p-5 lg:hover:z-20 lg:focus-visible:z-20 xl:p-6 {{ $desktopLayout }}">
                        <img src="{{ asset($image) }}" alt="" loading="lazy"
                            class="absolute inset-0 -z-20 h-full w-full object-cover motion-safe:transition-transform motion-safe:duration-700 motion-safe:group-hover:scale-105" />
                        <span class="absolute inset-0 -z-10 bg-linear-to-t from-black/90 via-black/30 to-black/20" aria-hidden="true"></span>

                        <span class="self-start rounded-full border border-white/25 bg-black/35 px-3 py-1.5 text-xs font-bold text-white backdrop-blur-sm">{{ $eyebrow }}</span>
                        <div class="flex items-end justify-between gap-4 lg:gap-2">
                            <div>
                                <h3 class="text-3xl leading-none font-black tracking-tight uppercase italic {{ $group['title-size'] }}">{{ $title }}</h3>
                                <p class="mt-2 max-w-64 text-xs leading-5 text-white/85 sm:text-sm">{{ $description }}</p>
                                <span class="mt-4 inline-block text-xs font-bold tracking-wide lg:mt-2">
                                    Explorar categoría
                                </span>
                            </div>
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-full border border-white/60 bg-white/10 motion-safe:transition-colors group-hover:border-accent group-hover:bg-accent lg:size-9" aria-hidden="true">
                                <x-store-icon class="size-4" />
                            </span>
                        </div>
                    </a>
                @endforeach
            </div>
        @endforeach
    </div>
</section>
