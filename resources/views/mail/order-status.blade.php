<x-mail::message>
# Actualización de tu pedido

<x-mail::panel>
Pedido {{ $order->reference }}

## {{ $statusLabel }}
</x-mail::panel>

@if ($message)
{{ $message }}
@endif

El equipo de Deportes VAED
</x-mail::message>
