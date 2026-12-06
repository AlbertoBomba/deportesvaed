<?php

namespace Database\Factories;

use App\Models\DesignQuote;
use Illuminate\Database\Eloquent\Factories\Factory;
use Lunar\Models\Channel;
use Lunar\Models\Product;

/**
 * @extends Factory<DesignQuote>
 */
class DesignQuoteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'channel_id' => Channel::factory(),
            'product_name' => 'Camiseta deportiva',
            'name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'phone' => '600000000',
            'description' => 'Diseño para un equipo',
            'garments' => [],
            'images' => [],
            'status' => 'requested',
        ];
    }

    public function quoted(): static
    {
        return $this->state(fn (): array => [
            'status' => 'quoted',
            'total_amount' => 12100,
            'vat_basis_points' => 2100,
            'message' => 'Prendas, diseño, IVA y envío incluidos.',
            'revision' => 1,
            'offered_at' => now(),
        ]);
    }
}
