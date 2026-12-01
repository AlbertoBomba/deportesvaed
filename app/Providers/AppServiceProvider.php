<?php

namespace App\Providers;

use Filament\Panel;
use Illuminate\Support\ServiceProvider;
// 1. AÑADE ESTA LÍNEA:
use Lunar\Admin\Support\Facades\LunarPanel;
use Lunar\Shipping\ShippingPlugin;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // 2. AÑADE ESTA LÍNEA:
        LunarPanel::panel(fn (Panel $panel) => $panel->plugin(ShippingPlugin::make()))->register();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
