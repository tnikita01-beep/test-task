<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'sku' => strtoupper(fake()->unique()->bothify('??-###')),
            'price' => fake()->randomFloat(2, 10, 200),
            'stock_quantity' => fake()->numberBetween(1, 100),
        ];
    }
}
