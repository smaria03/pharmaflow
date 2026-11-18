<?php

declare(strict_types=1);

namespace PharmaFlow\Service;

/** Pure input rules for a new order: quantity (M1), urgent reason (S1), stock warning (M1). */
final class OrderRules
{
    public const QTY_MAX = 9999;
    public const REASON_MIN = 5;
    public const REASON_MAX = 200;

    /** Whole number from 1 to 9999, digits only (no sign, spaces or decimals). */
    public static function quantityError(string $raw): ?string
    {
        return preg_match('/^[1-9][0-9]{0,3}$/D', $raw) === 1
            ? null
            : 'Enter a whole number from 1 to ' . self::QTY_MAX;
    }

    /** Reason of 5 to 200 characters (after trimming), required only when the order is urgent. */
    public static function urgentReasonError(bool $isUrgent, string $reason): ?string
    {
        if (!$isUrgent) {
            return null;
        }
        return self::reasonError($reason);
    }

    /**
     * A free-text reason (urgent S1, close M4): valid UTF-8 without control characters
     * (tab and line breaks allowed), 5 to 200 characters after trimming. Anything else would
     * otherwise reach PostgreSQL and fail as a server error instead of a field error.
     */
    public static function reasonError(string $reason): ?string
    {
        $length = mb_check_encoding($reason, 'UTF-8') && preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $reason) !== 1
            ? mb_strlen(trim($reason), 'UTF-8')
            : -1;
        return $length >= self::REASON_MIN && $length <= self::REASON_MAX
            ? null
            : 'Enter a reason of ' . self::REASON_MIN . ' to ' . self::REASON_MAX . ' characters';
    }

    /** Warning (not an error) when ordering more than the shelf stock. */
    public static function stockWarning(int $quantity, int $stock): ?string
    {
        if ($quantity <= $stock) {
            return null;
        }
        return $stock === 0
            ? 'Pharmacy has none in stock now; this item may stay pending'
            : "Pharmacy has $stock in stock now; the rest may stay pending";
    }
}
