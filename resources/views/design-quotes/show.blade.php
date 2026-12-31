@component('layouts.storefront', [
    'title' => 'Tu presupuesto privado | '.config('app.name'),
    'robots' => 'noindex, nofollow',
])
@php
    $order = $quote->order;
    $offerExpired = $quote->offerHasExpired();
    $awaitsTransfer = $order?->status === 'payment-offline';
    $hasPrice = in_array($quote->status, ['quoted', 'accepted', 'collecting', 'payment_review'], true);
    $euros = fn (int $cents): string => number_format($cents / 100, 2, ',', '.').' €';
    $headline = match (true) {
        in_array($quote->status, ['requested', 'reviewing'], true) => 'Calentando motores',
        $offerExpired => 'El plazo del presupuesto ha terminado',
        $quote->status === 'quoted' => 'Tu equipo, listo para jugar',
        $quote->status === 'collecting' && $quote->payment_method === 'shared' => 'Cada uno pone su parte',
        $quote->status === 'collecting' => 'Solo falta el pago',
        $quote->status === 'payment_review' => 'Estamos revisando el pago',
        $quote->status === 'accepted' && $awaitsTransfer => 'Solo falta la transferencia',
        $quote->status === 'accepted' => 'Pedido en marcha',
        $quote->status === 'rejected' => 'Presupuesto rechazado',
        default => 'Presupuesto cerrado',
    };
    $step = match (true) {
        in_array($quote->status, ['requested', 'reviewing'], true) => 1,
        in_array($quote->status, ['quoted', 'collecting', 'payment_review'], true) || $awaitsTransfer => 2,
        $quote->status === 'accepted' => 3,
        default => null,
    };
@endphp

<x-page-hero :eyebrow="'Presupuesto #'.$quote->id.' · '.$quote->name" :title="$headline" :step="$step">
    <x-slot:description>
        <p class="font-bold text-white">{{ $quote->product_name }} · {{ collect($quote->garments)->sum('quantity') }} uds.</p>
        <p class="mt-1 text-sm">Este enlace es privado: guárdalo para consultar el estado y no lo compartas.</p>
    </x-slot:description>
    @if ($hasPrice)
        <div class="scoreboard lg:ml-auto lg:max-w-md">
            <p class="eyebrow text-white/75">{{ $order && $order->total->value !== $quote->total_amount ? 'Total del presupuesto original' : 'Total del equipo' }}</p>
            <p class="mt-2 text-5xl font-black tracking-tight tabular-nums sm:text-6xl">{{ $quote->formattedTotal() }}</p>
            <p class="mt-2 text-sm text-white/80">IVA y envío incluidos. Sin recargos.</p>
            <a href="{{ route('design-quotes.pdf', ['quotation' => $quote->token]) }}" class="button-secondary mt-4 w-full border-white/40 hover:bg-white hover:text-ink">Descargar presupuesto en PDF</a>
            @if ($quote->status === 'quoted' && ! $offerExpired)
                <p class="mt-3 text-sm text-white/80">Tienes 7 días para aceptarlo: hasta el {{ $quote->acceptanceDeadline()->timezone('Europe/Madrid')->format('d/m/Y H:i') }} (hora peninsular).</p>
                <a href="#aceptar" class="button-primary mt-5 w-full hover:bg-white hover:text-ink">Aceptar y pagar <x-store-icon /></a>
            @endif
        </div>
    @endif
</x-page-hero>

<div class="store-container py-8 lg:py-12">
    @if (session('quote-mail-error'))
        <p class="mb-6 rounded-xl bg-orange-50 p-4 text-sm text-orange-900" role="alert">{{ session('quote-mail-error') }}</p>
    @endif
    @if ($errors->any())
        <div class="mb-6 rounded-xl border-l-4 border-red-600 bg-red-50 p-4 text-sm text-red-800" role="alert">
            <p class="font-bold">Revisa estos datos:</p>
            <ul class="mt-1 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="grid items-start gap-8 lg:grid-cols-12 xl:gap-10">
        <aside class="min-w-0 space-y-6 lg:sticky lg:top-[var(--store-sticky-offset)] lg:order-2 lg:col-span-5 xl:col-span-4" aria-labelledby="quote-lineup">
            <section class="overflow-hidden rounded-2xl border border-ink/10 bg-white">
                <div class="panel-header">
                    <h2 id="quote-lineup" class="text-lg font-black whitespace-nowrap uppercase italic">La equipación</h2>
                    <span class="rounded-full bg-white/15 px-3 py-1 text-right text-[11px] leading-tight font-bold">{{ $offerExpired ? 'Plazo vencido' : \App\Models\DesignQuote::STATUSES[$quote->status] }}</span>
                </div>

                @if ($quote->images)
                    <ul @class(['grid gap-2 bg-[#eeeee8] p-3', 'grid-cols-2' => count($quote->images) > 1])>
                        @foreach ($quote->images as $image)
                            <li>
                                <a class="group relative block overflow-hidden rounded-xl bg-white" href="{{ route('design-quotes.image', ['quotation' => $quote->token, 'index' => $loop->index]) }}" aria-label="Descargar diseño {{ $loop->iteration }}">
                                    <img src="{{ route('design-quotes.image', ['quotation' => $quote->token, 'index' => $loop->index]) }}" alt="Tu diseño {{ $loop->iteration }}" loading="lazy"
                                        @class(['w-full object-contain p-2', 'aspect-square' => count($quote->images) > 1, 'aspect-[4/3]' => count($quote->images) === 1]) />
                                    <span class="absolute right-2 bottom-2 flex size-9 items-center justify-center rounded-full bg-ink text-white transition-colors group-hover:bg-accent"><x-store-icon name="download" class="size-4" /></span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <ul class="divide-y divide-ink/10 px-6">
                    @foreach ($quote->garments as $garment)
                        <li class="flex items-center gap-4 py-4">
                            @if ($thumbnails->get($garment['variant_id']))
                                <img src="{{ $thumbnails->get($garment['variant_id']) }}" alt="" loading="lazy" class="size-20 shrink-0 rounded-xl bg-[#eeeee8] object-contain p-1.5 mix-blend-multiply" />
                            @else
                                <span class="flex size-20 shrink-0 items-center justify-center rounded-xl bg-[#eeeee8] text-ink/60"><x-store-icon name="shirt" class="size-10" /></span>
                            @endif
                            <div class="min-w-0 flex-1">
                                <p class="font-bold">{{ $garment['product_name'] ?? $quote->product_name }}</p>
                                <p class="text-sm text-muted">{{ $garment['option'] ?: $garment['sku'] }}</p>
                                @if ($hasPrice && isset($garment['unit_price']))
                                    <p class="text-xs text-muted">{{ $euros($garment['unit_price']) }} por unidad sin IVA</p>
                                @endif
                                @foreach (\App\Support\ProductPersonalization::summary($garment['personalization'] ?? []) as $detail)
                                    <p class="mt-1 text-xs text-muted">{{ $detail }}</p>
                                @endforeach
                            </div>
                            <p class="shrink-0 text-2xl font-black text-accent tabular-nums italic">{{ $garment['quantity'] }} ×</p>
                        </li>
                    @endforeach
                </ul>

                @if ($quote->description)
                    <div class="border-t border-ink/10 px-6 py-4 text-sm"><p class="font-bold">Lo que nos pediste</p><p class="mt-1 whitespace-pre-line text-muted">{{ $quote->description }}</p></div>
                @endif
                @if ($hasPrice)
                    @if ($quote->message)
                        <div class="border-t border-ink/10 px-6 py-4 text-sm"><p class="font-bold">Condiciones</p><p class="mt-1 whitespace-pre-line text-muted">{{ $quote->message }}</p></div>
                    @endif
                    <dl class="space-y-2 border-t border-ink/10 bg-paper px-6 py-5 text-sm">
                        @if ($quote->origin === 'manual')
                            <div class="flex justify-between gap-4"><dt class="text-muted">Envío sin IVA</dt><dd>{{ $euros($quote->shipping_amount) }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-muted">IVA</dt><dd>{{ number_format($quote->vat_basis_points / 100, 2, ',', '.') }} %</dd></div>
                        @endif
                        <div class="flex items-baseline justify-between gap-4 text-lg font-black"><dt>Total</dt><dd class="tabular-nums">{{ $quote->formattedTotal() }}</dd></div>
                    </dl>
                @endif
            </section>
        </aside>

        <div class="min-w-0 space-y-6 lg:col-span-7 xl:col-span-8">
            @if (in_array($quote->status, ['requested', 'reviewing'], true))
                <section class="rounded-2xl border border-ink/10 bg-white p-6 sm:p-10">
                    <h2 class="display-title text-3xl sm:text-4xl">{{ $quote->origin === 'manual' ? 'Tu solicitud está en el vestuario' : 'Tu diseño está en el vestuario' }}</h2>
                    <p class="mt-4 max-w-2xl text-base leading-relaxed text-muted">Lo estamos revisando. Cuando el presupuesto esté disponible te avisaremos en <strong class="text-ink">{{ $quote->email }}</strong>. No tienes que pagar todavía.</p>
                </section>
            @elseif (in_array($quote->status, ['rejected', 'closed'], true))
                <section class="rounded-2xl border border-ink/10 bg-white p-6 sm:p-10">
                    <p class="text-base">Este presupuesto ya no está activo. Si quieres retomarlo, contacta con la tienda.</p>
                </section>
            @endif

            @if (in_array($quote->status, ['collecting', 'payment_review'], true))
                <section class="space-y-6 rounded-2xl border border-ink/10 bg-white p-6 sm:p-8">
                    @if ($quote->status === 'payment_review')
                        <p class="rounded-xl bg-orange-50 p-4 text-sm font-semibold text-orange-900">Los pagos requieren revisión por la tienda. Contacta con nosotros.</p>
                    @endif
                    @if ($quote->payment_method === 'shared')
                        @if ($quote->status === 'collecting')
                            <div>
                                <h2 class="display-title text-3xl sm:text-4xl">Pasa el enlace al equipo</h2>
                                <p class="mt-3 max-w-2xl text-sm text-muted">Cada persona busca su nombre y paga su parte con tarjeta. Quien tenga el enlace verá los nombres y el estado de los pagos, pero no tus datos de contacto.</p>
                            </div>
                            <div x-data="{ copied: false, failed: false, copy() { this.failed = false; if (!navigator.clipboard) { this.failed = true; return; } navigator.clipboard.writeText(this.$refs.teamLink.href).then(() => { this.copied = true; setTimeout(() => this.copied = false, 2500); }).catch(() => this.failed = true); } }" class="rounded-2xl bg-ink p-5 text-white">
                                <a x-ref="teamLink" class="block text-sm break-all underline underline-offset-4" href="{{ $payments->statusUrl($quote, true) }}">{{ $payments->statusUrl($quote, true) }}</a>
                                <div class="mt-4 flex flex-wrap gap-3">
                                    <button type="button" x-on:click="copy()" class="button-primary hover:bg-white hover:text-ink"><span x-text="copied ? '¡Copiado!' : 'Copiar enlace'">Copiar enlace</span></button>
                                    <a class="button-secondary border-white/40 hover:bg-white hover:text-ink" target="_blank" rel="noopener noreferrer"
                                        href="https://wa.me/?text={{ rawurlencode('¡Equipo! Pagad aquí vuestra parte de la equipación: '.$payments->statusUrl($quote, true)) }}">Enviar por WhatsApp</a>
                                </div>
                                <p x-cloak x-show="failed" class="mt-3 text-sm" role="alert">No se ha podido copiar. Mantén pulsado el enlace para copiarlo.</p>
                            </div>
                        @endif
                        @php($paidCount = $shares->whereNotNull('paid_at')->count())
                        <div>
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <p class="font-black">{{ $paidCount }} de {{ $shares->count() }} han pagado</p>
                                <p class="text-sm text-muted">Plazo: {{ $quote->payment_deadline->copy()->timezone('Europe/Madrid')->format('d/m/Y H:i') }} (hora peninsular)</p>
                            </div>
                            <progress class="mt-3 block h-3 w-full accent-accent" max="{{ $shares->count() }}" value="{{ $paidCount }}" aria-label="Pagos completados"></progress>
                        </div>
                        <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2 2xl:grid-cols-3">
                            @foreach ($shares as $share)
                                <li class="flex items-center gap-3 rounded-xl border border-ink/10 bg-paper p-3">
                                    <x-player-shirt :number="$loop->iteration" :active="(bool) $share->paid_at" />
                                    <span class="min-w-0 flex-1"><span class="block truncate font-bold">{{ $share->participant }}</span><span class="block text-sm text-muted">{{ $euros($share->amount) }}</span></span>
                                    <span @class(['rounded-full px-3 py-1 text-xs font-bold', 'bg-green-100 text-green-900' => $share->paid_at, 'bg-ink/10' => ! $share->paid_at])>{{ $share->paid_at ? 'Pagado' : 'Pendiente' }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @elseif ($quote->payment_method === 'stripe' && $quote->status === 'collecting' && $shares->isNotEmpty())
                        <h2 class="display-title text-3xl sm:text-4xl">Completa el pago</h2>
                        <p class="text-sm text-muted">El pago está pendiente de confirmación. Si ya has pagado, espera unos minutos y recarga la página. El pedido se tramita en cuanto se confirme.</p>
                        <form method="POST" action="{{ $payments->shareUrl($quote, $shares->first()->id) }}">
                            @csrf
                            <button type="submit" class="button-primary">Continuar con el pago con tarjeta <x-store-icon name="card" /></button>
                        </form>
                    @endif
                </section>
            @endif

            @if (in_array($quote->status, ['accepted', 'payment_review'], true) && $order)
                <section class="space-y-5 rounded-2xl border border-ink/10 bg-white p-6 sm:p-8">
                    <div>
                        <h2 class="display-title text-3xl sm:text-4xl">Pedido {{ $order->reference }}</h2>
                        <p class="mt-3 text-sm">Estado del pedido: <strong>{{ $order->statusLabel }}</strong></p>
                        @if ($order->total->value !== $quote->total_amount)
                            <p class="mt-2 text-sm">Importe final del pedido revisado: <strong>{{ $euros($order->total->value) }}</strong></p>
                        @endif
                    </div>
                    @if ($awaitsTransfer)
                        <p class="text-sm">Realiza la transferencia de <strong>{{ $quote->formattedTotal() }}</strong>. El pago se comprobará manualmente; no se ha realizado ningún cargo online.</p>
                        <x-bank-details :iban="data_get($order->meta, 'bank_transfer.iban')" :holder="data_get($order->meta, 'bank_transfer.account_holder')" :amount="$quote->formattedTotal()" :concept="$order->reference" />
                    @endif
                </section>
            @endif

            @if ($offerExpired)
                <section class="space-y-4 rounded-2xl border border-ink/10 bg-white p-6 sm:p-8">
                    <h2 class="panel-title">Este presupuesto ya no se puede aceptar</h2>
                    <p class="text-sm text-muted">El plazo para confirmar un presupuesto es de 7 días desde su envío. Contacta con VAED e indica el presupuesto #{{ $quote->id }} para solicitar un nuevo enlace.</p>
                    <a href="{{ route('contact.view') }}" class="button-primary">Solicitar un nuevo enlace</a>
                </section>
            @endif

            @if ($quote->status === 'quoted' && ! $offerExpired)
                <form id="aceptar" method="POST" action="{{ route('design-quotes.accept', ['quotation' => $quote->token]) }}" class="scroll-mt-[var(--store-sticky-offset)] space-y-6"
                    x-data="{
                        paymentMethod: @js(old('payment_method', 'bank-transfer')),
                        players: @js(preg_split('/\R/u', old('participants') ?? $quote->name."\n")).map((name, id) => ({ id, name })),
                        nextId: 1000,
                        total: {{ $quote->total_amount }},
                        get names() { return this.players.map(player => player.name.trim()).filter(name => name !== ''); },
                        money(cents) { return new Intl.NumberFormat('es-ES', { style: 'currency', currency: 'EUR' }).format(cents / 100); },
                        share(player) {
                            const named = this.players.filter(item => item.name.trim() !== '');
                            const index = named.indexOf(player);
                            if (index < 0 || named.length < 2) return '—';
                            return this.money(Math.floor(this.total / named.length) + (index < this.total % named.length ? 1 : 0));
                        },
                        add(after = this.players.length - 1, name = '') {
                            if (this.players.length >= 100) return;
                            this.players.splice(after + 1, 0, { id: this.nextId++, name });
                            this.$nextTick(() => this.$refs.players.querySelectorAll('input')[after + 1]?.focus());
                        },
                        paste(event, index) {
                            const names = event.clipboardData.getData('text').split(/\r\n|\r|\n/).map(name => name.trim()).filter(name => name !== '');
                            if (names.length < 2) return;
                            event.preventDefault();
                            this.players[index].name = names.shift();
                            names.forEach((name, offset) => this.add(index + offset, name));
                        }
                    }">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $quote->revision }}" />

                    <section class="rounded-2xl border border-ink/10 bg-white p-6 sm:p-8" aria-labelledby="quote-contact">
                        <div class="flex items-start gap-4">
                            <x-player-shirt number="1" active />
                            <div>
                                <h2 id="quote-contact" class="panel-title">¿Dónde lo enviamos?</h2>
                                <p class="mt-1 text-sm text-muted">Hemos rellenado lo que ya nos diste. Revísalo y completa la dirección, que servirá para envío y facturación.</p>
                            </div>
                        </div>
                        <div class="mt-6 grid gap-x-4 gap-y-5 sm:grid-cols-6">
                            @foreach ([
                                ['first_name', 'Nombre', 'given-name', 'sm:col-span-3', true],
                                ['last_name', 'Apellidos', 'family-name', 'sm:col-span-3', true],
                                ['email', 'Correo electrónico', 'email', 'sm:col-span-3', false],
                                ['contact_phone', 'Teléfono', 'tel', 'sm:col-span-3', false],
                                ['line_one', 'Dirección', 'address-line1', 'sm:col-span-4', true],
                                ['line_two', 'Piso (opcional)', 'address-line2', 'sm:col-span-2', false],
                                ['postcode', 'Código postal', 'postal-code', 'sm:col-span-2', true],
                                ['city', 'Población', 'address-level2', 'sm:col-span-4', true],
                                ['company_name', 'Club o empresa (opcional)', 'organization', 'sm:col-span-3', false],
                                ['tax_identifier', 'NIF/CIF (opcional)', 'off', 'sm:col-span-3', false],
                            ] as [$name, $label, $autocomplete, $span, $required])
                                <div class="{{ $span }}">
                                    <label for="{{ $name }}" class="block text-sm font-bold">{{ $label }}</label>
                                    @if ($name === 'email')
                                        <input id="email" type="email" value="{{ $quote->email }}" readonly aria-describedby="email-help" class="field mt-1.5 bg-paper" />
                                        <p id="email-help" class="mt-1 text-xs text-muted">Aquí recibirás la confirmación. Para cambiarlo, contacta con la tienda.</p>
                                    @else
                                        <input id="{{ $name }}" name="{{ $name }}" type="{{ $name === 'contact_phone' ? 'tel' : 'text' }}" value="{{ old($name, $defaults[$name] ?? '') }}" autocomplete="{{ $autocomplete }}"
                                            maxlength="{{ in_array($name, ['postcode', 'tax_identifier', 'contact_phone'], true) ? 50 : 255 }}" @required($required)
                                            @if ($errors->has($name)) aria-invalid="true" @endif
                                            class="field mt-1.5" />
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        <p class="mt-4 text-sm text-muted">Envíos únicamente a España.</p>
                    </section>

                    <section class="rounded-2xl border border-ink/10 bg-white p-6 sm:p-8">
                        <fieldset>
                            <legend class="flex items-center gap-4">
                                <x-player-shirt number="2" active />
                                <span class="panel-title">Elige cómo pagar</span>
                            </legend>
                            <div class="mt-6 grid gap-4 md:grid-cols-3 lg:grid-cols-1 xl:grid-cols-3">
                                @foreach ([
                                    ['bank-transfer', 'bank', 'Transferencia bancaria', 'Te enviamos un correo con el pedido confirmado, pendiente de pago, y los datos para la transferencia.'],
                                    ['stripe', 'card', 'Tarjeta', 'Pagas todo ahora. El pedido se realiza en cuanto se confirma el pago.'],
                                    ['shared', 'team', 'Pago compartido', 'Tú organizas el pedido y cada jugador paga su parte con tarjeta.'],
                                ] as [$value, $icon, $label, $help])
                                    <label class="choice-card">
                                        <input type="radio" name="payment_method" value="{{ $value }}" x-model="paymentMethod" @checked(old('payment_method', 'bank-transfer') === $value) required class="absolute top-5 right-5 size-5" />
                                        <span class="choice-icon"><x-store-icon :name="$icon" class="size-6" /></span>
                                        <span class="text-lg leading-tight font-black">{{ $label }}</span>
                                        <span class="text-sm leading-relaxed text-muted">{{ $help }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>

                        <div x-cloak x-show="paymentMethod === 'shared'" class="mt-6 overflow-hidden rounded-2xl bg-ink text-white">
                            <div class="p-5 sm:p-8">
                                <h3 class="display-title text-3xl">Así funciona</h3>
                                <p class="mt-3 max-w-3xl text-sm leading-relaxed text-white/85">Por ejemplo, el capitán de un equipo pide las equipaciones para todos, pero no tiene que adelantar el dinero: cada jugador paga su parte.</p>
                                <p class="mt-3 max-w-3xl text-sm leading-relaxed text-white/85">Si no pagan todos dentro del plazo, VAED revisará los pagos recibidos y preparará manualmente el pedido con las prendas que correspondan a quienes hayan pagado. La tienda confirmará las prendas y el importe final con el organizador. Las personas que no paguen no se incluirán. Inicia el pago al menos 31 minutos antes del cierre.</p>
                                <p class="mt-2 text-sm"><a class="font-bold underline" href="{{ route('purchase-terms.view') }}" target="_blank" rel="noopener noreferrer">Consulta las condiciones de pago compartido</a>.</p>
                                <ol class="mt-5 grid gap-4 text-sm sm:grid-cols-3 lg:grid-cols-1 xl:grid-cols-3">
                                    @foreach (['Apunta a los jugadores' => 'El total, con IVA y envío, se reparte a partes iguales.', 'Comparte el enlace' => 'Lo recibes al confirmar. Cada uno busca su nombre y paga con tarjeta.', 'Pedido en marcha' => 'Se realiza cuando todos han pagado. Hasta entonces no se reservan existencias.'] as $title => $text)
                                        <li class="border-t-2 border-accent pt-3"><span class="font-black">{{ $loop->iteration }}. {{ $title }}</span><span class="mt-1 block text-white/75">{{ $text }}</span></li>
                                    @endforeach
                                </ol>
                            </div>

                            <div class="border-t border-white/15 bg-white/5 p-5 sm:p-8">
                                <div class="flex flex-wrap items-end justify-between gap-3">
                                    <div>
                                        <h3 id="players-title" class="text-xl font-black uppercase italic">La alineación</h3>
                                        <p id="players-help" class="mt-1 max-w-xl text-sm text-white/75">Entre 2 y 100 personas. Quítate de la lista si tú no pagas. Puedes pegar varios nombres, uno por línea. Quien tenga el enlace verá los nombres.</p>
                                    </div>
                                    <p class="text-sm font-bold" aria-live="polite"><span x-text="names.length"></span> en el equipo<span x-show="names.length >= 2"> · <span x-text="money(Math.floor(total / names.length))"></span> por persona</span></p>
                                </div>
                                <input type="hidden" name="participants" :value="names.join('\n')" :disabled="paymentMethod !== 'shared'" />
                                <ul x-ref="players" class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2 2xl:grid-cols-3" aria-labelledby="players-title">
                                    <template x-for="(player, index) in players" :key="player.id">
                                        <li class="flex min-w-0 items-center gap-2 rounded-xl bg-white p-2 text-ink">
                                            <span class="relative flex size-11 shrink-0 items-center justify-center text-accent" aria-hidden="true">
                                                <x-store-icon name="shirt" class="absolute inset-0 size-11 fill-current" />
                                                <span class="relative text-sm font-black text-white" x-text="index + 1"></span>
                                            </span>
                                            <span class="flex min-w-0 flex-1 flex-col gap-1 sm:flex-row sm:items-center sm:gap-2">
                                                <input type="text" x-model="player.name" maxlength="255" placeholder="Nombre" :aria-label="'Nombre del participante ' + (index + 1)" aria-describedby="players-help"
                                                    :required="paymentMethod === 'shared' && index < 2" x-on:keydown.enter.prevent="add(index)" x-on:paste="paste($event, index)"
                                                    class="w-full min-w-0 rounded-lg border border-transparent bg-paper px-3 py-2.5 text-base sm:flex-1" />
                                                <strong class="shrink-0 px-3 text-sm tabular-nums sm:px-0" x-text="share(player)"></strong>
                                            </span>
                                            <button type="button" x-show="players.length > 2" x-on:click="players.splice(index, 1)" :aria-label="'Quitar participante ' + (index + 1)" class="flex size-9 shrink-0 items-center justify-center rounded-full text-muted hover:bg-ink/10 hover:text-ink"><x-store-icon name="close" class="size-4" /></button>
                                        </li>
                                    </template>
                                </ul>
                                <div class="mt-4 flex flex-wrap items-end justify-between gap-5">
                                    <button type="button" x-on:click="add()" x-show="players.length < 100" class="button-secondary border-white/40 hover:bg-white hover:text-ink">+ Añadir jugador</button>
                                    <div>
                                        <label for="payment_days" class="block text-sm font-bold">Días para que paguen todos</label>
                                        <input id="payment_days" name="payment_days" type="number" min="1" max="365" value="{{ old('payment_days', 7) }}" :disabled="paymentMethod !== 'shared'" :required="paymentMethod === 'shared'" class="mt-1.5 w-32 rounded-xl border border-white/30 bg-white px-4 py-3 text-base text-ink" />
                                    </div>
                                </div>
                                <p class="mt-4 text-xs text-white/70">El reparto es siempre a partes iguales, aunque las prendas tengan precios distintos, y puede variar un céntimo para ajustar el total.</p>
                            </div>
                        </div>
                        <noscript><p class="mt-4 text-sm text-red-700">Activa JavaScript para configurar un pago compartido.</p></noscript>
                    </section>

                    <section class="rounded-2xl border border-ink/10 bg-white p-6 sm:p-8">
                        <label class="flex items-start gap-3 text-sm sm:text-base">
                            <input type="checkbox" name="accept_terms" value="1" required class="mt-0.5 size-5 shrink-0" />
                            <span>He revisado y acepto este presupuesto de <strong>{{ $quote->formattedTotal() }}</strong>, con IVA y envío incluidos.</span>
                        </label>
                        <button type="submit" class="button-primary mt-5 min-h-14 w-full text-base">
                            <span x-text="{ 'bank-transfer': 'Confirmar y ver los datos de la transferencia', stripe: 'Confirmar y pagar con tarjeta', shared: 'Confirmar y crear el enlace del equipo' }[paymentMethod]">Aceptar presupuesto y continuar</span>
                            <x-store-icon />
                        </button>
                    </section>
                </form>
                <form method="POST" action="{{ route('design-quotes.reject', ['quotation' => $quote->token]) }}" class="text-center">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $quote->revision }}" />
                    <button type="submit" class="min-h-11 px-4 text-sm font-semibold text-muted underline underline-offset-4 hover:text-ink">Rechazar presupuesto</button>
                </form>
            @endif
        </div>
    </div>
</div>
@endcomponent
