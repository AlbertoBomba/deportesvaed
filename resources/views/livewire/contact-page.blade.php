<div>
    <x-page-hero eyebrow="Hablemos de tu equipo" title="Contacto">
        <x-slot:description><p>Cuéntanos qué necesitas y prepararemos contigo el siguiente paso.</p></x-slot:description>
    </x-page-hero>
    <section class="store-container grid gap-10 py-12 lg:grid-cols-2">
        <div class="space-y-5">
            <h2 class="display-title text-4xl">Somos personas. Hablemos.</h2>
            <p class="leading-8 text-muted">Desde La Puebla de Montalbán, Toledo, atendemos a clubes, escuelas y equipos. Pregúntanos por equipaciones, personalización o el material que necesitas.</p>
            <a class="inline-flex min-h-11 items-center font-bold text-accent underline" href="mailto:{{ config('services.contact_email') }}">{{ config('services.contact_email') }}</a>
        </div>
        <form wire:submit="submit" class="space-y-5 rounded-2xl border border-ink/10 bg-white p-6 sm:p-8">
            @if ($sent)<p class="rounded-xl bg-green-50 p-4 text-green-900" role="status">Tu mensaje se ha enviado correctamente. Gracias por contactar con VAED.</p>@endif
            @error('contact')<p class="rounded-xl bg-red-50 p-4 text-red-800" role="alert">{{ $message }}</p>@enderror
            <div>
                <label for="contact-name" class="block text-sm font-bold">Nombre</label>
                <input id="contact-name" type="text" autocomplete="name" required maxlength="255" wire:model="name" class="mt-2 h-12 w-full rounded-xl border border-ink/20 px-4" />
                @error('name')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="contact-email" class="block text-sm font-bold">Correo electrónico</label>
                <input id="contact-email" type="email" autocomplete="email" required maxlength="255" wire:model="email" class="mt-2 h-12 w-full rounded-xl border border-ink/20 px-4" />
                @error('email')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="contact-message" class="block text-sm font-bold">Mensaje</label>
                <textarea id="contact-message" rows="6" required minlength="10" maxlength="10000" wire:model="message" class="mt-2 w-full rounded-xl border border-ink/20 p-4"></textarea>
                @error('message')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="hidden" aria-hidden="true"><label for="contact-website">Sitio web</label><input id="contact-website" type="text" tabindex="-1" autocomplete="off" wire:model="website" /></div>
            <label class="flex items-start gap-3 text-sm leading-6">
                <input type="checkbox" required wire:model="privacyAccepted" class="mt-1 size-4 shrink-0" />
                <span>He leído y acepto la <a href="{{ route('privacy-policy.view') }}" class="font-bold underline" target="_blank" rel="noopener">política de privacidad</a> para gestionar mi consulta.</span>
            </label>
            @error('privacyAccepted')<p class="text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            <label class="flex items-start gap-3 text-sm leading-6">
                <input type="checkbox" wire:model="newsletter" class="mt-1 size-4 shrink-0" />
                <span>Quiero recibir novedades y comunicaciones comerciales de VAED por correo electrónico. Es opcional y puedo darme de baja escribiendo al correo de contacto.</span>
            </label>
            <p class="text-xs leading-5 text-muted">Usaremos tus datos para responder a esta consulta. Solo guardaremos tu suscripción a novedades si marcas la casilla correspondiente.</p>
            <button type="submit" class="button-primary w-full" wire:loading.attr="disabled" wire:target="submit"><span wire:loading.remove wire:target="submit">Enviar mensaje</span><span wire:loading wire:target="submit">Enviando…</span></button>
        </form>
    </section>
</div>
