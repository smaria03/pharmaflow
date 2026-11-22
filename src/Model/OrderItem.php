<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/**
 * One medication line of an order (table order_items), with its progress from the view
 * order_item_progress (ADR-005) and the medication's shelf stock when the order was read.
 */
final class OrderItem
{
    public function __construct(
        public readonly int $id,
        public readonly int $orderId,
        public readonly int $medicationId,
        public readonly string $medicationName,
        public readonly string $strength,
        public readonly string $form,
        public readonly int $qtyOrdered,
        public readonly int $qtySent,
        public readonly int $qtyPending,
        public readonly int $inStock,
    ) {
    }

    public function displayName(): string
    {
        return "{$this->medicationName} {$this->strength} {$this->form}";
    }

    /** M3: the most that can be sent now, min(pending, in stock); also the default "To send". */
    public function maxToSend(): int
    {
        return max(0, min($this->qtyPending, $this->inStock));
    }

    /** How much of the pending quantity the shelf can't cover now (UX review #5); 0 when stock is enough. */
    public function shortBy(): int
    {
        return max(0, $this->qtyPending - max(0, $this->inStock));
    }
}
