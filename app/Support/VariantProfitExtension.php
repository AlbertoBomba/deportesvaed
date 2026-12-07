<?php

namespace App\Support;

use App\Livewire\Admin\VariantProfit;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Schema;
use Lunar\Admin\Support\Extending\BaseExtension;

class VariantProfitExtension extends BaseExtension
{
    public function extendForm(Schema $schema): Schema
    {
        return $schema->components([
            ...$schema->getComponents(withHidden: true),
            Livewire::make(VariantProfit::class, [
                'variantId' => $this->caller->getOwnerRecord()->id,
            ]),
        ]);
    }
}
