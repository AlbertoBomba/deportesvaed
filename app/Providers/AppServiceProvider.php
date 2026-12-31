<?php

namespace App\Providers;

use App\Observers\OrderConfirmationObserver;
use App\Support\CaseStudyResource;
use App\Support\DesignQuoteResource;
use App\Support\JimSportsProductsExtension;
use App\Support\JimSportsProductStatusExtension;
use App\Support\NewsletterSubscriptionResource;
use App\Support\OrderPersonalizationExtension;
use App\Support\OrderStatusEmails;
use App\Support\ProductVariantsExtension;
use App\Support\StorefrontAttributeData;
use App\Support\VariantProfitExtension;
use Filament\Panel;
use Illuminate\Database\Eloquent\Collection;
// 1. AÑADE ESTA LÍNEA:
use Illuminate\Support\ServiceProvider;
use Lunar\Admin\Filament\Resources\OrderResource\Pages\Components\OrderItemsTable;
use Lunar\Admin\Filament\Resources\ProductResource;
use Lunar\Admin\Filament\Resources\ProductResource\Pages\EditProduct;
use Lunar\Admin\Filament\Resources\ProductResource\Pages\ListProducts;
use Lunar\Admin\Filament\Resources\ProductResource\Pages\ManageProductPricing;
use Lunar\Admin\Filament\Resources\ProductResource\Pages\ManageProductVariants;
use Lunar\Admin\Filament\Resources\ProductVariantResource\Pages\ManageVariantPricing;
use Lunar\Admin\Support\Actions\Orders\UpdateStatusAction;
use Lunar\Admin\Support\Actions\Orders\UpdateStatusBulkAction;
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
            ListProducts::class => JimSportsProductsExtension::class,
            EditProduct::class => JimSportsProductStatusExtension::class,
            ProductResource::class => JimSportsProductsExtension::class,
            ManageProductPricing::class => VariantProfitExtension::class,
            ManageVariantPricing::class => VariantProfitExtension::class,
        ])
            ->panel(fn (Panel $panel) => $panel->plugin(ShippingPlugin::make())->resources([
                DesignQuoteResource::class, CaseStudyResource::class, NewsletterSubscriptionResource::class,
            ])->databaseNotifications())->register();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Order::observe(OrderConfirmationObserver::class);
        UpdateStatusAction::configureUsing(function (UpdateStatusAction $action): void {
            $action->schema(OrderStatusEmails::schema(false))
                ->action(fn (Order $record, array $data) => OrderStatusEmails::update(new Collection([$record]), $data, false));
        }, isImportant: true);
        UpdateStatusBulkAction::configureUsing(function (UpdateStatusBulkAction $action): void {
            $action->schema(OrderStatusEmails::schema(true))
                ->action(fn (Collection $records, array $data) => OrderStatusEmails::update($records, $data, true));
        }, isImportant: true);
    }
}
