<?php

namespace App\Support;

use App\Models\DesignQuote;
use Filament\Actions\Action;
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
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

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
            ])->columns(3),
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
                ->visible(fn (DesignQuote $record): bool => $record->origin === 'manual')
                ->url(fn (DesignQuote $record): string => URL::signedRoute('design-quotes.payment-status', ['quotation' => $record->id]))
                ->openUrlInNewTab(),
            Action::make('viewManualPayments')->label('Detalle de pagos')->icon('heroicon-o-banknotes')
                ->visible(fn (DesignQuote $record): bool => $record->origin === 'manual' && $record->payment_method !== null)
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
                ->visible(fn (DesignQuote $record): bool => $record->origin === 'design')
                ->modalHeading(fn (DesignQuote $record): string => 'Solicitud #'.$record->id)
                ->modalContent(function (DesignQuote $record) {
                    app(DesignQuotes::class)->authorizeStaff();

                    return view('design-quotes.admin-details', ['quote' => $record]);
                })->modalSubmitAction(false)->modalCancelActionLabel('Cerrar'),
            Action::make('editManualDraft')->label('Editar borrador')
                ->visible(fn (DesignQuote $record): bool => $record->origin === 'manual' && $record->status === 'draft')
                ->fillForm(fn (DesignQuote $record): array => [
                    'name' => $record->name, 'email' => $record->email, 'phone' => $record->phone,
                    'message' => $record->message,
                    'vat_percent' => number_format($record->vat_basis_points / 100, 2, '.', ''),
                    'shipping_amount' => number_format($record->shipping_amount / 100, 2, '.', ''),
                    'items' => collect($record->garments)->map(fn (array $item): array => [
                        'variant_id' => $item['variant_id'], 'quantity' => $item['quantity'],
                        'unit_price' => number_format($item['unit_price'] / 100, 2, '.', ''),
                    ])->all(),
                ])->schema(self::manualDraftSchema())
                ->action(function (DesignQuote $record, array $data): void {
                    app(ManualQuoteDrafts::class)->save($data, $record);
                    Notification::make()->success()->title('Borrador actualizado')->send();
                }),
            Action::make('sendManualQuote')->label('Enviar presupuesto')->requiresConfirmation()
                ->visible(fn (DesignQuote $record): bool => $record->origin === 'manual' && $record->status === 'draft')
                ->action(function (DesignQuote $record, Action $action): void {
                    $record = app(ManualQuotePayments::class)->issue($record);
                    try {
                        app(DesignQuotes::class)->sendUpdate($record);
                    } catch (TransportExceptionInterface $exception) {
                        report($exception);
                        Notification::make()->danger()->title('Presupuesto guardado, correo no enviado')
                            ->body('Revisa la configuración y utiliza «Reenviar correo».')->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title('Correo aceptado por el servidor de envío')->send();
                }),
            Action::make('markSharePaid')->label('Marcar participación pagada')
                ->visible(fn (DesignQuote $record): bool => $record->origin === 'manual'
                    && $record->payment_method === 'shared' && $record->status === 'collecting')
                ->schema([
                    Select::make('share_id')->label('Participante')->required()
                        ->options(fn (DesignQuote $record): array => DB::table('manual_quote_shares')
                            ->where('design_quote_id', $record->id)->whereNull('paid_at')->orderBy('id')
                            ->get()->mapWithKeys(fn ($share): array => [
                                $share->id => $share->participant.' — '.number_format($share->amount / 100, 2, ',', '.').' €',
                            ])->all()),
                ])->requiresConfirmation()->action(function (DesignQuote $record, array $data): void {
                    app(ManualQuotePayments::class)->markManual($record, (int) $data['share_id']);
                    if ($record->fresh()->status === 'payment_review') {
                        Notification::make()->warning()->title('Pago registrado; presupuesto pendiente de revisión')->send();
                    } else {
                        Notification::make()->success()->title('Pago manual registrado')->send();
                    }
                }),
            Action::make('downloadDesign')->label('Descargar diseño')
                ->visible(fn (DesignQuote $record): bool => $record->origin === 'design')->schema([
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
                ])->action(function (DesignQuote $record, array $data, Action $action): void {
                    $quotes = app(DesignQuotes::class);
                    $record = $quotes->issue($record, $data);
                    try {
                        $quotes->sendUpdate($record);
                    } catch (TransportExceptionInterface $exception) {
                        report($exception);
                        Notification::make()->danger()->title('Presupuesto guardado, correo no enviado')
                            ->body('El presupuesto ya está disponible en el enlace privado. Revisa el correo y utiliza «Reenviar correo».')->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title('Correo aceptado por el servidor de envío')->send();
                }),
            Action::make('resendQuote')->label('Reenviar correo')->requiresConfirmation()
                ->visible(fn (DesignQuote $record): bool => $record->status !== 'draft')
                ->action(function (DesignQuote $record, Action $action): void {
                    $quotes = app(DesignQuotes::class);
                    $quotes->authorizeStaff();
                    try {
                        $quotes->sendUpdate($record->fresh());
                    } catch (TransportExceptionInterface $exception) {
                        report($exception);
                        Notification::make()->danger()->title('No se ha podido enviar el correo')->body('Revisa la configuración de correo y vuelve a intentarlo.')->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title('Correo aceptado por el servidor de envío')->send();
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
