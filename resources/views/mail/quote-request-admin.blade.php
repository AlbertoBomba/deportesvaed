<x-mail::message>
# Nueva solicitud de presupuesto #{{ $quote->id }}

- Cliente: {{ $quote->name }}
- Correo: {{ $quote->email }}
@if ($quote->phone)
- Teléfono: {{ $quote->phone }}
@endif
- Producto: {{ $quote->product_name }}
- Unidades: {{ collect($quote->garments)->sum('quantity') }}

{{ $quote->description }}

@foreach ($quote->garments as $garment)
**{{ $garment['quantity'] }} × {{ $garment['product_name'] ?? $quote->product_name }}** {{ $garment['option'] ?? '' }}

@foreach (\App\Support\ProductPersonalization::summary($garment['personalization'] ?? []) as $detail)
{{ $detail }}

@endforeach
@endforeach

<x-mail::button :url="\App\Support\DesignQuoteResource::getUrl('index', panel: 'lunar')">
Gestionar presupuestos
</x-mail::button>

Las imágenes y todos los detalles están disponibles en el panel de administración. Puedes responder a este correo para contactar con el cliente.
</x-mail::message>
