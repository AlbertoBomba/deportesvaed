<?php

namespace App\Livewire\Admin;

use App\Support\PurchaseCost;
use Filament\Actions\Action;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Lunar\Admin\Events\ProductVariantOptionsUpdated;
use Lunar\Admin\Filament\Resources\ProductResource\Widgets\ProductOptionsWidget;
use Lunar\Models\Currency;
use RuntimeException;
use Throwable;

class ProductVariantsWidget extends ProductOptionsWidget
{
    protected string $view = 'livewire.admin.product-variants-widget';

    public function boot(): void
    {
        abort_unless(Auth::guard('staff')->user()?->can('catalog:manage-products'), 403);
    }

    public function mapVariantPermutations($fillMissing = true): void
    {
        $previousCosts = collect($this->variants)->mapWithKeys(
            fn (array $variant): array => [json_encode($variant['values']) => $variant['purchase_cost'] ?? null],
        );
        parent::mapVariantPermutations($fillMissing);

        $costs = DB::table('variant_purchase_costs')
            ->whereIn('variant_id', collect($this->variants)->pluck('variant_id')->filter())
            ->pluck('cost', 'variant_id');

        foreach ($this->variants as $index => $variant) {
            $key = json_encode($variant['values']);
            $storedCost = $costs->get($variant['variant_id']);
            $this->variants[$index]['purchase_cost'] = $previousCosts->has($key)
                ? $previousCosts->get($key)
                : PurchaseCost::format($storedCost === null ? null : (int) $storedCost);
        }
    }

    public function marginFor(int $index): ?string
    {
        return PurchaseCost::margin(
            $this->variants[$index]['price'] ?? null,
            $this->variants[$index]['purchase_cost'] ?? null,
        );
    }

    public function saveVariantsAction(): Action
    {
        $action = parent::saveVariantsAction();
        $saveVariants = $action->getActionFunction();

        if ($saveVariants === null) {
            throw new RuntimeException('No se ha podido configurar el guardado de variantes.');
        }

        return $action
            ->databaseTransaction()
            ->action(function () use ($saveVariants): void {
                $level = DB::transactionLevel();

                try {
                    $this->ensureVariantsHaveBasePrices();
                    $saveVariants();
                } catch (Throwable $exception) {
                    if (DB::transactionLevel() > $level) {
                        DB::rollBack($level);
                    }

                    throw $exception;
                }
            })
            ->before(function (): void {
                $this->validate([
                    'variants.*.purchase_cost' => PurchaseCost::RULES,
                ], [
                    'variants.*.purchase_cost.regex' => 'Introduce un precio válido, con un máximo de dos decimales.',
                ]);

                $ids = collect($this->variants)->flatMap(
                    fn (array $variant): array => [$variant['variant_id'] ?? null, $variant['copied_id'] ?? null],
                )->filter()->unique()->values();
                abort_unless($this->record->variants()->whereIn('id', $ids)->count() === $ids->count(), 403);
            })
            ->after(function (): void {
                foreach ($this->variants as $variant) {
                    PurchaseCost::save($variant['variant_id'], $variant['purchase_cost'] ?? null);
                }

                DB::afterCommit(fn () => ProductVariantOptionsUpdated::dispatch($this->record));
            });
    }

    private function ensureVariantsHaveBasePrices(): void
    {
        $variantsWithoutPrices = $this->record->variants()
            ->whereDoesntHave('basePrices')
            ->get();

        if ($variantsWithoutPrices->isEmpty()) {
            return;
        }

        $currency = Currency::getDefault();

        if ($currency === null) {
            throw new RuntimeException('No hay una moneda predeterminada configurada para crear el precio de venta.');
        }

        foreach ($variantsWithoutPrices as $variant) {
            $variant->prices()->create([
                'currency_id' => $currency->id,
                'price' => 0,
                'compare_price' => 0,
                'min_quantity' => 1,
                'customer_group_id' => null,
            ]);
        }
    }
}
