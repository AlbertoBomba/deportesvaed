<?php

namespace App\Livewire;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

trait WithProductPagination
{
    use WithPagination;

    #[Url]
    public string $perPage = '12';

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    protected function paginateProducts(Builder $query): LengthAwarePaginator
    {
        abort_unless(in_array($this->perPage, ['12', '24', '48', 'all'], true), 422, 'Elige 12, 24, 48 o Todos.');

        return $query->paginate(
            $this->perPage === 'all' ? fn (int $total): int => max(1, $total) : (int) $this->perPage,
            page: $this->perPage === 'all' ? 1 : null,
        );
    }
}
