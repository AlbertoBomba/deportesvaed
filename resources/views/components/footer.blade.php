<footer class="relative overflow-hidden border-t-8 border-accent bg-ink text-white">
    <div class="store-container">
        <div class="grid gap-10 py-12 sm:py-16 md:grid-cols-[1.5fr_1fr_1fr_1.2fr]">
            <div>
                <a href="{{ route('home') }}" wire:navigate aria-label="Volver al inicio">
                    <x-brand.logo /></a>
                <p class="mt-5 max-w-xs text-sm leading-7 text-white/80">Vas a perder, asique pierde con estilo...</p>
            </div>
            <div><p class="text-base font-black uppercase italic">Encuentra tu ritmo</p><a class="mt-5 flex items-center gap-3 text-sm hover:text-orange-300" href="{{ route('search.view') }}" wire:navigate>Todos los productos <x-store-icon class="size-4" /></a><a class="mt-4 block text-sm hover:text-orange-300" href="{{ route('home') }}" wire:navigate>Inicio</a><a class="mt-4 block text-sm hover:text-orange-300" href="{{ route('personalized-returns.view') }}" wire:navigate>Devoluciones de productos personalizados</a></div>
            <div><p class="text-base font-black uppercase italic">Sin complicaciones</p><p class="mt-5 text-sm leading-7 text-white/80">Elige tu equipación.<br>Encuentra tu talla.<br>Sal a darlo todo.</p></div>
            <nav aria-label="Información legal">
                <p class="text-base font-black uppercase italic">Información legal</p>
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
        <p class="overflow-hidden border-b border-white/15 pr-4 text-[clamp(5rem,17vw,20rem)] leading-[0.8] font-black tracking-[-0.06em] whitespace-nowrap text-white/10 uppercase italic" aria-hidden="true">Vaed</p>
        <div class="flex flex-wrap justify-between gap-3 py-6 text-xs text-white/75"><p>&copy; {{ now()->year }} {{ config('app.name') }}.</p><p>Tu próxima meta empieza aquí.</p></div>
    </div>
</footer>
