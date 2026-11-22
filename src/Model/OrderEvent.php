<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

use DateTimeImmutable;

/** One entry of an order's status history (table order_events): the timeline (M4, M5). */
final class OrderEvent
{
    public function __construct(
        public readonly OrderStatus $status,
        /** Who caused it: the nurse who submitted, the pharmacist who prepared, sent or closed. */
        public readonly string $username,
        /** The close reason for a closed event; otherwise usually null. */
        public readonly ?string $note,
        public readonly DateTimeImmutable $createdAt,
        public readonly OrderEventKind $kind = OrderEventKind::Status,
    ) {
    }

    /** The timeline's label: the status reached, or "Stopped preparing" (S2b). */
    public function label(): string
    {
        return $this->kind === OrderEventKind::StopPreparing ? 'Stopped preparing' : $this->status->label();
    }
}
