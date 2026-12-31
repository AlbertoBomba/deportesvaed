<?php

namespace App\Livewire\Components;

use App\Models\DesignQuote;
use App\Support\CartQuotes;
use App\Support\MinimumOrder;
use App\Support\StorefrontCatalog;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Lunar\Exceptions\Carts\CartException;
use Lunar\Facades\CartSession;
use Lunar\Models\ProductVariant;

class QuoteRequest extends Component
{
    protected $listeners = [
        'add-to-cart' => '$refresh',
        'cartUpdated' => '$refresh',
    ];

    #[Locked]
    public ?ProductVariant $purchasable = null;

    #[Locked]
    public ?int $submittedQuoteId = null;

    public bool $formVisible = false;

    public string $quoteName = '';

    public string $quoteEmail = '';

    public string $quotePhone = '';

    public $quantity = 1;

    public function requestQuote(CartQuotes $quotes): void
    {
        if ($this->submittedQuoteId) {
            $this->redirect(DesignQuote::query()->findOrFail($this->submittedQuoteId)->customerUrl());

            return;
        }
        $this->resetValidation();
        $data = $this->validate([
            'quoteName' => ['required', 'string', 'max:255', 'not_regex:/^\s*$/u'],
            'quoteEmail' => ['required', 'email', 'max:255'],
            'quotePhone' => ['required', 'string', 'max:50', 'not_regex:/^\s*$/u'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10000'],
        ], [
            'quoteName.*' => 'Introduce tu nombre (máximo 255 caracteres).',
            'quoteEmail.*' => 'Introduce un correo electrónico válido.',
            'quotePhone.*' => 'Introduce tu teléfono (máximo 50 caracteres).',
            'quantity.*' => 'Introduce entre 1 y 10000 unidades.',
        ]);

        try {
            if ($this->purchasable) {
                $quote = $quotes->fromProduct($this->purchasable, (int) $data['quantity'], $data['quoteName'], $data['quoteEmail'], $data['quotePhone'] ?? '');
            } else {
                $cart = CartSession::current();
                abort_unless($cart, 404);
                $quote = $quotes->fromCart($cart, $data['quoteName'], $data['quoteEmail'], $data['quotePhone'] ?? '');
                CartSession::forget(delete: false);
                $this->dispatch('cartUpdated');
            }
        } catch (CartException $exception) {
            $this->addError('quoteRequest', $exception->getMessage());

            return;
        }

        $this->submittedQuoteId = $quote->id;
        $this->redirect($quote->customerUrl());
    }

    public function render(): View
    {
        $cart = $this->purchasable ? null : CartSession::current();
        $quantity = filter_var($this->quantity, FILTER_VALIDATE_INT);
        $priceAvailable = ! $this->purchasable || ($quantity !== false && $quantity >= 1 && $quantity <= 10000
            && StorefrontCatalog::price($this->purchasable, $quantity));
        if ($this->purchasable && $priceAvailable) {
            $cart = app(CartQuotes::class)->productCart($this->purchasable, $quantity);
        }

        return view('livewire.components.quote-request', [
            'remaining' => $priceAvailable ? MinimumOrder::remaining($cart) : null,
        ]);
    }
}
