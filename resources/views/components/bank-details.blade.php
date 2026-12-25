@props(['iban', 'holder', 'amount', 'concept'])

<dl {{ $attributes->class('grid gap-px overflow-hidden rounded-2xl bg-white/20 text-white sm:grid-cols-2 [&>div]:bg-ink [&>div]:p-5') }}>
    <div class="sm:col-span-2"><dt class="eyebrow text-white/75">IBAN</dt><dd class="mt-1 text-lg font-black break-all tabular-nums sm:text-2xl">{{ $iban }}</dd></div>
    <div class="sm:col-span-2"><dt class="eyebrow text-white/75">Titular</dt><dd class="mt-1 font-bold">{{ $holder }}</dd></div>
    <div><dt class="eyebrow text-white/75">Importe</dt><dd class="mt-1 text-lg font-black tabular-nums">{{ $amount }}</dd></div>
    <div><dt class="eyebrow text-white/75">Concepto</dt><dd class="mt-1 text-lg font-black break-all">{{ $concept }}</dd></div>
</dl>
