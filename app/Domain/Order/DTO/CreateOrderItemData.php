<?php

namespace App\Domain\Order\DTO;

readonly class CreateOrderItemData
{
    public function __construct(
        public int $productId,
        public int $quantity,
    ) {
    }
}
