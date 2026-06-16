<?php

namespace App\Domain\Order\Services;

use App\Domain\Order\DTO\CreateOrderData;
use App\Domain\Order\Enums\OrderStatus;
use App\Jobs\ProcessOrderJob;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OrderCreator
{
    public function create(CreateOrderData $data): Order
    {
        $productIds = array_map(fn ($item) => $item->productId, $data->items);
        $products = Product::query()
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        if ($products->count() !== count(array_unique($productIds))) {
            throw new InvalidArgumentException('One or more products do not exist.');
        }

        return DB::transaction(function () use ($data, $products) {
            $order = Order::query()->create([
                'customer_name' => $data->customerName,
                'customer_email' => $data->customerEmail,
                'status' => OrderStatus::Pending,
                'total_amount' => null,
            ]);

            foreach ($data->items as $item) {
                /** @var Product $product */
                $product = $products[$item->productId];

                $order->items()->create([
                    'product_id' => $product->id,
                    'quantity' => $item->quantity,
                    'unit_price' => $product->price,
                    'line_total' => null,
                ]);
            }

            ProcessOrderJob::dispatch($order->id)->afterCommit();

            return $order->load('items.product');
        });
    }
}
