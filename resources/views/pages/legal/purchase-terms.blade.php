@component('layouts.storefront', [
    'title' => 'Condiciones de compra | VAED',
    'description' => 'Condiciones generales de compra de ropa y equipamiento deportivo en VAED.',
    'canonical' => route('purchase-terms.view'),
])
    <section class="store-container py-10 sm:py-14">
        <article class="mx-auto max-w-3xl space-y-8 text-sm leading-7">
            <header class="space-y-3">
                <p class="eyebrow text-accent">Información legal</p>
                <h1 class="display-title text-3xl sm:text-5xl">Condiciones de compra</h1>
                <p class="text-base text-muted">Condiciones aplicables a los pedidos realizados en VAED.</p>
            </header>

            <x-legal-draft-notice />

            <section class="space-y-3">
                <h2 class="text-lg font-bold">Vendedor y territorio</h2>
                <p>La tienda online VAED es titularidad de Jose Alberto Martin Bomba, trabajador autónomo. La venta se dirige a España. Los datos completos del vendedor están en el <a class="font-semibold underline" href="{{ route('legal-notice.view') }}" wire:navigate>Aviso legal</a>.</p>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-bold">Productos, precios y pedido</h2>
                <p>La ficha de cada producto describe sus características y opciones disponibles. Los productos personalizados pueden incorporar un recargo que se muestra antes de confirmar el pedido. En el checkout se desglosan el producto, el envío y los impuestos aplicables, y se muestra el total antes de finalizar.</p>
                <p>El pedido se tramita al seleccionar los productos, completar los datos de envío y facturación, elegir un método de envío y confirmar la compra. Revisa tallas, nombres, dorsales y demás personalizaciones antes de confirmar.</p>
                <p><strong>PENDIENTE:</strong> verificar que todos los precios publicados incluyen correctamente los impuestos aplicables y que el resumen final aparece antes de confirmar el pedido en producción.</p>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-bold">Pago</h2>
                <p>El método habilitado actualmente es la transferencia bancaria. El pedido queda pendiente hasta que VAED recibe y comprueba el pago. No se realiza un cargo con tarjeta en el checkout actual.</p>
                <p>Stripe se prevé para una futura integración, pero todavía no está disponible. Estas condiciones deberán actualizarse antes de ofrecer pagos con tarjeta o cualquier método nuevo.</p>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-bold">Envíos, desistimiento y garantía</h2>
                <p>Los métodos y costes de envío disponibles se muestran durante el checkout. Consulta la <a class="font-semibold underline" href="{{ route('shipping-policy.view') }}" wire:navigate>Política de envíos</a> y la página de <a class="font-semibold underline" href="{{ route('returns.view') }}" wire:navigate>Devoluciones y desistimiento</a>.</p>
                <p>La excepción al derecho de desistimiento para productos confeccionados conforme a especificaciones del consumidor o claramente personalizados no elimina los derechos legales por falta de conformidad o defecto.</p>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-bold">Atención y reclamaciones</h2>
                <p>El correo hola@vaed.es está previsto como canal de atención, pero aún no está operativo. <strong>PENDIENTE:</strong> activarlo y completar el procedimiento de incidencias y reclamaciones antes de publicar estas condiciones.</p>
            </section>
        </article>
    </section>
@endcomponent
