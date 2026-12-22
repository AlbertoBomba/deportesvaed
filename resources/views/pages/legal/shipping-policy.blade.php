@component('layouts.storefront', [
    'title' => 'Envíos y entregas | VAED',
    'description' => 'Información sobre las opciones de envío y entrega de pedidos de VAED.',
    'canonical' => route('shipping-policy.view'),
])
    <section class="store-container py-10 sm:py-14">
        <article class="mx-auto max-w-3xl space-y-8 text-sm leading-7">
            <header class="space-y-3">
                <p class="eyebrow text-accent">Información legal</p>
                <h1 class="display-title text-3xl sm:text-5xl">Envíos y entregas</h1>
                <p class="text-base text-muted">Información sobre las opciones disponibles al realizar un pedido.</p>
            </header>

            <x-legal-draft-notice />

            <section class="space-y-3">
                <h2 class="text-lg font-bold">Territorio y opciones</h2>
                <p>La tienda vende en España. Las opciones de envío que puedan atender la dirección indicada y su precio se muestran durante el checkout, antes de confirmar el pedido. Si no aparece una opción para una dirección, no se podrá completar el pedido para ella.</p>
                <p><strong>PENDIENTE:</strong> confirmar las zonas concretas de servicio —incluidas, en su caso, Baleares, Canarias, Ceuta y Melilla— y comprobar que la configuración del checkout las limita correctamente.</p>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-bold">Coste y plazo</h2>
                <p>El coste aplicable se informa antes de finalizar la compra. <strong>PENDIENTE:</strong> publicar el plazo máximo de entrega, desde cuándo se cuenta y cómo se comunica un retraso. No se debe confirmar una fecha de entrega que no aparezca expresamente durante el pedido.</p>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-bold">Incidencias con la entrega</h2>
                <p>Comprueba el estado del paquete al recibirlo y conserva la información del pedido. Si hay pérdida, daño o falta algún producto, contacta con VAED indicando el número de pedido y describiendo la incidencia.</p>
                <p><strong>PENDIENTE:</strong> habilitar el canal de atención hola@vaed.es y fijar el procedimiento y los plazos de gestión de incidencias.</p>
            </section>
        </article>
    </section>
@endcomponent
