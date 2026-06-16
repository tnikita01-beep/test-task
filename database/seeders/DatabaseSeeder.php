<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            ['name' => 'Wireless Mouse', 'sku' => 'WM-001', 'price' => 29.99, 'stock_quantity' => 100],
            ['name' => 'Mechanical Keyboard', 'sku' => 'KB-002', 'price' => 89.99, 'stock_quantity' => 50],
            ['name' => 'USB-C Hub', 'sku' => 'HUB-003', 'price' => 45.50, 'stock_quantity' => 30],
            ['name' => 'Monitor Stand', 'sku' => 'MS-004', 'price' => 59.00, 'stock_quantity' => 25],
            ['name' => 'Webcam HD', 'sku' => 'WC-005', 'price' => 75.00, 'stock_quantity' => 1],
        ];

        foreach ($products as $product) {
            Product::query()->updateOrCreate(
                ['sku' => $product['sku']],
                $product,
            );
        }
    }
}
