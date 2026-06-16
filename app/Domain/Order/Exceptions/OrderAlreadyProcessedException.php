<?php

namespace App\Domain\Order\Exceptions;

use RuntimeException;

class OrderAlreadyProcessedException extends RuntimeException
{
    public function __construct(int $orderId, string $status)
    {
        parent::__construct(sprintf('Order #%d has already been processed (status: %s).', $orderId, $status));
    }
}
