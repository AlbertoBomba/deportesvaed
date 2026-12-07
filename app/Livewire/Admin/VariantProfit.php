<?php

namespace App\Livewire\Admin;

use App\Support\PurchaseCost;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Lunar\Models\ProductVariant;

class VariantProfit extends Component
{
    #[Locked]
    public int $variantId;

    public ?string $purchaseCost = null;

    public function mount(int $variantId): void
    {
        $this->authorizeAccess();
        $variant = ProductVariant::findOrFail($variantId);
        $this->variantId = $variant->id;
        $cost = DB::table('variant_purchase_costs')->where('variant_id', $variant->id)->value('cost');
        $this->purchaseCost = PurchaseCost::format($cost === null ? null : (int) $cost);
    }

    public function saveCost(): void
    {
        $this->authorizeAccess();
        ProductVariant::findOrFail($this->variantId);
        $data = $this->validate([
            'purchaseCost' => PurchaseCost::RULES,
        ], [
            'purchaseCost.regex' => 'Introduce un precio válido, con un máximo de dos decimales.',
        ]);

        PurchaseCost::save($this->variantId, $data['purchaseCost']);

        Notification::make()->title('Precio de compra guardado')->success()->send();
    }

    #[On('refresh-relation-manager')]
    public function refreshPrices(): void {}

    public function render(): View
    {
        $this->authorizeAccess();
        $variant = ProductVariant::findOrFail($this->variantId);
        $cost = DB::table('variant_purchase_costs')->where('variant_id', $variant->id)->value('cost');
        $prices = $variant->prices()
            ->whereHas('currency', fn ($query) => $query->where('code', 'EUR'))
            ->with(['currency', 'customerGroup'])
            ->orderBy('min_quantity')
            ->get()
            ->map(function ($price) use ($cost): array {
                $sale = $price->price->value / $price->currency->factor;

                return [
                    'group' => $price->customerGroup?->name ?? 'Todos los clientes',
                    'quantity' => $price->min_quantity,
                    'price' => $price->price->formatted,
                    'margin' => PurchaseCost::margin($sale, PurchaseCost::format($cost === null ? null : (int) $cost)),
                ];
            });

        return view('livewire.admin.variant-profit', ['prices' => $prices]);
    }

    private function authorizeAccess(): void
    {
        abort_unless(Auth::guard('staff')->user()?->can('catalog:manage-products'), 403);
    }
}
