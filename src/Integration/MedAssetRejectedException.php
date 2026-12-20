<?php

declare(strict_types=1);

namespace PharmaFlow\Integration;

use RuntimeException;

/** MedAsset answered and refused the request (a 4xx, INTEGRATION_SPEC 4.3): never retried. */
final class MedAssetRejectedException extends RuntimeException
{
    /** @param list<string> $fields field names of a 422 validation_failed, e.g. 'reported_by.department' */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,   // '' when the body is not the shared error shape
        public readonly array $fields = [],
    ) {
        parent::__construct("MedAsset refused the request: HTTP $status" . ($errorCode === '' ? '' : " $errorCode"));
    }

    public function hasField(string $name): bool
    {
        return in_array($name, $this->fields, true);
    }
}
