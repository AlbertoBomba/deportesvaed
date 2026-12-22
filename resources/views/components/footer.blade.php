<footer class="bg-black text-white">
    <div class="store-container">
        <div class="grid gap-10 py-12 sm:py-16 md:grid-cols-[1.5fr_1fr_1fr_1.2fr]">
            <div>
                <a href="{{ route('home') }}" wire:navigate aria-label="Volver al inicio">
                    <x-brand.logo /></a>
                <p class="mt-5 max-w-xs text-sm leading-7 text-white/60">Vas a perder, asique pierde con estilo...</p>
            </div>
            <div><p class="eyebrow text-white/50">Encuentra tu ritmo</p><a class="mt-5 flex items-center gap-3 text-sm hover:text-orange-300" href="{{ route('search.view') }}" wire:navigate>Todos los productos <x-store-icon class="size-4" /></a><a class="mt-4 block text-sm hover:text-orange-300" href="{{ route('home') }}" wire:navigate>Inicio</a><a class="mt-4 block text-sm hover:text-orange-300" href="{{ route('personalized-returns.view') }}" wire:navigate>Devoluciones de productos personalizados</a></div>
            <div><p class="eyebrow text-white/50">Sin complicaciones</p><p class="mt-5 text-sm leading-7 text-white/70">Elige tu equipación.<br>Encuentra tu talla.<br>Sal a darlo todo.</p></div>
            <nav aria-label="Información legal">
                <p class="eyebrow text-white/50">Información legal</p>
                <ul class="mt-5 space-y-4 text-sm">
                    <li><a class="hover:text-orange-300" href="{{ route('legal-notice.view') }}" wire:navigate>Aviso legal</a></li>
                    <li><a class="hover:text-orange-300" href="{{ route('privacy-policy.view') }}" wire:navigate>Política de privacidad</a></li>
                    <li><a class="hover:text-orange-300" href="{{ route('cookie-policy.view') }}" wire:navigate>Política de cookies</a></li>
                    <li><a class="hover:text-orange-300" href="{{ route('purchase-terms.view') }}" wire:navigate>Condiciones de compra</a></li>
                    <li><a class="hover:text-orange-300" href="{{ route('shipping-policy.view') }}" wire:navigate>Envíos y entregas</a></li>
                    <li><a class="hover:text-orange-300" href="{{ route('returns.view') }}" wire:navigate>Devoluciones y desistimiento</a></li>
                </ul>
            </nav>
        </div>
        <p class="overflow-hidden border-b border-white/15 pb-6 text-[clamp(3rem,12vw,11rem)] font-black uppercase leading-none tracking-[-0.06em] text-white/10" aria-hidden="true">@auth()

        @endauth </p>
        <div class="flex flex-wrap justify-between gap-3 py-6 text-[11px] text-white/50"><p>&copy; {{ now()->year }} {{ config('app.name') }}.</p><p>Tu próxima meta empieza aquí.</p></div>
    </div>
</footer>
