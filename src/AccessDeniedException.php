<?php

declare(strict_types=1);

namespace PharmaFlow;

use RuntimeException;

/** Thrown by services when the user may not see a record (e.g. another ward's order). Pages answer 403. */
final class AccessDeniedException extends RuntimeException
{
}
