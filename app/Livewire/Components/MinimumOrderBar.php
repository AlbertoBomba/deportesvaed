<?php

namespace App\Livewire\Components;

use App\Support\MinimumOrder;
use Illuminate\View\View;
use Livewire\Component;
use Lunar\Facades\CartSession;

class MinimumOrderBar extends Component
{
    protected $listeners = [
        'add-to-cart' => '$refresh',
        'cartUpdated' => '$refresh',
    ];

    public function render(): View
    {
        $cart = CartSession::current();
        $minimum = MinimumOrder::amount($cart);
        $remaining = MinimumOrder::remaining($cart);

        return view('livewire.components.minimum-order-bar', [
            'minimum' => $minimum,
            'remaining' => $remaining,
            'progress' => $minimum->value > 0 ? 100 * ($minimum->value - $remaining->value) / $minimum->value : 100,
        ]);
    }
}
