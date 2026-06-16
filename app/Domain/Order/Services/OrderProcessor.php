<?php

namespace App\Domain\Order\Services;

use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Exceptions\InsufficientStockException;
use App\Domain\Order\Exceptions\OrderAlreadyProcessedException;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockReservation;
use Illuminate\Support\Facades\DB;

class OrderProcessor
{
    public function __construct(
        private readonly StockReservationService $stockReservationService,
    ) {
    }

    public function process(int $orderId): void
    {
        DB::transaction(function () use ($orderId) {
            $order = Order::query()
                ->with('items.product')
                ->lockForUpdate()
                ->findOrFail($orderId);

            if ($order->status->isFinal()) {
                throw new OrderAlreadyProcessedException($order->id, $order->status->value);
            }

            if ($this->hasExistingReservations($order)) {
                $this->finalizeFromExistingReservations($order);

                return;
            }

            try {
                $total = $this->stockReservationService->reserveForOrder($order);
                $this->markConfirmed($order, $total);
            } catch (InsufficientStockException $exception) {
                $this->markFailed($order, $exception->getMessage());
            }
        });
    }

    private function hasExistingReservations(Order $order): bool
    {
        return StockReservation::query()
            ->where('order_id', $order->id)
            ->exists();
    }

    private function finalizeFromExistingReservations(Order $order): void
    {
        $total = '0.00';

        foreach ($order->items as $item) {
            $lineTotal = bcmul((string) $item->unit_price, (string) $item->quantity, 2);
            $item->update(['line_total' => $lineTotal]);
            $total = bcadd($total, $lineTotal, 2);
        }

        $this->markConfirmed($order, $total);
    }

    private function markConfirmed(Order $order, string $total): void
    {
        $order->update([
            'status' => OrderStatus::Confirmed,
            'total_amount' => $total,
            'failure_reason' => null,
            'processed_at' => now(),
        ]);
    }

    private function markFailed(Order $order, string $reason): void
    {
        $order->update([
            'status' => OrderStatus::Failed,
            'failure_reason' => $reason,
            'processed_at' => now(),
        ]);
    }
}
