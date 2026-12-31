<section class="relative w-full bg-ink text-white" data-scroll-hero>
    <div class="hero-scroll-stage relative isolate overflow-hidden">
    {{-- FONDO DEL HERO --}}
    <div class="absolute inset-0 -z-10">
        <img class="h-full w-full object-cover object-[65%_center] transition-transform duration-1000 ease-out hover:scale-105 sm:object-[58%_center]"
            src="{{ asset('images/home/equipamiento-deportivo-atardecer.webp') }}"
            alt=""
            width="1800" height="1200" fetchpriority="high" />
        <video class="hero-scroll-video absolute inset-0 h-full w-full object-cover object-center" data-src="{{ asset('images/media/padel_saque_scroll.mp4') }}" muted playsinline preload="auto" aria-hidden="true"></video>
        {{-- Degradado lateral oscuro para garantizar lectura perfecta del texto izquierdo --}}
        <div class="absolute inset-0 bg-gradient-to-r from-black/90 via-black/65 to-black/20"></div>
        {{-- Degradado inferior para fundir con el resto de la página --}}
        <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-black/30"></div>
    </div>

    {{-- CONTENIDO ALINEADO CON LA CABECERA DE LA WEB --}}
    <div class="hero-scroll-content store-container relative z-10 flex min-h-[82vh] flex-col justify-between py-[clamp(2rem,6vh,5rem)] lg:min-h-[82svh]">

        {{-- BARRA SUPERIOR: Etiqueta deportiva y badge técnico --}}
        <div class="flex flex-wrap items-center justify-between gap-4" data-hero-reveal="0.03" data-hero-reveal-mobile="-0.14">
            <div class="inline-flex items-center gap-2.5 rounded-full border border-white/15 bg-white/10 px-4 py-1.5 max-sm:bg-black/50 sm:backdrop-blur-md">
                <span class="relative flex size-2">
                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-accent opacity-75"></span>
                    <span class="relative inline-flex size-2 rounded-full bg-accent"></span>
                </span>
                <span class="text-[11px] font-bold tracking-widest text-white uppercase">
                    Advertencia: esta web no mejora tu nivel. La camiseta ya no será la excusa.
                </span>
            </div>

            {{-- <span class="hidden rounded-full border border-white/20 bg-black/40 px-4 py-1.5 text-[10px] font-extrabold tracking-[0.2em] text-white/90 uppercase backdrop-blur-md sm:inline-block">
                La cercanía es la clave
            </span> --}}
        </div>

        {{-- BLOQUE CENTRAL: Titular gigante + Llamada a la acción + Tarjeta flotante derecha --}}
        <div class="hero-scroll-main my-auto grid items-end gap-10 py-[clamp(1rem,3vh,2.5rem)] lg:grid-cols-12">
            {{-- Columna izquierda: Mensaje principal --}}
            <div class="lg:col-span-8">
                <h1 class="text-[clamp(2rem,10vw,2.5rem)] sm:text-[clamp(2.5rem,min(8vw,8vh),6.8rem)] leading-[0.92] font-black tracking-[-0.05em] text-white uppercase italic" data-hero-reveal="0.13" data-hero-reveal-mobile="-0.14">
                    ¿Te crees buenísimo?<br>
                    La pista decide.
                    <span class="inline-block text-accent">Nosotros ponemos el equipo.</span>
                </h1>

                <p class="mt-6 max-w-md text-base leading-relaxed font-medium text-white/80 sm:text-lg" data-hero-reveal="0.28" data-hero-reveal-mobile="0.08">
                    Ropa y equipamiento deportivo en Toledo. Para competir, sudar o seguir contando aquella pachanga.
                </p>

                <div class="hero-scroll-actions mt-8 flex flex-wrap items-center gap-4" data-hero-reveal="0.42" data-hero-reveal-mobile="0.2">
                    <a class="group inline-flex items-center gap-3 rounded-full bg-accent px-7 py-4 text-xs font-extrabold tracking-wider text-white uppercase shadow-lg shadow-accent/30 transition-all duration-300 hover:-translate-y-0.5 hover:bg-white hover:text-ink"
                        href="{{ route('category.view', 'padel') }}" wire:navigate>
                        <span>¿Pádel?</span>
                        <x-store-icon class="size-4 transition-transform duration-300 group-hover:translate-x-1 max-sm:hidden" />
                    </a>

                    <a class="inline-flex items-center gap-2 rounded-full border border-white/25 bg-white/10 px-6 py-4 text-xs font-bold tracking-wider text-white uppercase transition-colors hover:border-white sm:backdrop-blur-md hover:bg-white/20"
                       href="{{ route('category.view', 'futbol') }}" wire:navigate>
                        <span>¿Fútbol?</span>
                         <x-store-icon class="size-4 transition-transform duration-300 group-hover:translate-x-1 max-sm:hidden" />
                    </a>
                    <a class="group inline-flex items-center gap-3 rounded-full bg-accent px-7 py-4 text-xs font-extrabold tracking-wider text-white uppercase shadow-lg shadow-accent/30 transition-all duration-300 hover:-translate-y-0.5 hover:bg-white hover:text-ink"
                       href="{{ route('category.view', 'atletismo') }}" wire:navigate>
                        <span>¿Atletismo?</span>
                         <x-store-icon class="size-4 transition-transform duration-300 group-hover:translate-x-1 max-sm:hidden" />
                    </a>
                </div>
            </div>

            {{-- Columna derecha: Tarjeta editorial flotante en escritorio --}}
            <div class="hidden lg:col-span-4 lg:flex lg:justify-end" data-hero-reveal="0.56" data-hero-origin="right">
                <a href="{{ route('search.view') }}" wire:navigate
                    class="group w-full max-w-xs rounded-2xl border border-white/15 bg-black/45 p-6 backdrop-blur-md transition-all duration-300 hover:border-accent/60 hover:bg-black/65">
                    <div class="flex items-start justify-between gap-4">
                        <span class="rounded-md bg-accent/20 px-2.5 py-1 text-[10px] font-extrabold tracking-widest text-accent uppercase">
                            Distribuidor
                        </span>
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full border border-white/30 text-sm text-white transition-all duration-300 group-hover:rotate-45 group-hover:border-accent group-hover:bg-accent" aria-hidden="true">
                            ↗
                        </span>
                    </div>

                    <p class="mt-5 text-2xl leading-none font-black tracking-tight text-white uppercase italic">
                        Givova, Softee,<br>
                        Bullpadel, Head y más
                    </p>
                    <p class="mt-2.5 text-xs leading-relaxed text-white/70">
                        Tú trae el ego. Del equipo nos ocupamos nosotros.
                    </p>
                </a>
            </div>
        </div>

        {{-- BARRA INFERIOR: Indicadores de valor de tienda (Confianza rápida) --}}
        <div class="grid grid-cols-2 gap-4 border-t border-white/15 pt-6 text-xs sm:grid-cols-3 lg:max-w-2xl" data-hero-reveal="0.7" data-hero-reveal-mobile="0.42">
            <div>
                <p class="font-extrabold tracking-wider text-white uppercase">Que se sepa quién eres</p>
                <p class="mt-0.5 text-white/65">Nombre, dorsal y patrocinadores. La modestia va aparte.</p>
            </div>
            <div>
                <p class="font-extrabold tracking-wider text-white uppercase">Clubes, equipos y colegios</p>
                <p class="mt-0.5 text-white/65">Chándales, sudaderas y material. Las ganas las ponéis vosotros.</p>
            </div>
            <div class="col-span-2 sm:col-span-1">
                <p class="font-extrabold tracking-wider text-white uppercase">Cerca de ti en Toledo</p>
                <p class="mt-0.5 text-white/65">En el resto de España, envío en unos 4–7 días.</p>
            </div>
        </div>
    </div>

    <div class="pointer-events-none absolute inset-x-0 top-0 z-20 hidden items-end justify-center px-5 pb-6 sm:items-center sm:pb-0" data-hero-scroll-cue aria-hidden="true">
        <div class="flex max-w-sm items-center gap-3 rounded-full border border-white/30 bg-black/90 px-5 py-3 text-center shadow-2xl sm:flex-col sm:gap-4 sm:rounded-2xl sm:px-8 sm:py-7 sm:backdrop-blur-md">
            <svg class="hero-scroll-cue-hand size-7 text-white sm:size-24" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M24 38V12a4 4 0 0 1 8 0v15a5 5 0 0 1 10-1c3-1 6 1 7 4 3 0 6 3 6 6v7c0 10-7 16-16 16h-3c-6 0-10-2-13-7l-8-11c-2-3-1-6 1-7 3-1 5 0 7 2l1 2Z" />
                <path d="M32 27v6m10-7v7m7-3v6" />
                <path class="text-accent" d="M10 10v17m-5-5 5 5 5-5" stroke="currentColor" />
            </svg>
            <p class="text-sm font-black tracking-wider text-white uppercase sm:text-2xl">Desliza para descubrir</p>
            <p class="text-sm font-semibold text-white/80 max-sm:hidden">Usa la rueda o desliza hacia abajo</p>
        </div>
    </div>
    </div>
</section>
