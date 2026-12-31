@component('layouts.storefront', [
    'title' => 'Política de privacidad | VAED',
    'description' => 'Información sobre el tratamiento de datos personales en VAED.',
    'canonical' => route('privacy-policy.view'),
])
    <x-legal-page title="Política de privacidad" description="Qué datos personales se utilizan y para qué.">

            <x-legal-draft-notice />

            <section class="space-y-3">
                <h2 class="panel-title">Responsable del tratamiento</h2>
                <p>Jose Alberto Martin Bomba, trabajador autónomo, titular de la marca VAED. Domicilio: Miraltajo, 37, 45516 La Puebla de Montalbán (Toledo), España.</p>
                <p>Contacto para privacidad: <strong>PENDIENTE: activar hola@vaed.es</strong>.</p>
            </section>

            <section class="space-y-3">
                <h2 class="panel-title">Datos, finalidades y base jurídica</h2>
                <ul class="list-disc space-y-2 pl-5">
                    <li><strong>Pedidos:</strong> nombre, apellidos, dirección de envío y facturación, correo electrónico y, si se facilita, teléfono; para tramitar el pedido, cobrarlo, entregarlo y atender incidencias. Base: ejecución del contrato y obligaciones legales.</li>
                    <li><strong>Presupuestos personalizados:</strong> nombre, teléfono, correo, descripción del encargo, tallas, unidades e imágenes que se envíen; para preparar y gestionar el presupuesto solicitado. Base: medidas precontractuales solicitadas por la persona interesada.</li>
                    <li><strong>Atención y obligaciones contables/fiscales:</strong> los datos necesarios para responder consultas y cumplir las obligaciones legales aplicables. Base: relación contractual, medidas precontractuales u obligación legal, según el caso.</li>
                    <li><strong>Formulario de contacto:</strong> nombre, correo electrónico y mensaje para responder a la consulta. Los mensajes se remiten a gestion@vaed.es.</li>
                    <li><strong>Newsletter:</strong> solo si marcas voluntariamente su casilla, guardamos tu nombre, correo y fecha de consentimiento para gestionar la suscripción a novedades y comunicaciones comerciales. Base: consentimiento, independiente del envío de una consulta. Puedes retirarlo en cualquier momento escribiendo a gestion@vaed.es. La suscripción se mantiene mientras no solicites la baja.</li>
                    <li><strong>Cookies técnicas:</strong> los datos técnicos estrictamente necesarios para mantener la sesión, la seguridad y el funcionamiento de la cesta y el proceso de compra.</li>
                </ul>
                <p>No se deben enviar datos especialmente protegidos ni imágenes de terceros sin autorización.</p>
                <p>Los vídeos externos de los casos de éxito no se cargan hasta que pulsas «Cargar vídeo». Al hacerlo se establece conexión con YouTube o Vimeo, que aplican sus propias políticas de privacidad y cookies.</p>
            </section>

            <section class="space-y-3">
                <h2 class="panel-title">Destinatarios y proveedores</h2>
                <p>Los datos se comunicarán únicamente cuando sea necesario para gestionar el pedido o cumplir la ley, por ejemplo a entidades bancarias, transportistas y proveedores tecnológicos y de correo electrónico debidamente contratados. <strong>PENDIENTE:</strong> identificar los proveedores reales de alojamiento, correo, logística y sus ubicaciones antes de publicar.</p>
                <p>El checkout disponible actualmente utiliza transferencia bancaria. Stripe todavía no está integrado; esta política debe revisarse antes de activar pagos con Stripe e informar de sus tratamientos y, si corresponde, transferencias internacionales.</p>
            </section>

            <section class="space-y-3">
                <h2 class="panel-title">Conservación</h2>
                <p>Los datos se conservarán durante el tiempo necesario para gestionar la consulta, el presupuesto o el pedido y, después, durante los plazos legales de conservación y prescripción que correspondan. <strong>PENDIENTE:</strong> fijar y documentar los plazos concretos para pedidos, presupuestos, imágenes y registros técnicos.</p>
            </section>

            <section class="space-y-3">
                <h2 class="panel-title">Derechos</h2>
                <p>Puedes solicitar acceso, rectificación, supresión, oposición, limitación del tratamiento y portabilidad, cuando proceda, y retirar un consentimiento sin efectos retroactivos. Para ejercerlos, escribe al correo de privacidad indicado cuando esté operativo y acredita tu identidad. También puedes reclamar ante la <a class="font-semibold underline" href="https://www.aepd.es/" rel="noopener noreferrer" target="_blank">Agencia Española de Protección de Datos</a>.</p>
            </section>

            <section class="space-y-3">
                <h2 class="panel-title">Normativa</h2>
                <p>El tratamiento se somete al Reglamento (UE) 2016/679 (RGPD) y a la Ley Orgánica 3/2018 (LOPDGDD). La lista de proveedores, plazos y mecanismos de contacto debe completarse con la operativa real de la tienda antes de publicar.</p>
                <p><a class="font-semibold underline" href="https://eur-lex.europa.eu/eli/reg/2016/679/oj" rel="noopener noreferrer" target="_blank">Consultar el RGPD en EUR-Lex</a> · <a class="font-semibold underline" href="https://www.boe.es/buscar/act.php?id=BOE-A-2018-16673" rel="noopener noreferrer" target="_blank">Consultar la LOPDGDD en el BOE</a>.</p>
            </section>
        </x-legal-page>
@endcomponent
