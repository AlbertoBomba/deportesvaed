<?php

namespace App\Support;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCaseStudies extends ManageRecords
{
    protected static string $resource = CaseStudyResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Añadir caso de éxito')];
    }
}
