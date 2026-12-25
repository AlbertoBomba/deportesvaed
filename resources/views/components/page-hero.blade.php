@props([
    'title',
    'eyebrow' => null,
    'image' => 'images/category-football-pexels-38259022.jpg',
    'step' => null,
    'steps' => ['Presupuesto', 'Pago', 'Pedido'],
    'stepsLabel' => 'Fases del presupuesto',
    'compact' => false,
])

<header {{ $attributes->class('relative isolate overflow-hidden bg-ink text-white') }}>
    <img src="{{ asset($image) }}" alt="" fetchpriority="high"
        class="absolute inset-y-0 right-0 -z-20 h-full w-full object-cover object-[50%_30%] opacity-60 lg:w-3/5 lg:opacity-100" />
    <div class="absolute inset-0 -z-10 bg-gradient-to-r from-ink via-ink/90 to-ink/40 lg:from-40% lg:via-ink/50 lg:via-65% lg:to-ink/10" aria-hidden="true"></div>
    <div class="absolute inset-x-0 bottom-0 -z-10 h-32 bg-gradient-to-t from-ink to-transparent" aria-hidden="true"></div>
    <div class="absolute inset-y-0 left-[38%] -z-10 hidden w-40 -skew-x-12 bg-gradient-to-b from-accent/50 to-accent/0 lg:block" aria-hidden="true"></div>

    <div @class(['store-container', 'pt-8 pb-8 lg:pt-10' => $compact, 'pt-10 pb-8 lg:pt-14 lg:pb-10' => ! $compact])>
        @isset($crumbs)
            <nav class="mb-7 flex flex-wrap items-center gap-2 text-xs font-semibold text-white/80 [&_a]:underline-offset-4 [&_a:hover]:text-white [&_a:hover]:underline" aria-label="Ruta de navegación">{{ $crumbs }}</nav>
        @endisset
        <div class="grid items-end gap-8 lg:grid-cols-12">
            <div class="min-w-0 lg:col-span-8">
                @if ($eyebrow)
                    <p class="eyebrow flex items-center gap-2.5"><span class="h-3 w-6 shrink-0 -skew-x-12 bg-accent" aria-hidden="true"></span>{{ $eyebrow }}</p>
                @endif
                <h1 @class(['display-title mt-5 max-w-5xl break-words text-balance', 'text-[clamp(2.2rem,5vw,4.5rem)]' => $compact, 'text-[clamp(2.6rem,7vw,6rem)]' => ! $compact])>{{ $title }}</h1>
                @isset($description)
                    <div class="mt-5 max-w-2xl space-y-3 text-base leading-relaxed text-white/85">{{ $description }}</div>
                @endisset
            </div>
            @if ($slot->isNotEmpty())
                <div class="min-w-0 lg:col-span-4">{{ $slot }}</div>
            @endif
        </div>

        @if ($step)
            <ol class="mt-10 grid gap-2 sm:gap-3" style="grid-template-columns: repeat({{ count($steps) }}, minmax(0, 1fr))" aria-label="{{ $stepsLabel }}">
                @foreach ($steps as $label)
                    <li @if ($loop->iteration === $step) aria-current="step" @endif
                        @class(['min-w-0 border-t-4 pt-3 text-[11px] font-extrabold tracking-wide uppercase sm:text-sm sm:tracking-wider', 'border-accent' => $loop->iteration <= $step, 'border-white/40 text-white/85' => $loop->iteration > $step])>
                        <span class="block sm:inline" aria-hidden="true">0{{ $loop->iteration }}</span> {{ $label }}
                        @if ($loop->iteration < $step)<span class="sr-only">(completado)</span>@endif
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
</header>
