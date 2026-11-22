<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

use DateTimeImmutable;

/** One row of a medication's stock history (table stock_movements, M8). */
final class StockMovement
{
    public function __construct(
        public readonly MovementType $type,
        /** Signed: + delivery, - shipment, +/- correction. */
        public readonly int $quantity,
        /** The correction reason; null for deliveries and shipments. */
        public readonly ?string $reason,
        /** The order a shipment was sent for; null otherwise. */
        public readonly ?int $orderId,
        public readonly string $username,
        public readonly DateTimeImmutable $createdAt,
    ) {
    }

    /** "+200" or "-30". */
    public function signedQuantity(): string
    {
        return ($this->quantity > 0 ? '+' : '') . $this->quantity;
    }

    /** "Reason or order number" column: the reason, else "Order #1001", else empty. */
    public function detail(): string
    {
        return $this->reason ?? ($this->orderId !== null ? "Order #{$this->orderId}" : '');
    }
}
