<?php

namespace App\Providers;

use App\Observers\OrderConfirmationObserver;
use App\Support\DesignQuoteResource;
use App\Support\OrderPersonalizationExtension;
use App\Support\ProductVariantsExtension;
use App\Support\StorefrontAttributeData;
use App\Support\VariantProfitExtension;
use Filament\Panel;
use Illuminate\Support\ServiceProvider;
// 1. AÑADE ESTA LÍNEA:
use Lunar\Admin\Filament\Resources\OrderResource\Pages\Components\OrderItemsTable;
use Lunar\Admin\Filament\Resources\ProductResource\Pages\ManageProductPricing;
use Lunar\Admin\Filament\Resources\ProductResource\Pages\ManageProductVariants;
use Lunar\Admin\Filament\Resources\ProductVariantResource\Pages\ManageVariantPricing;
use Lunar\Admin\Support\Facades\LunarPanel;
use Lunar\Models\Order;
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
        LunarPanel::extensions([
            OrderItemsTable::class => OrderPersonalizationExtension::class,
            ManageProductVariants::class => ProductVariantsExtension::class,
            ManageProductPricing::class => VariantProfitExtension::class,
            ManageVariantPricing::class => VariantProfitExtension::class,
        ])
            ->panel(fn (Panel $panel) => $panel->plugin(ShippingPlugin::make())->resources([DesignQuoteResource::class]))->register();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Order::observe(OrderConfirmationObserver::class);
    }
}
