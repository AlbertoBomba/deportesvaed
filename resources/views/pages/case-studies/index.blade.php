@component('layouts.storefront', [
    'title' => 'Casos de éxito | VAED',
    'description' => 'Los trabajos y proyectos de personalización de VAED para clubes, escuelas y equipos.',
    'canonical' => route('case-studies.index'),
])
    <x-page-hero eyebrow="Equipos con identidad propia" title="Casos de éxito">
        <x-slot:description><p>Así vestimos los colores de cada equipo. Conoce nuestros últimos trabajos.</p></x-slot:description>
    </x-page-hero>
    <section class="store-container py-12">
        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($posts as $post)
                <article class="flex flex-col overflow-hidden rounded-2xl border border-ink/10 bg-white">
                    @if ($post->cover_image)
                        <a href="{{ route('case-studies.show', $post->slug) }}" wire:navigate tabindex="-1" aria-hidden="true">
                            <img src="{{ Storage::disk('public')->url($post->cover_image) }}" alt="" class="aspect-[4/3] w-full object-cover" loading="lazy" width="600" height="450" />
                        </a>
                    @endif
                    <div class="flex flex-1 flex-col gap-4 p-6">
                        <time class="text-xs text-muted" datetime="{{ $post->published_at->toAtomString() }}">{{ $post->published_at->format('d/m/Y') }}</time>
                        <h2 class="text-2xl font-black uppercase italic"><a href="{{ route('case-studies.show', $post->slug) }}" wire:navigate class="hover:text-accent">{{ $post->title }}</a></h2>
                        <p class="text-sm leading-7 text-muted">{{ $post->summary }}</p>
                        <a href="{{ route('case-studies.show', $post->slug) }}" wire:navigate class="mt-auto inline-flex min-h-11 items-center font-bold text-accent">Ver el trabajo <x-store-icon class="ml-2 size-4" /></a>
                    </div>
                </article>
            @empty
                <div class="empty-state sm:col-span-2 lg:col-span-3"><h2 class="panel-title">Pronto compartiremos nuestros trabajos.</h2><p>Mientras tanto, cuéntanos qué quieres preparar para tu equipo.</p><a class="button-primary" href="{{ route('contact.view') }}" wire:navigate>Contactar con VAED</a></div>
            @endforelse
        </div>
        <div class="mt-8">{{ $posts->links() }}</div>
    </section>
@endcomponent
