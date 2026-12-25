@props(['number', 'active' => false])

<span {{ $attributes->class(['relative flex size-12 shrink-0 items-center justify-center', 'text-accent' => $active, 'text-ink/60' => ! $active]) }} aria-hidden="true">
    <x-store-icon name="shirt" class="absolute inset-0 size-12 fill-current" />
    <span class="relative text-sm font-black text-white">{{ $number }}</span>
</span>
