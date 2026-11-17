<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

use DateTimeImmutable;

/** A ward's request to the pharmacy (table orders), with its items. */
final class Order
{
    /** @param list<OrderItem> $items */
    public function __construct(
        public readonly int $id,
        public readonly int $wardId,
        public readonly string $wardName,
        public readonly int $createdBy,
        public readonly OrderStatus $status,
        public readonly bool $isUrgent,
        public readonly ?string $urgentReason,
        public readonly DateTimeImmutable $createdAt,
        public readonly DateTimeImmutable $updatedAt,
        public readonly array $items,
    ) {
    }

    /** Order number shown to users: "#1042" (SPEC section 5). */
    public function number(): string
    {
        return '#' . $this->id;
    }
}
