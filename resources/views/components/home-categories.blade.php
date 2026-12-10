@php
    $groups = [
        [
            'class' => 'sm:grid-cols-2',
            'size' => 'aspect-[5/4] sm:aspect-[4/3]',
            'title-size' => 'sm:text-3xl lg:text-4xl',
            'categories' => [
                'futbol' => ['Fútbol', 'Para cada partido', 'Equipación para jugar en equipo.', 'images/category-football-pexels-38259022.jpg'],
                'padel' => ['Pádel', 'Dentro de la pista', 'Muévete con libertad en cada punto.', 'images/category-padel-pexels-35248374.jpg'],
            ],
        ],
        [
            'class' => 'sm:grid-cols-3',
            'size' => 'aspect-[5/3] sm:aspect-[4/3]',
            'title-size' => 'sm:text-3xl lg:text-xl xl:text-2xl 2xl:text-3xl',
            'categories' => [
                'baloncesto' => ['Baloncesto', 'A pie de cancha', 'Todo para dejar huella en la pista.', 'images/category-basketball-pexels-974498.jpg'],
                'atletismo' => ['Atletismo', 'A tu propio ritmo', 'Preparados para cada kilómetro.', 'images/category-athletics-pexels-8533790.jpg'],
                'personalizacion' => ['Personalización', 'Hecho para tu equipo', 'Dale identidad a tu equipación.', 'images/category-customization-pexels-33650428.jpg'],
            ],
        ],
    ];
@endphp

<section class="store-container py-14 sm:py-20 lg:flex lg:h-screen lg:min-h-[640px] lg:flex-col lg:py-6" aria-labelledby="home-categories-title">
    <div class="flex flex-wrap items-end justify-between gap-5">
        <div>
            <p class="eyebrow text-accent">Encuentra tu juego</p>
            <h2 id="home-categories-title" class="display-title mt-3 text-4xl sm:text-5xl">Tu deporte.<br>Tu equipación.</h2>
        </div>
        <p class="max-w-xs text-sm leading-6 text-muted">Dentro y fuera de la pista, encuentra lo que necesitas para darlo todo.</p>
    </div>

    <div class="mt-9 space-y-4 sm:space-y-5 lg:mt-6 lg:grid lg:min-h-0 lg:flex-1 lg:grid-rows-[minmax(0,3fr)_minmax(0,2fr)] lg:gap-5 lg:space-y-0">
        @foreach ($groups as $group)
            <div class="grid grid-cols-1 gap-4 sm:gap-5 lg:min-h-0 {{ $group['class'] }}">
                @foreach ($group['categories'] as $key => [$title, $eyebrow, $description, $image])
                    <a
                        href="{{ route('category.view', $key) }}" wire:navigate
                        class="group relative isolate flex {{ $group['size'] }} flex-col justify-between overflow-hidden rounded-2xl bg-ink p-5 text-white shadow-sm motion-safe:transition motion-safe:duration-300 motion-safe:hover:z-10 motion-safe:hover:scale-[1.02] motion-safe:hover:shadow-xl motion-safe:focus-visible:z-10 motion-safe:focus-visible:scale-[1.02] sm:p-6 lg:aspect-auto lg:h-full lg:min-h-0 lg:p-5 xl:p-6">
                        <img src="{{ asset($image) }}" alt="" loading="lazy"
                            class="absolute inset-0 -z-20 h-full w-full object-cover motion-safe:transition-transform motion-safe:duration-700 motion-safe:group-hover:scale-105" />
                        <span class="absolute inset-0 -z-10 bg-linear-to-t from-black/90 via-black/30 to-black/20" aria-hidden="true"></span>

                        <span class="self-start rounded-full border border-white/25 bg-black/35 px-3 py-1.5 text-[10px] font-bold tracking-[0.16em] text-white uppercase backdrop-blur-sm">{{ $eyebrow }}</span>
                        <div class="flex items-end justify-between gap-4 lg:gap-2">
                            <div>
                                <h3 class="text-2xl leading-none font-black tracking-tight uppercase {{ $group['title-size'] }}">{{ $title }}</h3>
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
