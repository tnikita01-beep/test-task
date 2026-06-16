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

class StockReservationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_reserves_stock_and_calculates_total(): void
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

        $product->refresh();
        $this->assertSame(6, $product->stock_quantity);
    }

    public function test_it_throws_when_stock_is_insufficient(): void
    {
        $product = Product::factory()->create([
            'name' => 'Limited Item',
            'stock_quantity' => 2,
        ]);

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

    public function test_order_processor_is_idempotent_when_reservations_exist(): void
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

    public function test_order_processor_skips_already_processed_orders(): void
    {
        $order = Order::factory()->create([
            'status' => OrderStatus::Confirmed,
            'total_amount' => 100.00,
        ]);

        $this->expectException(OrderAlreadyProcessedException::class);

        app(OrderProcessor::class)->process($order->id);
    }
}
