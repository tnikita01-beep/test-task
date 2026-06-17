<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            ['name' => 'Logitech M190', 'sku' => 'LGT-M190', 'price' => 24.90, 'stock_quantity' => 100],
            ['name' => 'Keychron K2', 'sku' => 'KCK-K2', 'price' => 79.00, 'stock_quantity' => 50],
            ['name' => 'Anker 555 Hub', 'sku' => 'ANK-555', 'price' => 42.00, 'stock_quantity' => 30],
            ['name' => 'ErgoStand Pro', 'sku' => 'ESP-01', 'price' => 55.00, 'stock_quantity' => 25],
            ['name' => 'Logitech C920', 'sku' => 'LGT-C920', 'price' => 69.99, 'stock_quantity' => 1],
        ];

        foreach ($products as $product) {
            Product::query()->updateOrCreate(
                ['sku' => $product['sku']],
                $product,
            );
        }
    }
}
