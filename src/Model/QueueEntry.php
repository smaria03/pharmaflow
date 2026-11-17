<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

use DateTimeImmutable;

/** One open order as shown in the pharmacy queue (M2). Read-only summary, no items. */
final class QueueEntry
{
    public function __construct(
        public readonly int $id,
        public readonly string $wardName,
        public readonly DateTimeImmutable $createdAt,
        public readonly int $itemCount,
        public readonly bool $isUrgent,
        public readonly ?string $urgentReason,
        public readonly OrderStatus $status,
        /** Username from the latest in_preparation event; null unless the status is in_preparation. */
        public readonly ?string $preparedBy,
        public readonly ?DateTimeImmutable $preparingSince,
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
