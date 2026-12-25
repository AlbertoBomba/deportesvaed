<x-mail::message>
# {{ $quote->origin === 'manual' ? 'Presupuesto' : 'Presupuesto de diseño' }} #{{ $quote->id }}

Hola {{ $quote->name }}:

Estado: **{{ \App\Models\DesignQuote::STATUSES[$quote->status] }}**.

@if ($paymentReceived)
Hemos recibido todos los pagos del presupuesto por **{{ $quote->formattedTotal() }}**.
@if ($quote->status === 'payment_review')
El presupuesto necesita revisión antes de tramitar el pedido.
@endif
@endif

Producto: {{ $quote->product_name }}.

@foreach ($quote->garments as $garment)
- {{ $garment['quantity'] }} × @if ($quote->origin === 'manual'){{ $garment['product_name'] }} @endif{{ $garment['option'] ?: $garment['sku'] }}
@endforeach

@if ($quote->status === 'quoted')
Importe final: **{{ $quote->formattedTotal() }}**, IVA y envío incluidos.

{{ $quote->message }}
@elseif ($quote->status === 'requested')
Hemos recibido tu solicitud y las imágenes. La revisaremos antes de enviarte un presupuesto. Todavía no has realizado una compra.
@elseif ($quote->status === 'accepted' && $quote->origin === 'design')
Tu pedido está pendiente de transferencia bancaria. Consulta el enlace para ver la referencia y las instrucciones de pago.
@elseif ($quote->origin === 'manual' && $quote->status === 'collecting')
Consulta el enlace privado para ver las opciones de pago.
@endif

<x-mail::button :url="$quote->customerUrl()">
Consultar mi presupuesto
</x-mail::button>

Este enlace es privado. No lo compartas: permite consultar y aceptar tu presupuesto.

El equipo de Deportes VAED
</x-mail::message>
