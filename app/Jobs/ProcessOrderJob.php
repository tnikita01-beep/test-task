<?php

namespace App\Jobs;

use App\Domain\Order\Exceptions\OrderAlreadyProcessedException;
use App\Domain\Order\Services\OrderProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ProcessOrderJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public array $backoff = [5, 30, 60];

    public function __construct(
        public readonly int $orderId,
    ) {
    }

    public function handle(OrderProcessor $orderProcessor): void
    {
        try {
            $orderProcessor->process($this->orderId);
        } catch (OrderAlreadyProcessedException) {
        }
    }

    public function failed(?Throwable $exception): void
    {
        report($exception);
    }
}
