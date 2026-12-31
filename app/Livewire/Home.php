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
            'products' => StorefrontCatalog::products()->inRandomOrder()->limit(6)->get(),
        ])->layout('layouts.storefront', [
            'title' => 'Proveedor de Material Deportivo y Ropa Deportiva al por Mayor en Toledo | '.config('app.name'),
            'description' => config('app.name').' Distribuidor de ropa y material deportivo para clubes, colegios y deportistas. Equipaciones personalizadas con dorsal en Toledo',
            'canonical' => route('home'),
        ]);
    }
}
