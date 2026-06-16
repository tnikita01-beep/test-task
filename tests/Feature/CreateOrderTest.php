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

    public function test_it_creates_order_in_pending_status(): void
    {
        Queue::fake();

        $product = Product::factory()->create([
            'price' => 10.00,
            'stock_quantity' => 5,
        ]);

        $response = $this->postJson('/api/orders', [
            'customer' => [
                'name' => 'John Doe',
                'email' => 'john@example.com',
            ],
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.customer.name', 'John Doe')
            ->assertJsonPath('data.customer.email', 'john@example.com')
            ->assertJsonPath('data.items.0.product_id', $product->id)
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.total_amount', null);

        $this->assertDatabaseHas('orders', [
            'customer_email' => 'john@example.com',
            'status' => OrderStatus::Pending->value,
        ]);

        Queue::assertPushed(ProcessOrderJob::class);
    }

    public function test_it_returns_validation_error_for_invalid_payload(): void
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

    public function test_it_processes_order_and_returns_confirmed_status(): void
    {
        $product = Product::factory()->create([
            'price' => 25.50,
            'stock_quantity' => 10,
        ]);

        $createResponse = $this->postJson('/api/orders', [
            'customer' => [
                'name' => 'Jane Doe',
                'email' => 'jane@example.com',
            ],
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3],
            ],
        ]);

        $orderId = $createResponse->json('data.id');

        $showResponse = $this->getJson("/api/orders/{$orderId}");

        $showResponse->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.total_amount', '76.50');

        $product->refresh();
        $this->assertSame(7, $product->stock_quantity);
    }

    public function test_it_marks_order_as_failed_when_stock_is_insufficient(): void
    {
        $product = Product::factory()->create([
            'stock_quantity' => 1,
        ]);

        $createResponse = $this->postJson('/api/orders', [
            'customer' => [
                'name' => 'Buyer',
                'email' => 'buyer@example.com',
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
