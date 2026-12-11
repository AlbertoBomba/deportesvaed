@component('layouts.storefront', [
    'title' => 'Devoluciones de productos personalizados | '.config('app.name'),
    'description' => 'Consulta las condiciones de devolución de prendas personalizadas y los casos cubiertos por la garantía.',
    'canonical' => route('personalized-returns.view'),
])
<section class="store-container py-10">
    <article class="mx-auto max-w-2xl space-y-8 text-sm leading-7">
        <header class="space-y-3">
            <h1 class="text-3xl font-extrabold">Devoluciones de productos personalizados</h1>
            <p class="text-base text-muted">Las prendas personalizadas se fabrican solo para ti. Por eso no admiten devolución ni cambio, salvo que tengan un defecto o no coincidan con lo que pediste.</p>
        </header>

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
            <h2 class="text-lg font-bold">¿Por qué no se pueden devolver?</h2>
            <ul class="list-disc space-y-2 pl-5">
                <li><strong>Son piezas únicas.</strong> Cada prenda se marca con los nombres, números, logotipos y tallas que eliges, así que no sirve a otra persona.</li>
                <li><strong>El marcaje no se puede deshacer.</strong> El vinilo y el resto de marcajes se aplican con calor y presión. Quitarlos estropearía la prenda.</li>
                <li><strong>No se pueden volver a vender.</strong> Una vez personalizada, la prenda deja de ser un producto nuevo y no puede volver a la tienda.</li>
                <li><strong>Lo recoge la ley.</strong> El artículo 103.c del Real Decreto Legislativo 1/2007 (Ley General para la Defensa de los Consumidores y Usuarios) excluye el derecho de desistimiento en los bienes confeccionados conforme a las especificaciones del consumidor o claramente personalizados.</li>
            </ul>
        </section>

        <section class="space-y-3">
            <h2 class="text-lg font-bold">¿Qué sí está cubierto?</h2>
            <p>Mantienes todas tus garantías legales. Repondremos o corregiremos la prenda sin coste si:</p>
            <ul class="list-disc space-y-1 pl-5">
                <li>Llega con un defecto de fabricación o del marcaje.</li>
                <li>El nombre, el dorsal o el diseño no coinciden con lo que indicaste en el pedido.</li>
                <li>Recibes una talla o un color distintos de los que pediste.</li>
            </ul>
            <p>Si ocurre, contacta con la tienda lo antes posible e indica tu número de pedido junto con una foto de la prenda.</p>
        </section>

        <section class="space-y-3">
            <h2 class="text-lg font-bold">Antes de confirmar tu pedido</h2>
            <ul class="list-disc space-y-1 pl-5">
                <li>Revisa que los nombres y dorsales estén bien escritos.</li>
                <li>Comprueba la talla de cada prenda.</li>
                <li>Si tienes dudas sobre la talla o el diseño, consúltanos antes de comprar.</li>
            </ul>
            <p class="text-muted">Las prendas sin personalizar mantienen las condiciones de devolución habituales.</p>
        </section>
    </article>
</section>
@endcomponent
