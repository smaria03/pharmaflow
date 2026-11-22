<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** S6: status groups on My ward's orders. Cancelled orders appear under All only (C1 is not built yet). */
enum WardStatusFilter: string
{
    case All = 'all';
    case Open = 'open';
    case Sent = 'sent';
    case Closed = 'closed';

    /** An unknown or missing value counts as All. */
    public static function fromQuery(mixed $raw): self
    {
        return is_string($raw) ? (self::tryFrom($raw) ?? self::All) : self::All;
    }

    public function label(): string
    {
        return match ($this) {
            self::All    => 'All',
            self::Open   => 'Open',
            self::Sent   => 'Sent',
            self::Closed => 'Closed',
        };
    }

    /** @return list<OrderStatus>|null the statuses to list; null: no status condition */
    public function statuses(): ?array
    {
        return match ($this) {
            self::All    => null,
            self::Open   => OrderStatus::open(),
            self::Sent   => [OrderStatus::Sent],
            self::Closed => [OrderStatus::Closed],
        };
    }
}
