@component('layouts.storefront', [
    'title' => 'Devoluciones y desistimiento | VAED',
    'description' => 'Consulta el derecho de desistimiento, las excepciones para productos personalizados y las garantías legales.',
    'canonical' => route('returns.view'),
])
<section class="store-container py-10 sm:py-14">
    <article class="mx-auto max-w-3xl space-y-8 text-sm leading-7">
        <header class="space-y-3">
            <p class="eyebrow text-accent">Información legal</p>
            <h1 class="display-title text-3xl sm:text-5xl">Devoluciones y desistimiento</h1>
            <p class="text-base text-muted">El desistimiento y las devoluciones no eliminan tus derechos legales si un producto tiene defectos o no es conforme.</p>
        </header>

        <x-legal-draft-notice />

        <section class="space-y-3">
            <h2 class="text-lg font-bold">Productos sin personalizar</h2>
            <p>En las compras a distancia de productos no personalizados, la persona consumidora puede ejercer el derecho de desistimiento durante 14 días naturales desde que ella, o la persona que indique, recibe el producto. Para ejercerlo, debe comunicar su decisión de forma inequívoca antes de que venza el plazo y devolver el producto dentro de los 14 días siguientes.</p>
            <p><strong>PENDIENTE:</strong> activar un canal de contacto para comunicar el desistimiento y facilitar la dirección e instrucciones de devolución. También debe confirmarse quién asume los costes directos de devolución e informarlo antes de la compra.</p>
            <p>El reembolso se realizará dentro del plazo legal y podrá retenerse hasta recibir los productos o una prueba de su devolución, según corresponda. <strong>PENDIENTE:</strong> concretar el procedimiento y método de reembolso operativo.</p>
        </section>

        <section class="space-y-3">
            <h2 class="text-lg font-bold">Cómo comunicar el desistimiento</h2>
            <p>Puedes utilizar este modelo y enviarlo al canal de atención cuando esté activo:</p>
            <div class="rounded-xl border border-ink/15 bg-paper p-4">
                <p>A la atención de Jose Alberto Martin Bomba (VAED):</p>
                <p>Por la presente comunico que desisto de mi contrato de compra de los siguientes productos:</p>
                <p>Número de pedido: ____________________</p>
                <p>Recibido el: ____________________</p>
                <p>Nombre y apellidos: ____________________</p>
                <p>Domicilio: ____________________</p>
                <p>Fecha y firma (solo si se presenta en papel): ____________________</p>
                <p>Correo previsto para el envío: hola@vaed.es (pendiente de activación).</p>
            </div>
        </section>

        <section class="space-y-3">
            <h2 class="text-lg font-bold">¿Qué se considera un producto personalizado?</h2>
            <p>Cualquier prenda a la que se haya añadido, a petición del cliente, alguno de estos elementos:</p>
            <ul class="list-disc space-y-1 pl-5">
                <li>Nombre o dorsal del jugador.</li>
                <li>Escudo del equipo o sponsor.</li>
                <li>Marcaje en las mangas.</li>
                <li>Un diseño propio enviado por el cliente.</li>
            </ul>
        </section>

        <section class="space-y-3">
            <h2 class="text-lg font-bold">Productos personalizados</h2>
            <p>El artículo 103.c del Real Decreto Legislativo 1/2007 contempla una excepción al derecho de desistimiento para los bienes confeccionados conforme a las especificaciones de la persona consumidora o claramente personalizados. La excepción se aplica únicamente cuando legalmente corresponda; no elimina los derechos por falta de conformidad, defecto o error imputable a VAED.</p>
        </section>

        <section class="space-y-3">
            <h2 class="text-lg font-bold">Garantía y productos no conformes</h2>
            <p>Se mantienen los derechos legales de garantía. Contacta con VAED si:</p>
            <ul class="list-disc space-y-1 pl-5">
                <li>Llega con un defecto de fabricación o del marcaje.</li>
                <li>El nombre, el dorsal o el diseño no coinciden con lo que indicaste en el pedido.</li>
                <li>Recibes una talla o un color distintos de los que pediste.</li>
            </ul>
            <p>Indica tu número de pedido y adjunta, si es posible, una imagen del producto. El correo de contacto previsto es hola@vaed.es, pendiente de activación.</p>
        </section>

        <p><a class="font-semibold underline" href="https://www.boe.es/buscar/act.php?id=BOE-A-2007-20555" rel="noopener noreferrer" target="_blank">Consultar el texto refundido de la Ley General para la Defensa de los Consumidores y Usuarios en el BOE</a>.</p>
    </article>
</section>
@endcomponent
