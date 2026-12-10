<?php

namespace App\Livewire;

use App\Support\StorefrontCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Lunar\Models\Collection;

class CategoryLandingPage extends Component
{
    private const CATEGORIES = [
        'futbol' => [
            'name' => 'Fútbol',
            'title' => 'Equipación y ropa de fútbol',
            'description' => 'Descubre nuestra selección de ropa y equipación de fútbol para entrenar y disfrutar de cada partido.',
            'image' => 'images/category-football-pexels-38259022.jpg',
        ],
        'padel' => [
            'name' => 'Pádel',
            'title' => 'Ropa y equipación de pádel',
            'description' => 'Descubre nuestra selección de ropa y equipación de pádel para moverte con libertad en cada punto.',
            'image' => 'images/category-padel-pexels-35248374.jpg',
        ],
        'atletismo' => [
            'name' => 'Atletismo',
            'title' => 'Ropa y equipación de atletismo',
            'description' => 'Descubre nuestra selección de ropa y equipación de atletismo para entrenar y avanzar a tu propio ritmo.',
            'image' => 'images/category-athletics-pexels-8533790.jpg',
        ],
        'baloncesto' => [
            'name' => 'Baloncesto',
            'title' => 'Ropa y equipación de baloncesto',
            'description' => 'Descubre nuestra selección de ropa y equipación de baloncesto para entrenar y disfrutar de la pista.',
            'image' => 'images/category-basketball-pexels-974498.jpg',
        ],
        'personalizacion' => [
            'name' => 'Personalización',
            'title' => 'Equipación deportiva personalizada',
            'description' => 'Descubre nuestra selección de equipación deportiva personalizable y dale identidad a tu equipo.',
            'image' => 'images/category-customization-pexels-33650428.jpg',
        ],
    ];

    #[Locked]
    public string $category;

    public function mount(string $category): void
    {
        abort_unless(isset(self::CATEGORIES[$category]), 404);

        $this->category = $category;
    }

    public function render(): View
    {
        $content = self::CATEGORIES[$this->category];
        $collection = StorefrontCatalog::collections()->get()
            ->keyBy(fn (Collection $collection): string => Str::slug((string) $collection->translateAttribute('name')))
            ->get($this->category);

        $products = $collection
            ? StorefrontCatalog::products()
                ->whereHas('collections', fn (Builder $query) => $query->whereKey($collection->id))
                ->latest('id')
                ->limit(4)
                ->get()
            : collect();

        return view('livewire.category-landing-page', compact('content', 'collection', 'products'))
            ->layout('layouts.storefront', ['description' => $content['description']])
            ->title($content['title'].' | '.config('app.name'));
    }
}
