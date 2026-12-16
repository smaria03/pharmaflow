<?php

declare(strict_types=1);

namespace PharmaFlow;

use RuntimeException;

/** A department code that no PharmaFlow ward has (E3: 404 unknown_department, INTEGRATION_SPEC section 5). */
final class UnknownDepartmentException extends RuntimeException
{
}
