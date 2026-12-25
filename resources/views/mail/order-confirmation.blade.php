<x-mail::message>
# {{ $type === 'payment' ? 'Pago recibido' : 'Hemos recibido tu pedido' }}

Hola {{ $order->billingAddress?->first_name }}:

@if ($type === 'payment')
Hemos confirmado la recepción del pago de tu pedido **{{ $order->reference }}**.
@if ($order->status === 'payment-review')
El pedido necesita revisión antes de poder tramitarlo.
@endif
@else
Gracias por tu pedido **{{ $order->reference }}**.
@endif

@foreach ($order->lines as $line)
- {{ $line->quantity }} × {{ $line->description }}@if ($line->option) — {{ $line->option }}@endif: {{ $line->total->formatted() }}
@endforeach

Total: **{{ $order->total->formatted() }}**.

@if ($type === 'order' && data_get($order->meta, 'payment_method') === 'bank-transfer')
El pedido queda pendiente hasta que comprobemos la transferencia.

Titular: {{ data_get($order->meta, 'bank_transfer.account_holder') }}

IBAN: {{ data_get($order->meta, 'bank_transfer.iban') }}

Concepto: {{ $order->reference }}
@elseif ($type === 'order' && data_get($order->meta, 'payment_method') === 'stripe')
Te enviaremos una confirmación cuando Stripe confirme el pago.
@endif

El equipo de Deportes VAED
</x-mail::message>
