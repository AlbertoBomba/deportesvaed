<?php

namespace App\Support;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Lunar\Admin\Support\Extending\BaseExtension;
use Lunar\Models\OrderLine;
use RuntimeException;

class OrderPersonalizationExtension extends BaseExtension
{
    public function extendOrderLinesTableColumns(array $columns): array
    {
        $columns[] = TextColumn::make('personalization')
            ->label('Personalización')
            ->getStateUsing(fn (OrderLine $record): array => ProductPersonalization::summary(data_get($record->meta, 'personalization', [])))
            ->listWithLineBreaks()
            ->wrap();
        $columns[] = TextColumn::make('design_quote')
            ->label('Diseño presupuestado')
            ->getStateUsing(fn (OrderLine $record): ?string => data_get($record->meta, 'design_quote_id')
                ? 'Presupuesto #'.data_get($record->meta, 'design_quote_id') : null)
            ->url(fn (OrderLine $record): ?string => data_get($record->meta, 'design_quote_id')
                ? DesignQuoteResource::getUrl('index') : null);

        return $columns;
    }

    public function extendTable(Table $table): Table
    {
        return $table->recordActions([
            Action::make('downloadPersonalization')
                ->label('Descargar imagen')
                ->visible(fn (OrderLine $record): bool => $this->canManageOrders() && (bool) $this->files($record))
                ->schema([
                    Select::make('image')->label('Imagen')->options(fn (OrderLine $record): array => $this->files($record))->required(),
                ])
                ->action(function (OrderLine $record, array $data) {
                    $this->authorize();
                    $path = $this->filePath($record, $data['image']);
                    abort_unless(Storage::disk('local')->exists($path), 404);

                    return Storage::disk('local')->download($path, $data['image'].'.'.pathinfo($path, PATHINFO_EXTENSION));
                }),
            Action::make('deletePersonalization')
                ->label('Eliminar imagen')
                ->color('danger')
                ->visible(fn (OrderLine $record): bool => $this->canManageOrders() && $record->order->placed_at !== null && (bool) $this->files($record))
                ->schema([
                    Select::make('image')->label('Imagen')->options(fn (OrderLine $record): array => $this->files($record))->required(),
                ])
                ->requiresConfirmation()
                ->action(function (OrderLine $record, array $data): void {
                    $this->authorize();
                    abort_unless($record->order->placed_at !== null, 409);
                    $path = $this->filePath($record, $data['image']);
                    abort_unless(Storage::disk('local')->exists($path), 404);

                    DB::transaction(function () use ($record, $data, $path): void {
                        $meta = $record->meta->getArrayCopy();
                        unset($meta['personalization']['options'][$data['image']]['file']);
                        $meta['personalization']['options'][$data['image']]['file_deleted'] = true;
                        $record->update(['meta' => $meta]);

                        if (! Storage::disk('local')->delete($path)) {
                            throw new RuntimeException('No se ha podido eliminar la imagen de personalización.');
                        }
                    });
                }),
        ]);
    }

    private function files(OrderLine $record): array
    {
        $files = [];

        foreach (ProductPersonalization::OPTIONS as $key => $option) {
            if ($option['kind'] === 'image' && data_get($record->meta, "personalization.options.{$key}.file")) {
                $files[$key] = $option['zone'].' - '.$option['label'];
            }
        }

        return $files;
    }

    private function filePath(OrderLine $record, string $key): string
    {
        abort_unless(array_key_exists($key, $this->files($record)), 404);
        $path = data_get($record->meta, "personalization.options.{$key}.file");
        abort_unless(is_string($path) && preg_match('/\Apersonalizations\/[a-zA-Z0-9]+\.(jpg|jpeg|png)\z/i', $path), 404);

        return $path;
    }

    private function canManageOrders(): bool
    {
        return (bool) Auth::guard('staff')->user()?->can('sales:manage-orders');
    }

    private function authorize(): void
    {
        abort_unless($this->canManageOrders(), 403);
    }
}
