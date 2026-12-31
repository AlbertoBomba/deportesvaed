<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Presupuesto #{{ $quote->id }}</title>
    <style>
        @page { margin: 36px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #172121; line-height: 1.5; }
        h1 { font-size: 24px; margin-bottom: 4px; }
        h2 { font-size: 14px; margin-top: 24px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { padding: 8px; border-bottom: 1px solid #dddddd; text-align: left; vertical-align: top; overflow-wrap: break-word; }
        th { background: #f3f4f1; }
        .right { text-align: right; }
        .muted { color: #555555; }
        .conditions { white-space: pre-wrap; overflow-wrap: break-word; }
        .total { font-size: 16px; font-weight: bold; }
    </style>
</head>
<body>
    @php
        $euros = fn (int $amount): string => number_format($amount / 100, 2, ',', '.').' €';
        $net = intdiv($quote->total_amount * 10000 + intdiv(10000 + $quote->vat_basis_points, 2), 10000 + $quote->vat_basis_points);
        $shipping = $quote->origin === 'manual' ? $quote->shipping_amount : 0;
        $address = $quote->payment_address;
    @endphp
    <p>{{ config('app.name') }}</p>
    <h1>Presupuesto #{{ $quote->id }}</h1>
    <p class="muted">
        Versión {{ $quote->revision }} · {{ $quote->offered_at?->timezone('Europe/Madrid')->format('d/m/Y H:i') }}
        <br>Estado: {{ $quote->offerHasExpired() ? 'Caducado sin aceptar' : \App\Models\DesignQuote::STATUSES[$quote->status] }}
        @if ($quote->acceptanceDeadline())
            <br>Plazo de aceptación: 7 días, hasta el {{ $quote->acceptanceDeadline()->timezone('Europe/Madrid')->format('d/m/Y H:i') }} (hora peninsular).
        @endif
        @if ($quote->accepted_at)
            <br>Aceptado el {{ $quote->accepted_at->timezone('Europe/Madrid')->format('d/m/Y H:i') }}
        @endif
    </p>

    <h2>Cliente</h2>
    <p>
        {{ $quote->name }}<br>
        {{ $quote->email }}
        @if ($quote->phone)
            <br>{{ $quote->phone }}
        @endif
    </p>
    @if ($address)
        <p>
            {{ $address['first_name'] }} {{ $address['last_name'] }}
            @if (! empty($address['company_name']))
                <br>{{ $address['company_name'] }}
            @endif
            @if (! empty($address['tax_identifier']))
                <br>NIF/CIF: {{ $address['tax_identifier'] }}
            @endif
            <br>{{ $address['line_one'] }}
            @if (! empty($address['line_two']))
                <br>{{ $address['line_two'] }}
            @endif
            <br>{{ $address['postcode'] }} {{ $address['city'] }}
            <br>España
        </p>
    @endif

    <h2>Productos presupuestados</h2>
    <table>
        <thead>
            <tr>
                <th>Producto y opciones</th>
                <th class="right">Unidades</th>
                @if ($quote->origin === 'manual')
                    <th class="right">Precio unitario sin IVA</th>
                    <th class="right">Importe sin IVA</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($quote->garments as $item)
                <tr>
                    <td>
                        <strong>{{ $item['product_name'] ?? $quote->product_name }}</strong>
                        <br>{{ $item['option'] ?: $item['sku'] }}
                        @foreach (\App\Support\ProductPersonalization::summary($item['personalization'] ?? []) as $detail)
                            <br>{{ $detail }}
                        @endforeach
                    </td>
                    <td class="right">{{ $item['quantity'] }}</td>
                    @if ($quote->origin === 'manual')
                        <td class="right">{{ $euros($item['unit_price']) }}</td>
                        <td class="right">{{ $euros($item['unit_price'] * $item['quantity']) }}</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>

    <table>
        <tr><td>{{ $quote->origin === 'manual' ? 'Productos sin IVA' : 'Trabajo presupuestado sin IVA (envío incluido)' }}</td><td class="right">{{ $euros($net - $shipping) }}</td></tr>
        @if ($quote->origin === 'manual')
            <tr><td>Envío sin IVA</td><td class="right">{{ $euros($shipping) }}</td></tr>
        @endif
        <tr><td>IVA ({{ number_format($quote->vat_basis_points / 100, 2, ',', '.') }} %)</td><td class="right">{{ $euros($quote->total_amount - $net) }}</td></tr>
        <tr class="total"><td>Total con IVA y envío</td><td class="right">{{ $quote->formattedTotal() }}</td></tr>
    </table>

    @if ($quote->message)
        <h2>Condiciones del presupuesto</h2>
        <p class="conditions">{{ $quote->message }}</p>
    @endif
    <p class="muted">Documento de presupuesto. No es una factura ni un justificante de pago.</p>
</body>
</html>
