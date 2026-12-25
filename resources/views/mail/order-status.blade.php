<x-mail::message>
# Actualización de tu pedido

El estado de tu pedido **{{ $order->reference }}** es: **{{ $statusLabel }}**.

@if ($message)
{{ $message }}
@endif

El equipo de Deportes VAED
</x-mail::message>
