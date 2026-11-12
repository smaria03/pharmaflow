<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

use InvalidArgumentException;

/** Stock status of a medication (SPEC section 5). Derived, never stored. */
enum StockStatus: string
{
    case OutOfStock = 'out_of_stock';
    case Low = 'low';
    case InStock = 'in_stock';

    /** Out of stock when 0; Low when 0 < stock < minimum; In stock otherwise. */
    public static function for(int $stock, int $minimum): self
    {
        if ($stock < 0 || $minimum < 0) {
            throw new InvalidArgumentException('Stock and minimum level must not be negative.');
        }
        if ($stock === 0) {
            return self::OutOfStock;
        }
        return $stock < $minimum ? self::Low : self::InStock;
    }

    public function label(): string
    {
        return match ($this) {
            self::OutOfStock => 'Out of stock',
            self::Low        => 'Low',
            self::InStock    => 'In stock',
        };
    }

    /** S3: catalog lists Out of stock first, then Low, then the rest. */
    public function sortOrder(): int
    {
        return match ($this) {
            self::OutOfStock => 0,
            self::Low        => 1,
            self::InStock    => 2,
        };
    }
}
