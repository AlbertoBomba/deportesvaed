<?php

namespace App\Support;

use App\Models\DesignQuote;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Lunar\Admin\Filament\Resources\OrderResource\Pages\ManageOrder;
use Lunar\Admin\Support\Resources\BaseResource;
use Lunar\Models\Language;
use Lunar\Models\ProductVariant;

class DesignQuoteResource extends BaseResource
{
    protected static ?string $model = DesignQuote::class;

    protected static ?string $permission = 'sales:manage-orders';

    public static function getAuthorizationResponse(string $action, ?Model $record = null): Response
    {
        return Auth::guard('staff')->user()?->can('sales:manage-orders')
            ? Response::allow()
            : Response::deny();
    }

    public static function getLabel(): string
    {
        return 'Presupuesto';
    }

    public static function getPluralLabel(): string
    {
        return 'Presupuestos';
    }

    public static function getNavigationGroup(): ?string
    {
        return __('lunarpanel::global.sections.sales');
    }

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-document-text';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function manualDraftSchema(): array
    {
        return [
            TextInput::make('name')->label('Cliente')->required()->maxLength(255),
            TextInput::make('email')->label('Correo')->email()->required()->maxLength(255),
            TextInput::make('phone')->label('Teléfono')->maxLength(50),
            Repeater::make('items')->label('Productos')->minItems(1)->maxItems(100)->schema([
                Hidden::make('key'),
                Hidden::make('personalization_summary')->dehydrated(false),
                Select::make('variant_id')->label('Producto / variante (busca por nombre o SKU)')->required()->searchable()
                    ->getSearchResultsUsing(function (string $search): array {
                        $languages = Language::query()->pluck('code');

                        return ProductVariant::query()->with(['product', 'values'])
                            ->where(fn (Builder $query) => $query->whereLike('sku', '%'.$search.'%')
                                ->orWhereHas('product', function (Builder $query) use ($search, $languages): void {
                                    $query->where(function (Builder $query) use ($search, $languages): void {
                                        $query->where(function (Builder $query) use ($search, $languages): void {
                                            $query->whereLike('attribute_data->name->value', '%'.$search.'%');
                                            foreach ($languages as $language) {
                                                $query->whereNull('attribute_data->name->value->'.$language);
                                            }
                                        });
                                        foreach ($languages as $language) {
                                            $query->orWhereLike('attribute_data->name->value->'.$language, '%'.$search.'%');
                                        }
                                    });
                                }))
                            ->limit(50)->get()
                            ->mapWithKeys(fn (ProductVariant $variant): array => [$variant->id => $variant->getDescription().' — '.$variant->sku.' '.$variant->getOption()])->all();
                    })
                    ->getOptionLabelUsing(function ($value): ?string {
                        $variant = ProductVariant::query()->with(['product', 'values'])->find($value);

                        return $variant ? $variant->getDescription().' — '.$variant->sku.' '.$variant->getOption() : null;
                    }),
                TextInput::make('quantity')->label('Cantidad')->integer()->minValue(1)->maxValue(10000)->required(),
                TextInput::make('unit_price')->label('Precio unitario sin IVA (€)')->required(),
            ])->columns(3)->itemLabel(fn (array $state): ?string => $state['personalization_summary'] ?? null),
            TextInput::make('shipping_amount')->label('Portes sin IVA (€)')->required()->default('0'),
            TextInput::make('vat_percent')->label('IVA (%)')->required()->default('21'),
            Textarea::make('message')->label('Condiciones')->maxLength(5000),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('id')->label('Referencia')->sortable(),
            TextColumn::make('created_at')->label('Fecha')->dateTime('d/m/Y H:i')->sortable(),
            TextColumn::make('status')->label('Estado')->badge()->formatStateUsing(fn (string $state): string => DesignQuote::STATUSES[$state]),
            TextColumn::make('product_name')->label('Producto')->searchable()->wrap(),
            TextColumn::make('name')->label('Cliente')->searchable(),
            TextColumn::make('email')->label('Correo')->searchable()->wrap(),
            TextColumn::make('phone')->label('Teléfono'),
            TextColumn::make('units')->label('Unidades')->getStateUsing(fn (DesignQuote $record): int => collect($record->garments)->sum('quantity')),
            TextColumn::make('total_amount')->label('Importe final')->formatStateUsing(fn (DesignQuote $record): string => $record->formattedTotal()),
            TextColumn::make('emailed_at')->label('Último envío aceptado')->dateTime('d/m/Y H:i')->placeholder('Sin enviar'),
        ])->filters([
            SelectFilter::make('status')->label('Estado')->options(DesignQuote::STATUSES),
        ])->recordActions([
            Action::make('viewPaymentStatus')->label('Estado de pagos')->icon('heroicon-o-link')
                ->visible(fn (DesignQuote $record): bool => $record->origin === 'manual' || $record->payment_method !== null)
                ->url(fn (DesignQuote $record): string => URL::signedRoute('design-quotes.payment-status', ['quotation' => $record->id]))
                ->openUrlInNewTab(),
            Action::make('viewManualPayments')->label('Detalle de pagos')->icon('heroicon-o-banknotes')
                ->visible(fn (DesignQuote $record): bool => $record->payment_method !== null)
                ->modalHeading(fn (DesignQuote $record): string => 'Pagos del presupuesto #'.$record->id)
                ->modalContent(function (DesignQuote $record) {
                    app(DesignQuotes::class)->authorizeStaff();

                    return view('design-quotes.admin-payments', [
                        'quote' => $record,
                        'shares' => DB::table('manual_quote_shares')->where('design_quote_id', $record->id)->orderBy('id')->get(),
                        'attempts' => DB::table('manual_quote_payment_attempts')
                            ->whereIn('manual_quote_share_id', DB::table('manual_quote_shares')->where('design_quote_id', $record->id)->select('id'))
                            ->orderBy('id')->get()->groupBy('manual_quote_share_id'),
                    ]);
                })->modalSubmitAction(false)->modalCancelActionLabel('Cerrar'),
            Action::make('viewQuote')->label('Ver solicitud')->icon('heroicon-o-eye')
                ->modalHeading(fn (DesignQuote $record): string => 'Solicitud #'.$record->id)
                ->modalContent(function (DesignQuote $record) {
                    app(DesignQuotes::class)->authorizeStaff();

                    return view('design-quotes.admin-details', ['quote' => $record]);
                })->modalSubmitAction(false)->modalCancelActionLabel('Cerrar'),
            Action::make('editManualDraft')
                ->label(fn (DesignQuote $record): string => $record->status === 'requested' ? 'Preparar presupuesto' : 'Editar borrador')
                ->visible(fn (DesignQuote $record): bool => $record->origin === 'manual' && in_array($record->status, ['draft', 'requested'], true))
                ->fillForm(fn (DesignQuote $record): array => [
                    'name' => $record->name, 'email' => $record->email, 'phone' => $record->phone,
                    'message' => $record->message,
                    'vat_percent' => number_format(($record->vat_basis_points ?? 2100) / 100, 2, '.', ''),
                    'shipping_amount' => number_format($record->shipping_amount / 100, 2, '.', ''),
                    'items' => collect($record->garments)->map(fn (array $item): array => [
                        'key' => $item['key'] ?? null,
                        'personalization_summary' => implode(' · ', ProductPersonalization::summary($item['personalization'] ?? [])),
                        'variant_id' => $item['variant_id'], 'quantity' => $item['quantity'],
                        'unit_price' => number_format($item['unit_price'] / 100, 2, '.', ''),
                    ])->all(),
                ])->schema(self::manualDraftSchema())
                ->action(function (DesignQuote $record, array $data): void {
                    app(ManualQuoteDrafts::class)->save($data, $record);
                    Notification::make()->success()->title('Borrador actualizado')->send();
                }),
            Action::make('sendManualQuote')->label('Enviar presupuesto')->requiresConfirmation()
                ->visible(fn (DesignQuote $record): bool => $record->origin === 'manual' && in_array($record->status, ['draft', 'requested'], true) && $record->total_amount > 0)
                ->action(function (DesignQuote $record): void {
                    app(ManualQuotePayments::class)->issue($record);
                    Notification::make()->success()->title('Presupuesto guardado; correo pendiente de envío')->send();
                }),
            Action::make('markSharePaid')->label('Marcar participación pagada')
                ->visible(fn (DesignQuote $record): bool => $record->payment_method === 'shared'
                    && $record->status === 'collecting')
                ->schema([
                    Select::make('share_id')->label('Participante')->required()
                        ->options(fn (DesignQuote $record): array => DB::table('manual_quote_shares')
                            ->where('design_quote_id', $record->id)->whereNull('paid_at')->orderBy('id')
                            ->get()->mapWithKeys(fn ($share): array => [
                                $share->id => $share->participant.' — '.number_format($share->amount / 100, 2, ',', '.').' €',
                            ])->all()),
                    TextInput::make('payer_email')->label('Correo del participante')->email()->required()->maxLength(255),
                ])->requiresConfirmation()->action(function (DesignQuote $record, array $data): void {
                    app(ManualQuotePayments::class)->markManual($record, (int) $data['share_id'], $data['payer_email']);
                    if ($record->fresh()->status === 'payment_review') {
                        Notification::make()->warning()->title('Pago registrado; presupuesto pendiente de revisión')->send();
                    } else {
                        Notification::make()->success()->title('Pago manual registrado')->send();
                    }
                }),
            Action::make('createPartialOrder')->label('Crear pedido parcial')
                ->visible(fn (DesignQuote $record): bool => $record->payment_method === 'shared'
                    && $record->status === 'payment_review' && $record->payment_deadline?->isPast() && ! $record->order_id)
                ->modalDescription(fn (DesignQuote $record): string => 'Revisa primero los pagos y acuerda las prendas con el organizador. El total con IVA debe coincidir con los pagos confirmados: '
                    .number_format(DB::table('manual_quote_shares')->where('design_quote_id', $record->id)->whereNotNull('paid_at')->sum('amount') / 100, 2, ',', '.')
                    .' €. IVA del presupuesto: '.number_format($record->vat_basis_points / 100, 2, ',', '.').' %.')
                ->schema([
                    Repeater::make('items')->label('Prendas acordadas')->minItems(1)->maxItems(100)->schema([
                        Select::make('index')->label('Producto / talla')->required()
                            ->options(fn (DesignQuote $record): array => collect($record->garments)->mapWithKeys(fn (array $item, int $index): array => [
                                $index => ($item['product_name'] ?? $record->product_name).' — '.($item['option'] ?: $item['sku']).' ('.$item['quantity'].' uds.)',
                            ])->all()),
                        TextInput::make('quantity')->label('Cantidad')->integer()->minValue(1)->maxValue(10000)->required(),
                        TextInput::make('unit_price')->label('Precio unitario sin IVA (€)')->required(),
                    ])->columns(3),
                    TextInput::make('shipping_amount')->label('Envío sin IVA (€)')->required()->default('0'),
                ])
                ->action(function (DesignQuote $record, array $data): void {
                    $order = app(ManualQuotePayments::class)->createPartialOrder($record, $data);
                    Notification::make()->success()->title('Pedido '.$order->reference.' creado')->send();
                }),
            Action::make('downloadDesign')->label('Descargar diseño')
                ->visible(fn (DesignQuote $record): bool => (bool) $record->images)->schema([
                    Select::make('image')->label('Imagen')->required()->options(fn (DesignQuote $record): array => collect($record->images)
                        ->mapWithKeys(fn (array $image, int $index): array => [$index => 'Imagen '.($index + 1).' — '.$image['name']])->all()),
                ])->action(function (DesignQuote $record, array $data) {
                    $quotes = app(DesignQuotes::class);
                    $quotes->authorizeStaff();
                    $path = $quotes->imagePath($record, (int) $data['image']);

                    return Storage::disk('local')->download($path, 'diseno-'.((int) $data['image'] + 1).'.'.pathinfo($path, PATHINFO_EXTENSION));
                }),
            Action::make('issueQuote')->label('Enviar presupuesto')
                ->visible(fn (DesignQuote $record): bool => $record->origin === 'design' && in_array($record->status, ['requested', 'reviewing', 'quoted'], true))
                ->schema([
                    TextInput::make('total_amount')->label('Importe final (€), con IVA y envío incluidos')->required()
                        ->default(fn (DesignQuote $record): ?string => $record->total_amount === null ? null : number_format($record->total_amount / 100, 2, '.', '')),
                    TextInput::make('vat_percent')->label('IVA (%) incluido en el importe final')->required()
                        ->helperText('Indica el tipo aplicable al presupuesto completo. No se suma al importe final.')
                        ->default(fn (DesignQuote $record): ?string => $record->vat_basis_points === null ? null : number_format($record->vat_basis_points / 100, 2, '.', '')),
                    Textarea::make('message')->label('Condiciones, diseño acordado y entrega')->required()->maxLength(5000)
                        ->default(fn (DesignQuote $record): ?string => $record->message),
                ])->action(function (DesignQuote $record, array $data): void {
                    app(DesignQuotes::class)->issue($record, $data);
                    Notification::make()->success()->title('Presupuesto guardado; correo pendiente de envío')->send();
                }),
            Action::make('renewQuote')->label('Renovar enlace (7 días)')->requiresConfirmation()
                ->modalDescription('Se invalidará el enlace anterior y se enviará uno nuevo con 7 días para aceptar este presupuesto.')
                ->visible(fn (DesignQuote $record): bool => $record->offerHasExpired())
                ->action(function (DesignQuote $record): void {
                    app(DesignQuotes::class)->renew($record);
                    Notification::make()->success()->title('Enlace renovado; correo pendiente de envío')->send();
                }),
            Action::make('resendQuote')->label('Reenviar correo')->requiresConfirmation()
                ->visible(fn (DesignQuote $record): bool => $record->status !== 'draft')
                ->action(function (DesignQuote $record): void {
                    $quotes = app(DesignQuotes::class);
                    $quotes->authorizeStaff();
                    app(OrderConfirmationEmails::class)->recordQuoteUpdate($record->fresh());
                    Notification::make()->success()->title('Correo pendiente de envío')->send();
                }),
            Action::make('reviewQuote')->label('Marcar en revisión')
                ->visible(fn (DesignQuote $record): bool => $record->origin === 'design' && in_array($record->status, ['requested', 'quoted'], true))
                ->requiresConfirmation()->action(fn (DesignQuote $record) => app(DesignQuotes::class)->changeStatus($record, 'reviewing')),
            Action::make('closeQuote')->label('Cerrar solicitud')->color('danger')
                ->visible(fn (DesignQuote $record): bool => $record->origin === 'design' && in_array($record->status, ['requested', 'reviewing', 'quoted'], true))
                ->requiresConfirmation()->action(fn (DesignQuote $record) => app(DesignQuotes::class)->changeStatus($record, 'closed')),
            Action::make('viewOrder')->label('Ver pedido')->visible(fn (DesignQuote $record): bool => $record->order_id !== null)
                ->url(fn (DesignQuote $record): string => ManageOrder::getUrl(['record' => $record->order_id])),
        ])->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ManageDesignQuotes::route('/')];
    }
}
