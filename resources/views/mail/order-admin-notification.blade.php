<x-mail::message>
# Nuevo pedido web: {{ $order->reference }}

**Fecha:** {{ ($order->placed_at ?? $order->created_at)?->format('d/m/Y H:i') }}

## Pago

- Método: {{ $paymentMethod }}
- Estado: {{ $paymentStatus }}
- Total: **{{ $order->total->formatted() }}**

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

@foreach ($order->lines as $line)
- {{ $line->quantity }} × {{ $line->description }}@if ($line->option) — {{ $line->option }}@endif
  - SKU: {{ $line->identifier ?: 'No indicado' }}
  - Importe: {{ $line->total->formatted() }}
@endforeach

{{ config('app.name') }}
</x-mail::message>
