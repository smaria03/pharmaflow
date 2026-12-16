<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** A device registered in MedAsset (one item of E1 `equipment`, INTEGRATION_SPEC section 5). Not stored in PharmaFlow. */
final class Equipment
{
    public function __construct(
        public readonly string $code,         // e.g. EQ-0001
        public readonly string $name,
        public readonly string $type,         // e.g. infusion_pump
        public readonly string $department,   // shared department code
        public readonly string $location,     // '' when MedAsset has none
        public readonly bool $available,
    ) {
    }

    public function statusLabel(): string
    {
        return $this->available ? 'Available' : 'Unavailable';
    }
}
