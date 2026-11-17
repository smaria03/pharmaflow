<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** One medication line of an order (table order_items). */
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
    ) {
    }

    public function displayName(): string
    {
        return "{$this->medicationName} {$this->strength} {$this->form}";
    }
}
