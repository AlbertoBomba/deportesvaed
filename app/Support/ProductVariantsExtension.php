<?php

namespace App\Support;

use App\Livewire\Admin\ProductVariantsWidget;
use Lunar\Admin\Filament\Resources\ProductResource\Widgets\ProductOptionsWidget;
use Lunar\Admin\Support\Extending\BaseExtension;

class ProductVariantsExtension extends BaseExtension
{
    public function headerWidgets(array $widgets): array
    {
        return array_map(
            fn ($widget) => $widget === ProductOptionsWidget::class ? ProductVariantsWidget::class : $widget,
            $widgets,
        );
    }
}
