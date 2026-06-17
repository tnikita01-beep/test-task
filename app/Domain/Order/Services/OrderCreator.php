<?php

namespace App\Domain\Order\Services;

use App\Domain\Order\Enums\OrderStatus;
use App\Jobs\ProcessOrderJob;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class OrderCreator
{
    public function create(array $customer, array $items): Order
    {
        return DB::transaction(function () use ($customer, $items) {
            $order = Order::query()->create([
                'customer_name' => $customer['name'],
                'customer_email' => $customer['email'],
                'status' => OrderStatus::Pending,
                'total_amount' => null,
            ]);

            foreach ($items as $item) {
                $product = Product::query()->findOrFail($item['product_id']);

                $order->items()->create([
                    'product_id' => $product->id,
                    'quantity' => $item['quantity'],
                    'unit_price' => $product->price,
                    'line_total' => null,
                ]);
            }

            $dispatch = ProcessOrderJob::dispatch($order->id);

            if (config('queue.default') !== 'sync') {
                $dispatch->afterCommit();
            }

            return $order->load('items.product');
        });
    }
}
