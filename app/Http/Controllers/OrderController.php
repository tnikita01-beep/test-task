<?php

namespace App\Http\Controllers;

use App\Domain\Order\DTO\CreateOrderData;
use App\Domain\Order\DTO\CreateOrderItemData;
use App\Domain\Order\Services\OrderCreator;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;

class OrderController extends Controller
{
    public function store(StoreOrderRequest $request, OrderCreator $orderCreator): JsonResponse
    {
        $validated = $request->validated();

        $items = array_map(
            fn (array $item) => new CreateOrderItemData(
                productId: (int) $item['product_id'],
                quantity: (int) $item['quantity'],
            ),
            $validated['items'],
        );

        try {
            $order = $orderCreator->create(new CreateOrderData(
                customerName: $validated['customer']['name'],
                customerEmail: $validated['customer']['email'],
                items: $items,
            ));
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }

        return (new OrderResource($order))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Order $order): OrderResource
    {
        $order->load('items.product');

        return new OrderResource($order);
    }
}
