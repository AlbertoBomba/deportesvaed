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
    use WithProductFilters;

    private const CATEGORIES = [
        'futbol' => [
            'name' => 'Fútbol',
            'title' => 'Equipación y ropa de fútbol',
            'description' => 'Descubre nuestra selección de ropa y equipación de fútbol para entrenar y disfrutar de cada partido.',
            'image' => 'images/category-football-pexels-38259022.jpg',
        ],
        'padel' => [
            'name' => 'Pádel',
            'title' => 'Ropa de pádel personalizada en Toledo',
            'description' => 'Equipación de pádel personalizada para escuelas y clubes de toda la provincia de Toledo, con atención personal para tu proyecto.',
            'image' => 'images/category-padel-pexels-35248374.jpg',
            'local_description' => 'Desde La Puebla de Montalbán atendemos a escuelas y clubes de pádel de toda la provincia de Toledo. Te ayudamos a elegir ropa personalizable para que tu equipo tenga una imagen propia, con atención por teléfono, videollamada o reuniones presenciales.',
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
        'balonmano' => [
            'name' => 'Balonmano',
            'title' => 'Ropa y equipación de balonmano',
            'description' => 'Descubre nuestra selección de ropa, balones y equipación de balonmano para entrenar y competir en equipo.',
            'image' => 'images/category-handball-pexels-25048041.jpg',
        ],
        'running' => [
            'name' => 'Running',
            'title' => 'Ropa y equipación de running',
            'description' => 'Descubre nuestra selección de ropa y equipación de running para entrenar y disfrutar de cada kilómetro.',
            'image' => 'images/running-editorial.jpg',
        ],
        'voleibol' => [
            'name' => 'Voleibol',
            'title' => 'Ropa y equipación de voleibol',
            'description' => 'Descubre nuestra selección de ropa, balones y equipación de voleibol para cada entrenamiento y partido.',
            'image' => 'images/category-volleyball-pexels-30290766.jpg',
        ],
        'personalizacion' => [
            'name' => 'Personalización',
            'title' => 'Equipación deportiva personalizada en Toledo',
            'description' => 'Ropa deportiva personalizable para escuelas y clubes de pádel y otros deportes en toda la provincia de Toledo.',
            'image' => 'images/category-customization-pexels-33650428.jpg',
            'local_description' => 'Trabajamos desde La Puebla de Montalbán con escuelas deportivas y clubes de la provincia de Toledo. Cuéntanos lo que necesita tu equipo y recibe atención personalizada por teléfono, videollamada o reuniones presenciales.',
        ],
    ];

    #[Locked]
    public string $category;

    public static function imageFor(string $category): ?string
    {
        return isset(self::CATEGORIES[$category]) ? asset(self::CATEGORIES[$category]['image']) : null;
    }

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

        return view('livewire.category-landing-page', [
            'content' => $content,
            'collection' => $collection,
            'faqs' => config('category_faqs.'.$this->category, []),
            ...$this->productListingData(StorefrontCatalog::products()
                ->whereHas('collections', fn (Builder $query) => $query->whereKey($collection?->id))),
        ])->layout('layouts.storefront', [
            'title' => $content['title'].' | '.config('app.name'),
            'description' => $content['description'],
            'canonical' => route('category.view', $this->category),
        ])->title($content['title'].' | '.config('app.name'));
    }
}
