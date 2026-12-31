<div {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-3']) }}>
    <label for="products-per-page" class="text-sm font-bold">Productos por página</label>
    <select id="products-per-page" wire:model.live="perPage" class="field w-auto">
        <option value="12">12</option>
        <option value="24">24</option>
        <option value="48">48</option>
        <option value="all">Todos (sin paginación)</option>
    </select>
</div>
