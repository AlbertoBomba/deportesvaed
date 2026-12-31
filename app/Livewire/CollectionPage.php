<?php

namespace App\Livewire;

use App\Support\StorefrontCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Component;
use Lunar\Models\Collection;

class CollectionPage extends Component
{
    use WithProductPagination;

    public Collection $collection;

    public function mount(string $slug): void
    {
        $this->collection = StorefrontCatalog::collections()
            ->whereHas('defaultUrl', fn (Builder $query) => $query->where('slug', $slug))
            ->firstOrFail();
    }

    public function render(): View
    {
        abort_unless(StorefrontCatalog::collections()->whereKey($this->collection->id)->exists(), 404);

        return view('livewire.collection-page', [
            'products' => $this->paginateProducts(StorefrontCatalog::products()
                ->whereHas('collections', fn (Builder $query) => $query->whereKey($this->collection->id))
                ->orderBy('id')),
        ])->layout('layouts.storefront', [
            'title' => $this->collection->translateAttribute('name').' | '.config('app.name'),
            'description' => 'Explora '.$this->collection->translateAttribute('name').' y encuentra equipación deportiva disponible en '.config('app.name').'.',
            'canonical' => route('collection.view', $this->collection->defaultUrl->slug),
        ]);
    }
}
