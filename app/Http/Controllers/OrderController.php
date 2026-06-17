<?php

namespace App\Http\Controllers;

use App\Domain\Order\Services\OrderCreator;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\JsonResponse;

class OrderController extends Controller
{
    public function store(StoreOrderRequest $request, OrderCreator $orderCreator): JsonResponse
    {
        $validated = $request->validated();

        $order = $orderCreator->create(
            $validated['customer'],
            $validated['items'],
        );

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
