<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'service' => 'order-service',
        'endpoints' => [
            'POST /api/orders' => 'Create order',
            'GET /api/orders/{id}' => 'Get order status',
        ],
    ]);
});
