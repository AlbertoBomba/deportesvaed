@props(['name' => 'arrow'])

<svg {{ $attributes->merge(['class' => 'size-5']) }} xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('bag')
            <path d="M5 8h14l1 13H4L5 8Z M8 8V6a4 4 0 0 1 8 0v2" />
            @break
        @case('search')
            <circle cx="10.5" cy="10.5" r="6.5" /><path d="m16 16 5 5" />
            @break
        @case('close')
            <path d="m6 6 12 12M6 18 18 6" />
            @break
        @case('menu')
            <path d="M4 7h16M4 12h16M4 17h16" />
            @break
        @case('check')
            <path d="m5 12 4 4L19 6" />
            @break
        @case('shield')
            <path d="m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6l8-3Z M8 12l3 3 5-6" />
            @break
        @case('trash')
            <path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7m4-7v7" />
            @break
        @case('card')
            <rect x="2.5" y="5" width="19" height="14" rx="2.5" /><path d="M2.5 10h19M6.5 15h4" />
            @break
        @case('bank')
            <path d="m3 9 9-6 9 6H3ZM5 9v9m4.7-9v9m4.6-9v9M19 9v9M3 21h18" />
            @break
        @case('team')
            <circle cx="12" cy="7.5" r="3.5" /><path d="M5.5 20.5c0-4 2.9-6.5 6.5-6.5s6.5 2.5 6.5 6.5M4.5 12.5a2.5 2.5 0 1 1 1.5-4.5M1.5 18.5c0-1.8.7-3.2 2-4M19.5 12.5a2.5 2.5 0 1 0-1.5-4.5M22.5 18.5c0-1.8-.7-3.2-2-4" />
            @break
        @case('shirt')
            <path d="m8 3-6 3.5 2 5 3-1V21h10V10.5l3 1 2-5L16 3c-.5 1.8-2 2.8-4 2.8S8.5 4.8 8 3Z" />
            @break
        @case('truck')
            <path d="M2.5 6h11v11h-11zM13.5 9.5h4l4 4V17h-8z" /><circle cx="7" cy="18" r="2" /><circle cx="17.5" cy="18" r="2" />
            @break
        @case('filter')
            <path d="M4 7h16M7 12h10M10 17h4" />
            @break
        @case('download')
            <path d="M12 4v11m-5-5 5 5 5-5M4 20h16" />
            @break
        @default
            <path d="M4 12h16m-6-6 6 6-6 6" />
    @endswitch
</svg>
