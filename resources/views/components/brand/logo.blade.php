<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5']) }}>
    <img src="{{ asset('images/logo/logo_vaed.png') }}" alt="{{ config('app.name') }} logo" class="h-8 w-auto shrink-0" />
  
    <span class="flex flex-col">
        <span class="text-xl font-black uppercase leading-none tracking-[-0.06em]">{{ config('app.name') }}</span>
        <span class="mt-1 text-[10px] font-bold uppercase leading-none tracking-[0.08em]">El deporte amateur primero</span>
    </span>
</span>
