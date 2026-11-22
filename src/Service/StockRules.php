<?php

declare(strict_types=1);

namespace PharmaFlow\Service;

/** Pure input rules for deliveries and corrections (M8) and the stale-stock message (ADR-010). */
final class StockRules
{
    public const QTY_MAX = 99999;
    public const NO_CHANGE = 'No change to record';

    /** Quantity received: whole number from 1 to 99999, digits only. */
    public static function deliveryError(string $raw): ?string
    {
        return preg_match('/^[1-9][0-9]{0,4}$/D', $raw) === 1
            ? null
            : 'Enter a whole number from 1 to ' . self::QTY_MAX;
    }

    /** Counted quantity: whole number from 0 to 99999, digits only. */
    public static function countedError(string $raw): ?string
    {
        return preg_match('/^(0|[1-9][0-9]{0,4})$/D', $raw) === 1
            ? null
            : 'Enter a whole number from 0 to ' . self::QTY_MAX;
    }

    /** Shown when the stock differs from the value the correction form displayed (ADR-010). */
    public static function staleStockMessage(int $currentStock): string
    {
        return "Stock changed since you opened this form (now $currentStock). Please recount.";
    }
}
