<?php

namespace App\Providers;

use App\Support\DesignQuoteResource;
use App\Support\OrderPersonalizationExtension;
use App\Support\StorefrontAttributeData;
use Filament\Panel;
use Illuminate\Support\ServiceProvider;
// 1. AÑADE ESTA LÍNEA:
use Lunar\Admin\Filament\Resources\OrderResource\Pages\Components\OrderItemsTable;
use Lunar\Admin\Support\Facades\LunarPanel;
use Lunar\Shipping\ShippingPlugin;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped('lunar-attribute-data', fn () => new StorefrontAttributeData);

        // 2. AÑADE ESTA LÍNEA:
        LunarPanel::extensions([OrderItemsTable::class => OrderPersonalizationExtension::class])
            ->panel(fn (Panel $panel) => $panel->plugin(ShippingPlugin::make())->resources([DesignQuoteResource::class]))->register();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
