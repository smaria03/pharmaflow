<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** A hospital ward (table wards). Wards come from db/seed.sql; they are not managed in the UI. */
final class Ward
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $unitCode,   // department code shared with MedAsset (INTEGRATION_SPEC 3.1)
    ) {
    }
}
