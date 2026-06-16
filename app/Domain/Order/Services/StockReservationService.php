<?php

namespace App\Domain\Order\Services;

use App\Domain\Order\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockReservation;
use Illuminate\Support\Facades\DB;

class StockReservationService
{
    /**
     * Reserves stock for all order items atomically.
     *
     * Uses row-level locks (SELECT FOR UPDATE) and conditional UPDATE
     * to prevent overselling under concurrent access.
     *
     * @return string Total order amount
     */
    public function reserveForOrder(Order $order): string
    {
        $total = '0.00';

        foreach ($order->items as $item) {
            /** @var Product $product */
            $product = Product::query()
                ->whereKey($item->product_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($product->stock_quantity < $item->quantity) {
                throw new InsufficientStockException(
                    $product->name,
                    $item->quantity,
                    $product->stock_quantity,
                );
            }

            $affected = DB::table('products')
                ->where('id', $product->id)
                ->where('stock_quantity', '>=', $item->quantity)
                ->update([
                    'stock_quantity' => DB::raw('stock_quantity - '.$item->quantity),
                    'updated_at' => now(),
                ]);

            if ($affected === 0) {
                $product->refresh();

                throw new InsufficientStockException(
                    $product->name,
                    $item->quantity,
                    $product->stock_quantity,
                );
            }

            StockReservation::query()->create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'quantity' => $item->quantity,
            ]);

            $lineTotal = bcmul((string) $item->unit_price, (string) $item->quantity, 2);
            $item->update(['line_total' => $lineTotal]);
            $total = bcadd($total, $lineTotal, 2);
        }

        return $total;
    }
}
