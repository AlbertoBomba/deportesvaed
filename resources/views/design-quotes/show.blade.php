@component('layouts.storefront', [
    'title' => 'Tu presupuesto privado | '.config('app.name'),
    'robots' => 'noindex, nofollow',
])
<section class="store-container py-10">
    <div class="mx-auto max-w-2xl space-y-6">
        <h1 class="text-3xl font-extrabold">Tu presupuesto #{{ $quote->id }}</h1>
        <p class="text-sm text-muted">Este enlace es privado. Guárdalo para consultar el estado y no lo compartas.</p>
        @if (session('quote-mail-error'))
            <p class="rounded-xl bg-orange-50 p-4 text-sm text-orange-900" role="alert">{{ session('quote-mail-error') }}</p>
        @endif
        @if ($errors->any())
            <ul class="rounded-xl bg-red-50 p-4 text-sm text-red-700" role="alert">
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        @endif
        <div class="space-y-3 rounded-2xl border border-ink/15 bg-white p-6">
            <p class="text-lg font-bold">{{ \App\Models\DesignQuote::STATUSES[$quote->status] }}</p>
            <p class="text-sm"><strong>Producto:</strong> {{ $quote->product_name }}</p>
            <p class="text-sm"><strong>Cliente:</strong> {{ $quote->name }}</p>
            <p class="text-sm">{{ $quote->email }} · {{ $quote->phone }}</p>
            <p class="whitespace-pre-line text-sm">{{ $quote->description }}</p>
            <ul class="text-sm">
                @foreach ($quote->garments as $garment)
                    <li>{{ $garment['quantity'] }} × @if ($quote->origin === 'manual'){{ $garment['product_name'] }} @endif{{ $garment['option'] ?: $garment['sku'] }}
                        @if ($quote->origin === 'manual')
                            — {{ number_format($garment['unit_price'] / 100, 2, ',', '.') }} € por unidad sin IVA
                        @endif
                    </li>
                @endforeach
            </ul>
            <ul class="flex flex-wrap gap-3 text-sm">
                @foreach ($quote->images as $image)
                    <li><a class="font-semibold text-accent underline" href="{{ route('design-quotes.image', ['quotation' => $quote->token, 'index' => $loop->index]) }}">Descargar diseño {{ $loop->iteration }}</a></li>
                @endforeach
            </ul>
            @if (in_array($quote->status, ['requested', 'reviewing'], true))
                <p class="text-sm text-muted">Estamos revisando tu diseño. Recibirás un correo cuando el presupuesto esté disponible. No tienes que pagar todavía.</p>
            @endif
        </div>
        @if (in_array($quote->status, ['quoted', 'accepted', 'collecting', 'payment_review'], true))
            <div class="space-y-3 rounded-2xl border border-ink/15 bg-white p-6">
                <h2 class="text-xl font-bold">Importe final: {{ $quote->formattedTotal() }}</h2>
                <p class="text-xs text-muted">{{ $quote->origin === 'design' ? 'Prendas, diseño, IVA y envío incluidos.' : 'IVA y envío incluidos.' }} No se añadirán recargos al aceptar.</p>
                @if ($quote->origin === 'manual')
                    <p class="text-xs text-muted">Envío sin IVA: {{ number_format($quote->shipping_amount / 100, 2, ',', '.') }} € · IVA: {{ number_format($quote->vat_basis_points / 100, 2, ',', '.') }} %</p>
                @endif
                <p class="whitespace-pre-line text-sm">{{ $quote->message }}</p>
            </div>
        @endif
        @if ($quote->origin === 'manual' && in_array($quote->status, ['collecting', 'payment_review'], true))
            <div class="space-y-3 rounded-2xl border border-ink/15 bg-white p-6">
                @if ($quote->status === 'payment_review')
                    <p class="text-sm">Los pagos requieren revisión por la tienda. Contacta con nosotros.</p>
                @else
                    <p class="text-sm">El pago está pendiente de confirmación.</p>
                @endif
                @if ($quote->payment_method === 'shared')
                    <p class="text-sm">Comparte este enlace de pagos con los participantes; no incluye tus datos de contacto:</p>
                    <a class="break-all font-semibold text-accent underline" href="{{ $payments->statusUrl($quote) }}">{{ $payments->statusUrl($quote) }}</a>
                    <p class="text-sm">Plazo: {{ $quote->payment_deadline->format('d/m/Y H:i') }} ({{ config('app.timezone') }})</p>
                    <ul class="text-sm">
                        @foreach ($shares as $share)
                            <li>Participante {{ $loop->iteration }}: {{ $share->participant }} — {{ $share->paid_at ? 'Pagado' : 'Pendiente' }}</li>
                        @endforeach
                    </ul>
                @elseif ($quote->payment_method === 'stripe' && $quote->status === 'collecting' && $shares->isNotEmpty())
                    <form method="POST" action="{{ $payments->shareUrl($quote, $shares->first()->id) }}">
                        @csrf
                        <button type="submit" class="button-primary">Continuar con el pago con tarjeta</button>
                    </form>
                @endif
            </div>
        @endif
        @if (in_array($quote->status, ['accepted', 'payment_review'], true) && $quote->order)
            <div class="space-y-3 rounded-2xl border border-ink/15 bg-white p-6">
                <h2 class="text-xl font-bold">Pedido {{ $quote->order->reference }}</h2>
                <p class="text-sm">Estado del pedido: {{ $quote->order->statusLabel }}</p>
                @if ($quote->order->status === 'payment-offline')
                    <p class="text-sm">Realiza la transferencia de <strong>{{ $quote->formattedTotal() }}</strong>. El pago se comprobará manualmente; no se ha realizado ningún cargo online.</p>
                    <dl class="space-y-2 text-sm">
                        <div><dt class="font-semibold">Titular</dt><dd>{{ data_get($quote->order->meta, 'bank_transfer.account_holder') }}</dd></div>
                        <div><dt class="font-semibold">IBAN</dt><dd class="break-all">{{ data_get($quote->order->meta, 'bank_transfer.iban') }}</dd></div>
                        <div><dt class="font-semibold">Concepto</dt><dd>{{ $quote->order->reference }}</dd></div>
                    </dl>
                @endif
            </div>
        @endif
        @if ($quote->status === 'quoted')
            <form method="POST" action="{{ route('design-quotes.accept', ['quotation' => $quote->token]) }}" class="space-y-4 rounded-2xl border border-ink/15 bg-white p-6">
                @csrf
                <input type="hidden" name="revision" value="{{ $quote->revision }}" />
                <h2 class="text-xl font-bold">Aceptar y crear el pedido</h2>
                <p class="text-xs text-muted">Completa la dirección de envío y facturación (será la misma).
                    @if ($quote->origin === 'design') Después verás los datos para pagar por transferencia. @endif
                </p>
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach (['first_name' => 'Nombre', 'last_name' => 'Apellidos', 'line_one' => 'Dirección', 'line_two' => 'Dirección adicional (opcional)', 'city' => 'Población', 'postcode' => 'Código postal', 'company_name' => 'Empresa (opcional)', 'tax_identifier' => 'NIF/CIF (opcional)'] as $field => $label)
                        <div>
                            <label for="{{ $field }}" class="block text-xs font-semibold">{{ $label }}</label>
                            <input id="{{ $field }}" name="{{ $field }}" value="{{ old($field) }}" maxlength="{{ in_array($field, ['postcode', 'tax_identifier'], true) ? 50 : 255 }}"
                                @required(in_array($field, ['first_name', 'last_name', 'line_one', 'city', 'postcode'], true))
                                class="mt-1 w-full rounded-lg border border-ink/20 p-3 text-sm" />
                        </div>
                        @if ($quote->origin === 'manual')
                            <fieldset class="space-y-2 text-sm">
                                <legend class="font-semibold">Forma de pago</legend>
                                <label class="block"><input type="radio" name="payment_method" value="bank-transfer" @checked(old('payment_method', 'bank-transfer') === 'bank-transfer') required /> Transferencia bancaria</label>
                                <label class="block"><input type="radio" name="payment_method" value="stripe" @checked(old('payment_method') === 'stripe') /> Tarjeta</label>
                                <label class="block"><input type="radio" name="payment_method" value="shared" @checked(old('payment_method') === 'shared') /> Pago compartido</label>
                            </fieldset>
                            <div class="space-y-2">
                                <label for="participants" class="block text-xs font-semibold">Para pago compartido: participantes, uno por línea</label>
                                <textarea id="participants" name="participants" rows="4" maxlength="26000" class="w-full rounded-lg border border-ink/20 p-3 text-sm">{{ old('participants') }}</textarea>
                                <label for="payment_days" class="block text-xs font-semibold">Plazo en días para el pago compartido</label>
                                <input id="payment_days" name="payment_days" type="number" min="1" max="365" value="{{ old('payment_days', 7) }}" class="w-full rounded-lg border border-ink/20 p-3 text-sm" />
                                <p class="text-xs text-muted">El pedido compartido se crea cuando se confirmen todos los pagos. No se reservan existencias.</p>
                            </div>
                        @endif
                    @endforeach
                    <div>
                        <label for="country_id" class="block text-xs font-semibold">País</label>
                        <select id="country_id" name="country_id" required class="mt-1 w-full rounded-lg border border-ink/20 p-3 text-sm">
                            <option value="">Selecciona un país</option>
                            @foreach ($countries as $country)
                                <option value="{{ $country->id }}" @selected((string) old('country_id') === (string) $country->id)>{{ $country->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="accept_terms" value="1" required class="mt-1" />
                    He revisado y acepto este presupuesto de {{ $quote->formattedTotal() }}, con IVA y envío incluidos.
                </label>
                <button type="submit" class="button-primary w-full">{{ $quote->origin === 'manual' ? 'Aceptar presupuesto y continuar' : 'Aceptar presupuesto y pagar por transferencia' }}</button>
            </form>
            <form method="POST" action="{{ route('design-quotes.reject', ['quotation' => $quote->token]) }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $quote->revision }}" />
                <button type="submit" class="button-secondary">Rechazar presupuesto</button>
            </form>
        @endif
    </div>
</section>
@endcomponent
