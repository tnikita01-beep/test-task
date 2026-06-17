<?php

namespace Tests\Unit;

use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Exceptions\InsufficientStockException;
use App\Domain\Order\Exceptions\OrderAlreadyProcessedException;
use App\Domain\Order\Services\OrderProcessor;
use App\Domain\Order\Services\StockReservationService;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockReservation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcessOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_reserves_stock_and_sets_line_totals(): void
    {
        $product = Product::factory()->create([
            'price' => 15.00,
            'stock_quantity' => 10,
        ]);

        $order = Order::factory()->create(['status' => OrderStatus::Pending]);
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 4,
            'unit_price' => 15.00,
        ]);

        $order->load('items.product');

        $total = app(StockReservationService::class)->reserveForOrder($order);

        $this->assertSame('60.00', $total);
        $this->assertDatabaseHas('stock_reservations', [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 4,
        ]);
        $this->assertSame(6, $product->fresh()->stock_quantity);
    }

    public function test_rejects_oversell(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 2]);

        $order = Order::factory()->create(['status' => OrderStatus::Pending]);
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'unit_price' => 10.00,
        ]);

        $order->load('items.product');

        $this->expectException(InsufficientStockException::class);

        app(StockReservationService::class)->reserveForOrder($order);
    }

    public function test_finishes_order_if_reservations_already_exist(): void
    {
        $product = Product::factory()->create([
            'price' => 20.00,
            'stock_quantity' => 5,
        ]);

        $order = Order::factory()->create(['status' => OrderStatus::Pending]);
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => 20.00,
        ]);

        StockReservation::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        app(OrderProcessor::class)->process($order->id);

        $order->refresh();
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $this->assertSame('40.00', $order->total_amount);
        $this->assertSame(1, StockReservation::query()->where('order_id', $order->id)->count());
    }

    public function test_does_not_reprocess_finished_order(): void
    {
        $order = Order::factory()->create([
            'status' => OrderStatus::Confirmed,
            'total_amount' => 100.00,
        ]);

        $this->expectException(OrderAlreadyProcessedException::class);

        app(OrderProcessor::class)->process($order->id);
    }
}
