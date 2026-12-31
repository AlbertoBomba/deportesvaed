@component('layouts.storefront', [
    'title' => 'Condiciones de compra | VAED',
    'description' => 'Condiciones generales de compra de ropa y equipamiento deportivo en VAED.',
    'canonical' => route('purchase-terms.view'),
])
    <x-legal-page title="Condiciones de compra" description="Condiciones aplicables a los pedidos realizados en VAED.">

            <x-legal-draft-notice />

            <section class="space-y-3">
                <h2 class="panel-title">Vendedor y territorio</h2>
                <p>La tienda online VAED es titularidad de Jose Alberto Martin Bomba, trabajador autónomo. La venta se dirige a España. Los datos completos del vendedor están en el <a class="font-semibold underline" href="{{ route('legal-notice.view') }}" wire:navigate>Aviso legal</a>.</p>
            </section>

            <section class="space-y-3">
                <h2 class="panel-title">Productos, precios y pedido</h2>
                <p>La ficha de cada producto describe sus características y opciones disponibles. Los productos personalizados pueden incorporar un recargo que se muestra antes de confirmar el pedido. En el checkout se desglosan el producto, el envío y los impuestos aplicables, y se muestra el total antes de finalizar.</p>
                <p>El pedido se tramita al seleccionar los productos, completar los datos de envío y facturación, elegir un método de envío y confirmar la compra. Revisa tallas, nombres, dorsales y demás personalizaciones antes de confirmar.</p>
                <p>Los presupuestos enviados por VAED pueden aceptarse durante 7 días desde el envío de la oferta, aunque los productos no tengan existencias, conforme a las condiciones de disponibilidad, plazos y cambios indicadas en cada presupuesto. Vencido ese plazo sin aceptar, se debe contactar con VAED para solicitar un nuevo enlace. Esta posibilidad de comprar sin existencias no se aplica a la compra directa del catálogo. El presupuesto se puede descargar en PDF desde el enlace privado antes de aceptarlo; al aceptarlo, se envía una copia por correo. El presupuesto no es una factura ni un justificante de pago.</p>
                <p><strong>PENDIENTE:</strong> verificar que todos los precios publicados incluyen correctamente los impuestos aplicables y que el resumen final aparece antes de confirmar el pedido en producción.</p>
            </section>

            <section class="space-y-3">
                <h2 class="panel-title">Pago</h2>
                <p>Los métodos disponibles se muestran antes de confirmar el pedido o presupuesto. La transferencia queda pendiente hasta que VAED recibe y comprueba el pago. Los pagos con tarjeta disponibles se procesan mediante Stripe.</p>
                <p>En los presupuestos con pago compartido, el importe total se reparte a partes iguales entre las personas indicadas por el organizador, con el ajuste de céntimos necesario. Cada participante paga con tarjeta y facilita un correo para recibir su resguardo. Se debe iniciar el pago al menos 31 minutos antes del fin del plazo indicado.</p>
                <p>Si todos los pagos se confirman dentro del plazo, se genera el pedido. Si no se confirman todos, VAED revisará los pagos recibidos y gestionará manualmente las prendas correspondientes a quienes hayan pagado, confirmando con el organizador los productos y el importe final. Quienes no paguen dentro del plazo no se incluirán. Hasta la tramitación del pedido no se reservan existencias.</p>
                <p>Las condiciones de cancelación, devoluciones y garantía aplicables respetan los derechos legales de las personas consumidoras. Consulta la página de <a class="font-semibold underline" href="{{ route('returns.view') }}" wire:navigate>devoluciones y desistimiento</a>.</p>
            </section>

            <section class="space-y-3">
                <h2 class="panel-title">Envíos, desistimiento y garantía</h2>
                <p>Los métodos y costes de envío disponibles se muestran durante el checkout. Consulta la <a class="font-semibold underline" href="{{ route('shipping-policy.view') }}" wire:navigate>Política de envíos</a> y la página de <a class="font-semibold underline" href="{{ route('returns.view') }}" wire:navigate>Devoluciones y desistimiento</a>.</p>
                <p>La excepción al derecho de desistimiento para productos confeccionados conforme a especificaciones del consumidor o claramente personalizados no elimina los derechos legales por falta de conformidad o defecto.</p>
            </section>

            <section class="space-y-3">
                <h2 class="panel-title">Atención y reclamaciones</h2>
                <p>El correo hola@vaed.es está previsto como canal de atención, pero aún no está operativo. <strong>PENDIENTE:</strong> activarlo y completar el procedimiento de incidencias y reclamaciones antes de publicar estas condiciones.</p>
            </section>
        </x-legal-page>
@endcomponent
