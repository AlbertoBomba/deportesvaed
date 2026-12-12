<?php

namespace App\Livewire;

use App\Support\StorefrontCatalog;
use Illuminate\View\View;
use Livewire\Component;

class Home extends Component
{
    public function render(): View
    {
        return view('livewire.home', [
            'products' => StorefrontCatalog::products()->latest('id')->limit(12)->get(),
        ])->layout('layouts.storefront', [
            'title' => 'Proveedor de Material Deportivo y Ropa Deportiva al por Mayor en Toledo| '.config('app.name'),
            'description' => 'Distribuidor de ropa y material deportivo para clubes, colegios y deportistas. Equipaciones personalizadas con dorsal y precios al por mayor sin IVA.',
            'canonical' => route('home'),
        ]);
    }
}
