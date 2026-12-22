@component('layouts.storefront', [
    'title' => 'Política de cookies | VAED',
    'description' => 'Información sobre las cookies y tecnologías similares utilizadas por VAED.',
    'canonical' => route('cookie-policy.view'),
])
    <section class="store-container py-10 sm:py-14">
        <article class="mx-auto max-w-3xl space-y-8 text-sm leading-7">
            <header class="space-y-3">
                <p class="eyebrow text-accent">Información legal</p>
                <h1 class="display-title text-3xl sm:text-5xl">Política de cookies</h1>
                <p class="text-base text-muted">Información sobre las cookies necesarias para utilizar la tienda.</p>
            </header>

            <x-legal-draft-notice />

            <section class="space-y-3">
                <h2 class="text-lg font-bold">Qué son las cookies</h2>
                <p>Son pequeños archivos o tecnologías similares que el navegador almacena para permitir funciones del sitio, recordar una sesión o recoger información sobre el uso de una página.</p>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-bold">Uso actual conocido</h2>
                <p>La aplicación necesita cookies técnicas de sesión y seguridad para mantener la cesta y permitir el proceso de compra. En el código revisado no se han identificado herramientas propias de analítica o publicidad. El nombre exacto, proveedor y caducidad de cada cookie deben verificarse en el sitio publicado antes de cerrar esta política.</p>
                <p>La integración de Stripe no está activa en el checkout actual. Antes de habilitarla habrá que revisar las cookies y tecnologías que pueda cargar y actualizar esta información y el mecanismo de consentimiento que corresponda.</p>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-bold">Control de cookies</h2>
                <p>Las cookies estrictamente necesarias para prestar un servicio expresamente solicitado no requieren consentimiento, pero deben informarse. Cualquier cookie no necesaria deberá bloquearse hasta obtener el consentimiento válido y permitir retirarlo con facilidad. El navegador también permite bloquear o borrar cookies, aunque algunas funciones de la tienda podrían dejar de funcionar.</p>
                <p><strong>PENDIENTE:</strong> completar antes de publicar el inventario real de cookies (nombre, entidad que la instala, finalidad, duración y transferencias), y configurar una plataforma de consentimiento si se incorporan cookies no necesarias.</p>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-bold">Más información</h2>
                <p>Consulta la <a class="font-semibold underline" href="{{ route('privacy-policy.view') }}" wire:navigate>Política de privacidad</a> para conocer el tratamiento de datos personales.</p>
                <p><a class="font-semibold underline" href="https://www.aepd.es/" rel="noopener noreferrer" target="_blank">Información de la Agencia Española de Protección de Datos</a>.</p>
            </section>
        </article>
    </section>
@endcomponent
