<?php

declare(strict_types=1);

namespace PharmaFlow;

use RuntimeException;

/**
 * Thrown when a medication edit is refused because the stored row changed since the form was opened
 * (its version differs, ADR-014). Nothing was saved; the page shows the form again with fresh values.
 */
final class StaleMedicationException extends RuntimeException
{
    public const MESSAGE = 'This medication changed since you opened it. Check the new values and try again.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }
}
