<?php

namespace App\Models;

use Database\Factories\DesignQuoteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
        'accepted' => 'Aceptado',
        'rejected' => 'Rechazado por el cliente',
        'closed' => 'Cerrado',
    ];

    protected $guarded = ['id'];

    protected $hidden = ['token', 'images'];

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

    public function formattedTotal(): string
    {
        return number_format($this->total_amount / 100, 2, ',', '.').' €';
    }
}
