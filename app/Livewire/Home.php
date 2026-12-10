<?php

namespace App\Livewire;

use App\Support\StorefrontCatalog;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Component;
use Lunar\Models\Collection;

class Home extends Component
{
    public function render(): View
    {
        return view('livewire.home', [
            'products' => StorefrontCatalog::products()->latest('id')->limit(12)->get(),
            'collections' => StorefrontCatalog::collections()->get()
                ->keyBy(fn (Collection $collection): string => Str::slug((string) $collection->translateAttribute('name'))),
        ])->layout('layouts.storefront');
    }
}
