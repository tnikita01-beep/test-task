<?php

namespace App\Domain\Order\Exceptions;

use RuntimeException;

class InsufficientStockException extends RuntimeException
{
    public static function forProduct(string $name, int $requested, int $available): self
    {
        return new self(sprintf(
            'Insufficient stock for product "%s": requested %d, available %d.',
            $name,
            $requested,
            $available,
        ));
    }
}
