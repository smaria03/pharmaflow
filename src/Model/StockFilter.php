<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/**
 * S4: the catalog's stock status filter: every status shown as a badge (UX review #30). In stock, Low and
 * Out of stock list active medications only, as the S3 count does.
 */
enum StockFilter: string
{
    case All = 'all';
    case InStock = 'in';
    case Low = 'low';
    case OutOfStock = 'out';
    case Inactive = 'inactive';

    /** An unknown or missing value counts as All. */
    public static function fromQuery(mixed $raw): self
    {
        return is_string($raw) ? (self::tryFrom($raw) ?? self::All) : self::All;
    }

    public function label(): string
    {
        return match ($this) {
            self::All        => 'All',
            self::InStock    => 'In stock',
            self::Low        => 'Low',
            self::OutOfStock => 'Out of stock',
            self::Inactive   => 'Inactive',
        };
    }

    public function matches(Medication $medication): bool
    {
        return match ($this) {
            self::All        => true,
            self::InStock    => $medication->isActive && $medication->stockStatus() === StockStatus::InStock,
            self::Low        => $medication->isActive && $medication->stockStatus() === StockStatus::Low,
            self::OutOfStock => $medication->isActive && $medication->stockStatus() === StockStatus::OutOfStock,
            self::Inactive   => !$medication->isActive,
        };
    }
}
