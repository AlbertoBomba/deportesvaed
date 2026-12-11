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
            'title' => 'Equipaciones deportivas personalizadas en Toledo | '.config('app.name'),
            'description' => 'Ropa deportiva personalizada para escuelas y clubes de pádel y otros deportes en la provincia de Toledo. Atención personal desde La Puebla de Montalbán.',
            'canonical' => route('home'),
        ]);
    }
}
