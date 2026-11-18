<?php

declare(strict_types=1);

namespace PharmaFlow;

use RuntimeException;

/**
 * Thrown when an order action is refused because the order changed since the form was opened:
 * its version differs, or its current status no longer allows the action (SPEC section 6).
 * Nothing was saved; the page shows the order again with fresh data and this message.
 */
final class StaleOrderException extends RuntimeException
{
    public const MESSAGE = 'This order changed since you opened it. Check the new values and try again.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }
}
