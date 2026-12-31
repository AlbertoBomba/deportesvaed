<?php

namespace App\Models;

use Database\Factories\DesignQuoteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Lunar\Models\Order;
use Lunar\Models\Product;

class DesignQuote extends Model
{
    /** @use HasFactory<DesignQuoteFactory> */
    use HasFactory;

    public const STATUSES = [
        'draft' => 'Borrador',
        'requested' => 'Solicitud recibida',
        'reviewing' => 'En revisión',
        'quoted' => 'Presupuesto disponible',
        'collecting' => 'Pendiente de pagos',
        'payment_review' => 'Pagos en revisión',
        'accepted' => 'Aceptado',
        'rejected' => 'Rechazado por el cliente',
        'closed' => 'Cerrado',
    ];

    protected $guarded = ['id'];

    protected $hidden = ['token', 'images', 'payment_address'];

    protected function casts(): array
    {
        return [
            'garments' => 'array',
            'images' => 'array',
            'total_amount' => 'integer',
            'shipping_amount' => 'integer',
            'vat_basis_points' => 'integer',
            'revision' => 'integer',
            'offered_at' => 'datetime',
            'emailed_at' => 'datetime',
            'accepted_at' => 'datetime',
            'payment_address' => 'array',
            'payment_deadline' => 'datetime',
            'payment_review_notified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DesignQuote $quote): void {
            $quote->token = Str::random(64);
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::modelClass());
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::modelClass());
    }

    public function customerUrl(): string
    {
        return route('design-quotes.show', ['quotation' => $this->token]);
    }

    public function acceptanceDeadline(): ?Carbon
    {
        return $this->offered_at?->copy()->addDays(7);
    }

    public function offerHasExpired(): bool
    {
        $deadline = $this->acceptanceDeadline();

        return $this->status === 'quoted' && (! $deadline || $deadline->lte(now()));
    }

    public function formattedTotal(): string
    {
        return number_format($this->total_amount / 100, 2, ',', '.').' €';
    }
}
