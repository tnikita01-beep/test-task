<?php

namespace App\Domain\Order\DTO;

readonly class CreateOrderData
{
    /**
     * @param  list<CreateOrderItemData>  $items
     */
    public function __construct(
        public string $customerName,
        public string $customerEmail,
        public array $items,
    ) {
    }
}
