<div class="space-y-4">
    <p><strong>Producto:</strong> {{ $quote->product_name }}</p>
    <p><strong>Cliente:</strong> {{ $quote->name }} — {{ $quote->email }} — {{ $quote->phone }}</p>
    <p class="whitespace-pre-line">{{ $quote->description }}</p>
    <ul>
        @foreach ($quote->garments as $garment)
            <li>
                {{ $garment['quantity'] }} × {{ $garment['product_name'] ?? $quote->product_name }} — {{ $garment['option'] ?: $garment['sku'] }} ({{ $garment['sku'] }})
                @foreach (\App\Support\ProductPersonalization::summary($garment['personalization'] ?? []) as $detail)
                    <p class="text-sm">{{ $detail }}</p>
                @endforeach
            </li>
        @endforeach
    </ul>
    <p><strong>Imágenes:</strong> {{ count($quote->images) }}. Usa «Descargar diseño» para ver cada archivo privado.</p>
    <a href="{{ $quote->customerUrl() }}" target="_blank" rel="noopener noreferrer" class="underline">Abrir enlace privado del cliente</a>
</div>
