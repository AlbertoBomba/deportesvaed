<x-mail::message>
@if (in_array($kind, ['payment-payer', 'payment-organizer'], true))
# Pago recibido

@if ($kind === 'payment-payer')
Hola {{ $participant }}, hemos registrado tu pago para el presupuesto #{{ $quote->id }}.
@else
Hemos registrado el pago de **{{ $participant }}** para el presupuesto #{{ $quote->id }}.
@endif

<x-mail::panel>
Importe de la participación

## {{ number_format($amount / 100, 2, ',', '.') }} €
</x-mail::panel>

@if ($shares)
## Estado de las participaciones

@foreach ($shares as $share)
- {{ $share->participant }}: {{ $share->paid_at ? 'pagado' : 'pendiente' }}
@endforeach
@endif

@if ($quote->status === 'payment_review')
Los pagos requieren revisión por VAED antes de tramitar el pedido.
@elseif ($quote->order)
El pedido {{ $quote->order->reference }} está registrado.
@elseif ($quote->payment_deadline?->isPast())
El plazo ha terminado. VAED revisará los pagos antes de tramitar el pedido.
@else
El pedido se tramitará cuando se confirmen todos los pagos. Si vence el plazo antes, VAED revisará los pagos y lo gestionará manualmente.
@endif
@elseif ($kind === 'admin')
# Pago compartido: intervención necesaria

Ha terminado el plazo del presupuesto #{{ $quote->id }} sin que se hayan confirmado todos los pagos. Revisa los pagos y genera el pedido manualmente, ajustando las prendas y el importe con el organizador.

@foreach ($shares as $share)
- {{ $share->participant }}: {{ $share->paid_at ? 'pagado' : 'pendiente' }} — {{ number_format($share->amount / 100, 2, ',', '.') }} €@if ($share->paid_at && ! $share->payer_email) — correo del pagador no disponible; contactar manualmente @endif
@endforeach

**Productos del presupuesto original** (no son aún el pedido definitivo):

@foreach ($quote->garments as $garment)
- {{ $garment['product_name'] ?? $quote->product_name }} · {{ $garment['option'] ?: $garment['sku'] }} · {{ $garment['quantity'] }} uds.
@endforeach

Consulta el detalle y los intentos pendientes en el panel de Lunar antes de tramitar el pedido.
@elseif ($kind === 'deadline')
# Tu pago está registrado

Hola {{ $participant }}, hemos registrado tu pago de {{ number_format($amount / 100, 2, ',', '.') }} € para el presupuesto #{{ $quote->id }}.

El plazo ha terminado sin que se hayan confirmado todos los pagos a tiempo. VAED revisará los pagos y gestionará el pedido manualmente. Confirmaremos las prendas y el importe final con la persona que organizó el pedido.
@elseif ($kind === 'completed')
# ¡El equipo está listo!

Hola {{ $participant }}, se han confirmado todos los pagos del presupuesto #{{ $quote->id }} y el pedido {{ $quote->order?->reference }} se ha generado.

Tu pago registrado: {{ number_format($amount / 100, 2, ',', '.') }} €.
@else
# Tu pedido está en marcha

Hola {{ $participant }}, VAED ha gestionado el pedido {{ $quote->order?->reference }} del presupuesto #{{ $quote->id }} tras la revisión manual.

Tu pago registrado: {{ number_format($amount / 100, 2, ',', '.') }} €.
@endif

El equipo de Deportes VAED
</x-mail::message>
