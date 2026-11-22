<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

use DateTimeImmutable;

/** A ward's request to the pharmacy (table orders), with its items. */
final class Order
{
    /**
     * @param list<OrderItem>  $items
     * @param list<OrderEvent> $events status history, oldest first (the timeline)
     */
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
        public readonly array $events,
    ) {
    }

    /** Order number shown to users: "#1042" (SPEC section 5). */
    public function number(): string
    {
        return '#' . $this->id;
    }

    /**
     * The order's version for stale-form checks (SPEC section 6): updated_at to the microsecond.
     * Every action form carries it; the service compares it with the locked row.
     */
    public function version(): string
    {
        return $this->updatedAt->format('Y-m-d\\TH:i:s.uP');
    }

    /** Number of item lines with a quantity still pending (M4), not the number of units. */
    public function pendingItemCount(): int
    {
        return count(array_filter($this->items, static fn (OrderItem $item): bool => $item->qtyPending > 0));
    }

    /** "1 item still pending" / "3 items still pending"; null when nothing is pending. */
    public function pendingNote(): ?string
    {
        $count = $this->pendingItemCount();
        if ($count === 0) {
            return null;
        }
        return ($count === 1 ? '1 item' : "$count items") . ' still pending';
    }

    /** @return list<OrderItem> lines with a quantity still pending, in line order (UX review #11) */
    public function pendingItems(): array
    {
        return array_values(array_filter($this->items, static fn (OrderItem $item): bool => $item->qtyPending > 0));
    }

    /** @return list<OrderItem> lines the shelf can't fully cover now, in line order (UX review #5) */
    public function shortItems(): array
    {
        return array_values(array_filter($this->items, static fn (OrderItem $item): bool => $item->shortBy() > 0));
    }

    /** Whether at least one shipment sent something for this order. */
    public function hasShipments(): bool
    {
        foreach ($this->items as $item) {
            if ($item->qtySent > 0) {
                return true;
            }
        }
        return false;
    }
}
