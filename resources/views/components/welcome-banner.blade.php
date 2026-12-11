<section class="relative isolate w-full overflow-hidden bg-ink text-white">
    {{-- IMAGEN DE FONDO A PANTALLA COMPLETA (100% ANCHO) --}}
    <div class="absolute inset-0 -z-10">
        <img class="h-full w-full object-cover object-[65%_center] transition-transform duration-1000 ease-out hover:scale-105 sm:object-[58%_center]"
            src="{{ asset('images/running-editorial.jpg') }}"
            alt="Corredores entrenando juntos al aire libre"
            width="1800" height="1200" fetchpriority="high" />

        {{-- Degradado lateral oscuro para garantizar lectura perfecta del texto izquierdo --}}
        <div class="absolute inset-0 bg-gradient-to-r from-black/90 via-black/65 to-black/20"></div>
        {{-- Degradado inferior para fundir con el resto de la página --}}
        <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-black/30"></div>
    </div>

    {{-- CONTENIDO ALINEADO CON LA CABECERA DE LA WEB --}}
    <div class="store-container relative z-10 flex min-h-[82vh] flex-col justify-between py-12 sm:py-16 lg:min-h-[680px] lg:py-20">

        {{-- BARRA SUPERIOR: Etiqueta deportiva y badge técnico --}}
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="inline-flex items-center gap-2.5 rounded-full border border-white/15 bg-white/10 px-4 py-1.5 backdrop-blur-md">
                <span class="relative flex size-2">
                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-accent opacity-75"></span>
                    <span class="relative inline-flex size-2 rounded-full bg-accent"></span>
                </span>
                <span class="text-[11px] font-bold tracking-widest text-white uppercase">
                    Hecho para seguirte el ritmo
                </span>
            </div>

            <span class="hidden rounded-full border border-white/20 bg-black/40 px-4 py-1.5 text-[10px] font-extrabold tracking-[0.2em] text-white/90 uppercase backdrop-blur-md sm:inline-block">
                Move your way · Nueva temporada
            </span>
        </div>

        {{-- BLOQUE CENTRAL: Titular gigante + Llamada a la acción + Tarjeta flotante derecha --}}
        <div class="my-auto grid items-end gap-10 py-10 lg:grid-cols-12">
            {{-- Columna izquierda: Mensaje principal --}}
            <div class="lg:col-span-8">
                <h1 class="text-[clamp(3.2rem,8vw,6.8rem)] leading-[0.92] font-black tracking-[-0.04em] text-white uppercase">
                    Equipación<br>
                    personalizada<br>
                    <span class="text-accent">en Toledo.</span>
                </h1>

                <p class="mt-6 max-w-md text-base leading-relaxed font-medium text-white/80 sm:text-lg">
                    Ropa deportiva personalizada para escuelas y clubes de pádel y otros deportes. Atención cercana para toda la provincia de Toledo.
                </p>

                <div class="mt-8 flex flex-wrap items-center gap-4">
                    <a class="group inline-flex items-center gap-3 rounded-xl bg-accent px-7 py-4 text-xs font-extrabold tracking-wider text-white uppercase shadow-lg shadow-accent/30 transition-all duration-300 hover:-translate-y-0.5 hover:bg-white hover:text-ink"
                        href="{{ route('category.view', 'padel') }}" wire:navigate>
                        <span>Descubre la ropa de pádel</span>
                        <x-store-icon class="size-4 transition-transform duration-300 group-hover:translate-x-1" />
                    </a>

                    <a class="inline-flex items-center gap-2 rounded-xl border border-white/25 bg-white/10 px-6 py-4 text-xs font-bold tracking-wider text-white uppercase backdrop-blur-md transition-colors hover:border-white hover:bg-white/20"
                        href="{{ route('search.view') }}" wire:navigate>
                        <span>Ver catálogo completo</span>
                    </a>
                </div>
            </div>

            {{-- Columna derecha: Tarjeta editorial flotante en escritorio --}}
            <div class="hidden lg:col-span-4 lg:flex lg:justify-end">
                <a href="{{ route('search.view') }}" wire:navigate
                    class="group w-full max-w-xs rounded-2xl border border-white/15 bg-black/45 p-6 backdrop-blur-md transition-all duration-300 hover:border-accent/60 hover:bg-black/65">
                    <div class="flex items-start justify-between gap-4">
                        <span class="rounded-md bg-accent/20 px-2.5 py-1 text-[10px] font-extrabold tracking-widest text-accent uppercase">
                            Rendimiento
                        </span>
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full border border-white/30 text-sm text-white transition-all duration-300 group-hover:rotate-45 group-hover:border-accent group-hover:bg-accent" aria-hidden="true">
                            ↗
                        </span>
                    </div>

                    <p class="mt-5 text-2xl leading-none font-black tracking-tight text-white uppercase">
                        Menos excusas.<br>Más movimiento.
                    </p>
                    <p class="mt-2.5 text-xs leading-relaxed text-white/70">
                        Equipaciones personalizables para clubes, equipos y deportistas exigentes.
                    </p>
                </a>
            </div>
        </div>

        {{-- BARRA INFERIOR: Indicadores de valor de tienda (Confianza rápida) --}}
        <div class="grid grid-cols-2 gap-4 border-t border-white/15 pt-6 text-xs sm:grid-cols-3 lg:max-w-2xl">
            <div>
                <p class="font-extrabold tracking-wider text-white uppercase">Personalización</p>
                <p class="mt-0.5 text-white/65">Dorsal y nombre a medida</p>
            </div>
            <div>
                <p class="font-extrabold tracking-wider text-white uppercase">Clubes y Equipos</p>
                <p class="mt-0.5 text-white/65">Equipaciones completas</p>
            </div>
            <div class="col-span-2 sm:col-span-1">
                <p class="font-extrabold tracking-wider text-white uppercase">Envío Rápido</p>
                <p class="mt-0.5 text-white/65">Directo a tu club o domicilio</p>
            </div>
        </div>
    </div>
</section>
