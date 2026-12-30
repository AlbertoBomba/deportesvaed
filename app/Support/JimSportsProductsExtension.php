<?php

namespace App\Support;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Lunar\Admin\Support\Extending\ResourceExtension;
use Lunar\Models\Language;
use Lunar\Models\Product;
use Lunar\Models\ProductType;
use Lunar\Models\ProductVariant;
use RuntimeException;

class JimSportsProductsExtension extends ResourceExtension
{
    public function extendTable(Table $table): Table
    {
        $table->getColumn('attribute_data.name')->searchable([
            'attribute_data.name.value',
            ...Language::query()->pluck('code')->map(fn (string $code): string => 'attribute_data.name.value.'.$code)->all(),
        ])->forceSearchCaseInsensitive();

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withExists([
                'variants as jim_sports_supplier' => fn (Builder $variants): Builder => $variants->whereIn(
                    (new ProductVariant)->qualifyColumn('id'),
                    DB::table('jim_sports_variant_links')->select('variant_id'),
                ),
            ]))
            ->pushColumns([
                TextColumn::make('jim_sports_supplier')->label('Proveedor sincronizado')
                    ->state(fn (Product $record): string => $record->jim_sports_supplier ? 'Jim Sports' : 'Sin asignar')
                    ->badge(),
            ]);
    }

    public function headerActions(array $actions): array
    {
        $actions[] = Action::make('importJimSports')
            ->label('Importar de Jim Sports')
            ->icon('heroicon-o-arrow-down-tray')
            ->visible(fn (): bool => (bool) Auth::guard('staff')->user()?->can('catalog:manage-products'))
            ->modalDescription('Selecciona una categoría y un producto. Se importará como borrador sin precio de venta; revísalo antes de publicarlo.')
            ->schema([
                Select::make('category_id')->label('Categoría de Jim Sports')->searchable()->required()->live()
                    ->options(function (): array {
                        try {
                            $categories = app(JimSportsClient::class)->get('categories', 3600);
                        } catch (HttpClientException|RuntimeException $exception) {
                            self::notifyFailure($exception);

                            return [];
                        }

                        return collect($categories)->mapWithKeys(fn (array $category): array => [
                            $category['id'] => ($category['name']['es-ES'] ?? 'Categoría').' ('.$category['id'].')',
                        ])->all();
                    })
                    ->afterStateUpdated(function (Set $set): void {
                        $set('page', 1);
                        $set('product_id', null);
                    }),
                TextInput::make('page')->label('Página de resultados')->integer()->minValue(1)->maxValue(10000)
                    ->default(1)->required()->live(onBlur: true)
                    ->helperText('Cada página contiene hasta cinco productos.')
                    ->afterStateUpdated(fn (Set $set) => $set('product_id', null)),
                Select::make('product_id')->label('Producto')->required()->searchable()
                    ->options(function (Get $get): array {
                        $category = $get('category_id');
                        $page = $get('page');
                        if (! $category || ! is_numeric($page) || (int) $page < 1) {
                            return [];
                        }

                        try {
                            return app(JimSportsClient::class)->categoryProducts((int) $category, (int) $page);
                        } catch (HttpClientException|RuntimeException $exception) {
                            self::notifyFailure($exception);

                            return [];
                        }
                    }),
                Select::make('product_type_id')->label('Tipo de producto en la tienda')->required()
                    ->options(fn (): array => ProductType::query()->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->action(function (array $data): void {
                abort_unless(Auth::guard('staff')->user()?->can('catalog:manage-products'), 403);
                try {
                    $category = app(JimSportsClient::class)->get('category/'.(int) $data['category_id'], 3600);
                    if (! in_array((int) $data['product_id'], $category['products'] ?? [], true)) {
                        throw new RuntimeException('El producto seleccionado no pertenece a la categoría.');
                    }
                    app(JimSportsImport::class)->import((int) $data['product_id'], (int) $data['product_type_id']);
                } catch (HttpClientException|RuntimeException $exception) {
                    self::notifyFailure($exception);

                    return;
                }
                Notification::make()->success()
                    ->title('Producto importado como borrador')
                    ->body('Configura los precios de venta y revisa el producto antes de publicarlo.')
                    ->send();
            });

        return $actions;
    }

    private static function notifyFailure(HttpClientException|RuntimeException $exception): void
    {
        report($exception);
        Notification::make()->danger()->title('No se ha podido completar la operación con Jim Sports')
            ->body(get_class($exception) === RuntimeException::class
                ? $exception->getMessage()
                : 'Revisa la configuración y los registros para conocer el motivo.')
            ->send();
    }
}
