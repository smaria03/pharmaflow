<?php

declare(strict_types=1);

namespace PharmaFlow\Service;

/** Pure input rules for the pharmacy actions: "To send" (M3) and the close reason (M4). */
final class ShipmentRules
{
    public const NOTHING_TO_SEND = 'Enter a quantity to send for at least one item';

    /**
     * "To send" is a whole number from 0 to min(pending, in stock), digits only.
     * Within pending but above the stock (stock changed meanwhile): says how many are left.
     */
    public static function toSendError(string $raw, int $pending, int $stock): ?string
    {
        $max = max(0, min($pending, $stock));
        if (preg_match('/^(0|[1-9][0-9]{0,4})$/D', $raw) !== 1 || (int) $raw > $pending) {
            return "Enter a whole number from 0 to $max";
        }
        if ((int) $raw > $stock) {
            return "Only $stock in stock now";
        }
        return null;
    }

    /** Close reason: same rules as the urgent reason (valid text, 5 to 200 characters after trimming). */
    public static function closeReasonError(string $reason): ?string
    {
        return OrderRules::reasonError($reason);
    }
}
