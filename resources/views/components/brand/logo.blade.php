<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5']) }}>
    <img src="{{ asset('images/logo/logo_vaed.png') }}" alt="{{ config('app.name') }} logo" class="h-8 w-auto shrink-0 in-[footer]:brightness-0 in-[footer]:invert" />

    <span class="flex flex-col">
        <span class="text-2xl font-black uppercase italic leading-none tracking-[-0.06em]">Vaed</span>
        <span class="mt-1 text-[9px] font-bold uppercase leading-none tracking-[0.06em] sm:text-[10px]">El deporte amateur primero</span>
    </span>
</span>
