@php($cell = fn (?string $text): string => str_replace('|', '/', (string) $text))
<x-mail::message>
# {{ $paymentReceived ? 'Pago recibido' : match ($quote->status) {
    'quoted' => 'Tu equipo, listo para jugar',
    'requested', 'reviewing' => 'Calentando motores',
    default => $quote->origin === 'manual' ? 'Tu presupuesto' : 'Tu presupuesto de diseño',
} }}

Hola {{ $quote->name }}:

{{ $quote->origin === 'manual' ? 'Presupuesto' : 'Presupuesto de diseño' }} **#{{ $quote->id }}**. Estado: **{{ \App\Models\DesignQuote::STATUSES[$quote->status] }}**.

@if ($paymentReceived)
Hemos recibido todos los pagos del presupuesto por **{{ $quote->formattedTotal() }}**.
@if ($quote->status === 'payment_review')
El presupuesto necesita revisión antes de tramitar el pedido.
@endif
@endif

@if ($quote->status === 'quoted')
<x-mail::panel>
Importe final

## {{ $quote->formattedTotal() }}

IVA y envío incluidos.
</x-mail::panel>

{{ $quote->message }}

@if ($quote->offerHasExpired())
El plazo de 7 días para aceptar este presupuesto ha terminado. Contacta con VAED para solicitar un nuevo enlace.
@else
Puedes pagar por transferencia, con tarjeta o compartir el pago con tu equipo. Tienes **7 días para aceptar el presupuesto**, hasta el **{{ $quote->acceptanceDeadline()->timezone('Europe/Madrid')->format('d/m/Y H:i') }} (hora peninsular)**. Si vence el plazo, tendrás que contactar con VAED para solicitar un nuevo enlace.
@endif
@elseif ($quote->status === 'requested')
Hemos recibido tu solicitud{{ $quote->images ? ' y las imágenes' : '' }}. La revisaremos antes de enviarte un presupuesto. Todavía no has realizado una compra.
@elseif ($quote->status === 'accepted' && $quote->origin === 'design' && in_array($quote->payment_method, [null, 'bank-transfer'], true))
Tu pedido está pendiente de transferencia bancaria. Consulta el enlace para ver la referencia y las instrucciones de pago.
@elseif ($quote->status === 'collecting')
Consulta el enlace privado para ver las opciones de pago.
@endif

## La equipación

@if ($quote->garments)
<x-mail::table>
| Prenda | Unidades |
|:-------|---------:|
@foreach ($quote->garments as $garment)
| **{{ $cell($garment['product_name'] ?? $quote->product_name) }}** — {{ $cell($garment['option'] ?: $garment['sku']) }} | {{ $garment['quantity'] }} |
@endforeach
</x-mail::table>
@else
{{ $quote->product_name }}
@endif

<x-mail::button :url="$quote->customerUrl()">
{{ $quote->status === 'quoted' && ! $quote->offerHasExpired() ? 'Ver y pagar mi presupuesto' : 'Consultar mi presupuesto' }}
</x-mail::button>

Este enlace es privado. No lo compartas: permite consultar y aceptar tu presupuesto.

El equipo de Deportes VAED
</x-mail::message>
