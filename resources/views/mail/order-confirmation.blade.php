@php($cell = fn (?string $text): string => str_replace('|', '/', (string) $text))
<x-mail::message>
# {{ $type === 'payment' ? 'Pago recibido' : 'Hemos recibido tu pedido' }}

Hola {{ $order->billingAddress?->first_name }}:

@if ($type === 'payment')
Hemos confirmado la recepción del pago de tu pedido **{{ $order->reference }}**.
@if ($order->status === 'payment-review')
El pedido necesita revisión antes de poder tramitarlo.
@endif
@elseif (data_get($order->meta, 'payment_method') === 'bank-transfer')
Gracias por tu pedido **{{ $order->reference }}**. Está confirmado y queda pendiente hasta que comprobemos la transferencia.
@else
Gracias por tu pedido **{{ $order->reference }}**.
@endif

@if ($type === 'order' && data_get($order->meta, 'payment_method') === 'stripe' && $order->status === 'awaiting-payment')
Te enviaremos una confirmación cuando Stripe confirme el pago.
@endif

<x-mail::panel>
Total del pedido

## {{ $order->total->formatted() }}

@if ($type === 'order' && data_get($order->meta, 'payment_method') === 'bank-transfer')
**IBAN:** {{ data_get($order->meta, 'bank_transfer.iban') }}

**Titular:** {{ data_get($order->meta, 'bank_transfer.account_holder') }}

**Concepto:** {{ $order->reference }}
@else
**Referencia:** {{ $order->reference }}
@endif
</x-mail::panel>

@if ($order->lines->isNotEmpty())
## La equipación

<x-mail::table>
| Prenda | Importe |
|:-------|--------:|
@foreach ($order->lines as $line)
| **{{ $line->quantity }} × {{ $cell($line->description) }}**@if ($line->option) — {{ $cell($line->option) }}@endif | {{ $line->total->formatted() }} |
@endforeach
</x-mail::table>
@endif

El equipo de Deportes VAED
</x-mail::message>
