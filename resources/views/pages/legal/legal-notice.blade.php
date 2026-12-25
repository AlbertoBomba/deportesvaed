@component('layouts.storefront', [
    'title' => 'Aviso legal | VAED',
    'description' => 'Información sobre el titular y las condiciones de uso del sitio web de VAED.',
    'canonical' => route('legal-notice.view'),
])
    <x-legal-page title="Aviso legal" description="Información del titular del sitio y condiciones generales de uso.">

            <x-legal-draft-notice />

            <section class="space-y-3">
                <h2 class="panel-title">Titular del sitio</h2>
                <dl class="grid gap-2 sm:grid-cols-[10rem_1fr]">
                    <dt class="font-semibold">Titular</dt><dd>Jose Alberto Martin Bomba, trabajador autónomo.</dd>
                    <dt class="font-semibold">NIF</dt><dd>03895533T</dd>
                    <dt class="font-semibold">Domicilio</dt><dd>Miraltajo, 37, 45516 La Puebla de Montalbán (Toledo), España.</dd>
                    <dt class="font-semibold">Marca</dt><dd>VAED</dd>
                    <dt class="font-semibold">Correo electrónico</dt><dd>PENDIENTE: activar hola@vaed.es antes de publicar esta página.</dd>
                    <dt class="font-semibold">Teléfono</dt><dd>PENDIENTE: confirmar si se facilitará un teléfono de atención.</dd>
                </dl>
            </section>

            <section class="space-y-3">
                <h2 class="panel-title">Actividad y uso del sitio</h2>
                <p>VAED ofrece información y venta online de ropa y equipamiento deportivo, incluidos productos personalizados. El usuario se compromete a utilizar el sitio de forma lícita y a no perjudicar su funcionamiento ni los derechos de terceros.</p>
                <p>La información de productos, disponibilidad, personalización, impuestos, gastos de envío y pago aplicables a cada pedido debe revisarse antes de confirmar la compra.</p>
            </section>

            <section class="space-y-3">
                <h2 class="panel-title">Propiedad intelectual y enlaces</h2>
                <p>Los textos, diseños, marcas y demás contenidos del sitio están protegidos por la normativa aplicable. No se autoriza su reproducción o explotación sin permiso de sus titulares, salvo los usos permitidos por ley.</p>
                <p>Los enlaces a sitios de terceros se facilitan únicamente como referencia. VAED no controla sus contenidos ni sus políticas.</p>
            </section>

            <section class="space-y-3">
                <h2 class="panel-title">Normativa</h2>
                <p>Este sitio se rige por la legislación española y de la Unión Europea que resulte aplicable, incluida la Ley 34/2002, de servicios de la sociedad de la información y de comercio electrónico.</p>
                <p><a class="font-semibold underline" href="https://www.boe.es/buscar/act.php?id=BOE-A-2002-13758" rel="noopener noreferrer" target="_blank">Consultar la Ley 34/2002 en el BOE</a>.</p>
            </section>
        </x-legal-page>
@endcomponent
