<x-mail::message>
# Presupuesto aceptado

Hola {{ $quote->name }}:

Hemos registrado tu aceptación del presupuesto **#{{ $quote->id }}**, por **{{ $quote->formattedTotal() }}**, con IVA y envío incluidos.

Adjuntamos el presupuesto en PDF con los productos y las condiciones acordadas. Este documento no es una factura ni un justificante de pago.

@if ($quote->payment_method === 'bank-transfer')
Tu pedido queda pendiente de transferencia bancaria. Consulta el enlace privado para ver los datos bancarios y la referencia.
@elseif ($quote->payment_method === 'shared')
El pedido se tramitará cuando se confirmen los pagos, según las condiciones del presupuesto y del pago compartido. Puedes consultar y compartir el enlace del equipo desde tu página privada.
@else
La aceptación del presupuesto no acredita el pago. Consulta el estado del pago con tarjeta desde tu página privada.
@endif

<x-mail::button :url="$quote->customerUrl()">
Consultar mi presupuesto
</x-mail::button>

Este enlace es privado. No lo compartas.

El equipo de Deportes VAED
</x-mail::message>
