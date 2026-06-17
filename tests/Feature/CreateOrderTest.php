<?php

namespace Tests\Feature;

use App\Domain\Order\Enums\OrderStatus;
use App\Jobs\ProcessOrderJob;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CreateOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_order_starts_as_pending(): void
    {
        Queue::fake();

        $product = Product::factory()->create([
            'price' => 10.00,
            'stock_quantity' => 5,
        ]);

        $response = $this->postJson('/api/orders', [
            'customer' => [
                'name' => 'Alex',
                'email' => 'alex@example.com',
            ],
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.total_amount', null);

        $this->assertDatabaseHas('orders', [
            'customer_email' => 'alex@example.com',
            'status' => OrderStatus::Pending->value,
        ]);

        Queue::assertPushed(ProcessOrderJob::class);
    }

    public function test_invalid_request_returns_422(): void
    {
        $response = $this->postJson('/api/orders', [
            'customer' => [
                'name' => '',
                'email' => 'not-an-email',
            ],
            'items' => [],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['customer.name', 'customer.email', 'items']);
    }

    public function test_order_is_confirmed_when_stock_is_enough(): void
    {
        $product = Product::factory()->create([
            'price' => 25.50,
            'stock_quantity' => 10,
        ]);

        $createResponse = $this->postJson('/api/orders', [
            'customer' => [
                'name' => 'Maria',
                'email' => 'maria@example.com',
            ],
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3],
            ],
        ]);

        $orderId = $createResponse->json('data.id');

        $this->getJson("/api/orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.total_amount', '76.50');

        $this->assertSame(7, $product->fresh()->stock_quantity);
    }

    public function test_order_fails_when_stock_is_not_enough(): void
    {
        $product = Product::factory()->create([
            'stock_quantity' => 1,
        ]);

        $createResponse = $this->postJson('/api/orders', [
            'customer' => [
                'name' => 'Sam',
                'email' => 'sam@example.com',
            ],
            'items' => [
                ['product_id' => $product->id, 'quantity' => 5],
            ],
        ]);

        $orderId = $createResponse->json('data.id');

        $this->getJson("/api/orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonStructure(['data' => ['failure_reason']]);
    }
}
