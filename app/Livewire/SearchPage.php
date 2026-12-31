<?php

namespace App\Livewire;

use App\Support\StorefrontCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Lunar\Models\Language;

class SearchPage extends Component
{
    use WithPagination;

    #[Url]
    public string $term = '';

    public function updatedTerm(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $this->validate(['term' => ['string', 'max:200']]);
        $term = trim($this->term);

        return view('livewire.search-page', [
            'results' => StorefrontCatalog::products()
                ->when($term !== '', function (Builder $query) use ($term): void {
                    $languages = Language::query()->pluck('code')->all();
                    $collections = StorefrontCatalog::collections()
                        ->select('id')
                        ->where(function (Builder $query) use ($term, $languages): void {
                            $this->whereNameMatches($query, $term, $languages);
                            $slug = Str::slug($term);

                            if ($slug !== '') {
                                $query->orWhereHas('urls', fn (Builder $query) => $query
                                    ->whereLike('slug', '%'.$slug.'%'));
                            }
                        });

                    $query->where(function (Builder $query) use ($term, $languages, $collections): void {
                        $this->whereNameMatches($query, $term, $languages);
                        $query->orWhereHas('variants', fn (Builder $query) => $query
                            ->whereRaw('LOWER(sku) LIKE ?', ['%'.mb_strtolower($term).'%']))
                            ->orWhereHas('collections', fn (Builder $query) => $query
                                ->whereIn($query->getModel()->getQualifiedKeyName(), $collections));
                    });
                })
                ->orderBy('id')
                ->paginate(24),
        ])->layout('layouts.storefront', [
            'title' => ($term !== '' ? 'Resultados para '.$term : 'La colección').' | '.config('app.name'),
            'description' => $term !== ''
                ? 'Consulta los resultados de la búsqueda «'.$term.'» en '.config('app.name').'.'
                : 'Explora toda la equipación deportiva disponible en '.config('app.name').'.',
            'canonical' => route('search.view'),
            'robots' => 'noindex, follow',
        ]);
    }

    /**
     * @param  array<int, string>  $languages
     */
    private function whereNameMatches(Builder $query, string $term, array $languages): void
    {
        $grammar = $query->getQuery()->getGrammar();
        $pattern = '%'.mb_strtolower($term).'%';
        $column = $grammar->wrap('attribute_data->name->value');

        $query->where(function (Builder $query) use ($languages, $grammar, $pattern, $column): void {
            $query->where(function (Builder $query) use ($languages, $pattern, $column): void {
                $query->whereRaw('LOWER('.$column.') LIKE ?', [$pattern]);
                foreach ($languages as $language) {
                    $query->whereNull('attribute_data->name->value->'.$language);
                }
            });
            foreach ($languages as $language) {
                $column = $grammar->wrap('attribute_data->name->value->'.$language);
                $query->orWhereRaw('LOWER('.$column.') LIKE ?', [$pattern]);
            }
        });
    }
}
