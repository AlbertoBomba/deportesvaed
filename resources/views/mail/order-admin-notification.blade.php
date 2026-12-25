@php($cell = fn (?string $text): string => str_replace('|', '/', (string) $text))
<x-mail::message>
# Nuevo pedido web: {{ $order->reference }}

<x-mail::panel>
Total del pedido

## {{ $order->total->formatted() }}

**Método:** {{ $paymentMethod }}

**Estado:** {{ $paymentStatus }}

**Fecha:** {{ ($order->placed_at ?? $order->created_at)?->format('d/m/Y H:i') }}
</x-mail::panel>

## Cliente

- Nombre: {{ trim(($order->billingAddress?->first_name ?? '').' '.($order->billingAddress?->last_name ?? '')) ?: 'No indicado' }}
- Correo: {{ $order->billingAddress?->contact_email ?: $order->shippingAddress?->contact_email ?: 'No indicado' }}
- Teléfono: {{ $order->billingAddress?->contact_phone ?: $order->shippingAddress?->contact_phone ?: 'No indicado' }}

## Destino de envío

@if ($order->shippingAddress)
{{ $order->shippingAddress->first_name }} {{ $order->shippingAddress->last_name }}

{{ $order->shippingAddress->line_one }}
@if ($order->shippingAddress->line_two)
{{ $order->shippingAddress->line_two }}
@endif
@if ($order->shippingAddress->line_three)
{{ $order->shippingAddress->line_three }}
@endif
{{ $order->shippingAddress->postcode }} {{ $order->shippingAddress->city }}
@if ($order->shippingAddress->state)
{{ $order->shippingAddress->state }}
@endif
{{ $order->shippingAddress->country?->name ?: 'País no indicado' }}
@else
Pedido sin dirección de envío. Dirección de facturación: {{ $destination?->line_one }}, {{ $destination?->postcode }} {{ $destination?->city }}, {{ $destination?->country?->name }}
@endif

## Productos

<x-mail::table>
| Prenda | Importe |
|:-------|--------:|
@foreach ($order->lines as $line)
| **{{ $line->quantity }} × {{ $cell($line->description) }}** (SKU: {{ $cell($line->identifier ?: 'No indicado') }})@if ($line->option) — {{ $cell($line->option) }}@endif | {{ $line->total->formatted() }} |
@endforeach
</x-mail::table>

Deportes VAED
</x-mail::message>
