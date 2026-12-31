<?php

namespace App\Livewire\Components;

use App\Livewire\CategoryLandingPage;
use App\Support\StorefrontCatalog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Component;
use Lunar\Models\Collection as StoreCollection;

class Navigation extends Component
{
    /**
     * The search term for the search input.
     *
     * @var string
     */
    public $term = null;

    /**
     * {@inheritDoc}
     */
    protected $queryString = [
        'term',
    ];

    /**
     * Return the collections in a tree.
     */
    public function getCollectionsProperty(): Collection
    {
        return StorefrontCatalog::collections()->with('thumbnail')->orderBy('_lft')->orderBy('id')->get();
    }

    public function getMenuCollectionsProperty(): array
    {
        $item = fn (StoreCollection $collection): array => [
            'id' => $collection->id,
            'name' => (string) $collection->translateAttribute('name'),
            'url' => route('collection.view', $collection->defaultUrl->slug),
            'image' => $collection->thumbnail?->getAvailableUrl(['large', 'medium'])
                ?? CategoryLandingPage::imageFor(Str::slug((string) $collection->translateAttribute('name'))),
        ];

        return $this->collections->whereNull('parent_id')->map(fn (StoreCollection $root): array => [
            ...$item($root),
            'children' => $this->collections->where('parent_id', $root->id)->map($item)->values()->all(),
        ])->values()->all();
    }

    public function render(): View
    {
        return view('livewire.components.navigation');
    }
}
