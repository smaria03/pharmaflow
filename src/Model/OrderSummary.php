<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

use DateTimeImmutable;

/** One row of the nurse's "My ward's orders" list (M5). Read-only summary, no items. */
final class OrderSummary
{
    public function __construct(
        public readonly int $id,
        public readonly DateTimeImmutable $createdAt,
        public readonly int $itemCount,
        public readonly bool $isUrgent,
        public readonly OrderStatus $status,
    ) {
    }

    /** Order number shown to users: "#1042" (SPEC section 5). */
    public function number(): string
    {
        return '#' . $this->id;
    }

    /** "1 item" / "3 items": number of order lines, not units. */
    public function itemCountLabel(): string
    {
        return $this->itemCount === 1 ? '1 item' : $this->itemCount . ' items';
    }
}
