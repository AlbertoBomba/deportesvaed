@component('layouts.storefront', [
    'title' => 'Quién es VAED | Deporte y personalización',
    'description' => 'Desde La Puebla de Montalbán, Toledo, ayudamos a clubes, escuelas y equipos a vestir sus colores.',
    'canonical' => route('about.view'),
])
    <x-page-hero eyebrow="Amateur en la liga. Profesional en los detalles." title="Quién es VAED">
        <x-slot:description><p>Somos personas y tratamos con personas.</p></x-slot:description>
    </x-page-hero>
    <section class="store-container grid items-center gap-10 py-12 lg:grid-cols-2 lg:py-20">
        <img src="{{ asset('images/home/dtf_cd_puebla.jpeg') }}" alt="Personalización de una camiseta en VAED" class="aspect-square w-full rounded-2xl object-cover" width="800" height="800" />
        <div class="space-y-6">
            <h2 class="display-title text-4xl sm:text-5xl">Tu equipo. Tus colores. Nuestra atención.</h2>
            <p class="leading-8 text-muted">Desde La Puebla de Montalbán, Toledo, ayudamos a escuelas, clubes y equipos a vestir sus colores. Te atendemos por teléfono, videollamada o en reuniones presenciales.</p>
            <p class="leading-8 text-muted">Acercamos materiales de calidad y una personalización cuidada al deporte amateur y modesto. Elegimos la técnica adecuada para cada prenda: vinilo PU, DTF o sublimación parcial.</p>
            <p class="leading-8 text-muted">Probamos los productos para explicarte con claridad para qué sirven, qué puedes esperar y cuándo elegirlos. Sin tecnicismos de más. Sin venderte humo.</p>
            <a class="button-primary" href="{{ route('contact.view') }}" wire:navigate>Cuéntanos qué necesita tu equipo <x-store-icon /></a>
        </div>
    </section>
@endcomponent
