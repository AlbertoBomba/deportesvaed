@component('layouts.storefront', [
    'title' => $post->title.' | VAED',
    'description' => $post->summary,
    'canonical' => route('case-studies.show', $post->slug),
    'image' => $post->cover_image ? Storage::disk('public')->url($post->cover_image) : null,
    'type' => 'article',
])
    <article class="store-container max-w-5xl py-10 sm:py-16">
        <a href="{{ route('case-studies.index') }}" wire:navigate class="inline-flex min-h-11 items-center text-sm font-bold underline">Todos los casos de éxito</a>
        <header class="my-8 space-y-5">
            <time class="eyebrow text-muted" datetime="{{ $post->published_at->toAtomString() }}">{{ $post->published_at->format('d/m/Y') }}</time>
            <h1 class="display-title text-4xl sm:text-6xl">{{ $post->title }}</h1>
            <p class="text-lg leading-8 text-muted">{{ $post->summary }}</p>
        </header>
        @if ($post->cover_image)<img src="{{ Storage::disk('public')->url($post->cover_image) }}" alt="{{ $post->title }}" class="mb-8 max-h-[36rem] w-full rounded-2xl object-cover" width="1200" height="800" />@endif
        <div class="product-description leading-8">{!! str($post->body)->sanitizeHtml() !!}</div>
        @if ($post->images)
            <section class="mt-10 grid gap-4 sm:grid-cols-2" aria-label="Galería del trabajo">
                @foreach ($post->images as $image)
                    <img src="{{ Storage::disk('public')->url($image) }}" alt="{{ $post->title }} — imagen {{ $loop->iteration }}" class="w-full rounded-xl object-contain" loading="lazy" width="800" height="600" />
                @endforeach
            </section>
        @endif
        @foreach ($post->videos ?? [] as $video)
            <section class="mt-8" aria-label="Vídeo del trabajo {{ $loop->iteration }}">
                @if (($video['type'] ?? '') === 'upload' && ! empty($video['path']))
                    <video controls playsinline preload="metadata" class="max-h-[36rem] w-full rounded-xl bg-black">
                        <source src="{{ Storage::disk('public')->url($video['path']) }}" />
                        Tu navegador no permite reproducir este vídeo.
                    </video>
                @elseif (($embed = \App\Support\VideoEmbed::url($video['url'] ?? '')))
                    <div x-data="{ loadVideo: false }">
                        <button x-show="!loadVideo" type="button" class="flex aspect-video w-full flex-col items-center justify-center gap-4 rounded-xl bg-ink p-6 text-white"
                            x-on:click="loadVideo = true">
                            <span class="text-xl font-black">Cargar vídeo</span>
                            <span class="text-sm">Al pulsar se conectará con YouTube o Vimeo, que podrá utilizar sus propias cookies.</span>
                        </button>
                        <template x-if="loadVideo">
                            <iframe src="{{ $embed }}" title="{{ $post->title }} — vídeo {{ $loop->iteration }}" class="aspect-video w-full rounded-xl" loading="lazy" allow="fullscreen; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                        </template>
                    </div>
                @else
                    <p class="text-sm text-muted">Vídeo no disponible.</p>
                @endif
            </section>
        @endforeach
        <div class="mt-12 rounded-2xl bg-ink p-8 text-white"><h2 class="panel-title">El próximo equipo puede ser el tuyo.</h2><a href="{{ route('contact.view') }}" wire:navigate class="button-primary mt-5">Cuéntanos tu proyecto <x-store-icon /></a></div>
    </article>
@endcomponent
