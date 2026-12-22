<?php

namespace App\Support;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ManageDesignQuotes extends ListRecords
{
    protected static string $resource = DesignQuoteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createManualDraft')->label('Crear borrador')
                ->modalDescription('El envío y la aceptación de estos borradores todavía no están disponibles.')
                ->schema(DesignQuoteResource::manualDraftSchema())
                ->action(function (array $data): void {
                    app(ManualQuoteDrafts::class)->save($data);
                    Notification::make()->success()->title('Borrador guardado')->send();
                }),
        ];
    }
}
