<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** F4: a fault report PharmaFlow sends to MedAsset (E2 request body, INTEGRATION_SPEC section 5). Not stored here. */
final class FaultReport
{
    public const SOURCE = 'pharmaflow';

    public function __construct(
        public readonly string $equipmentCode,
        public readonly string $description,   // already trimmed and checked (FaultReportRules)
        public readonly string $username,
        public readonly string $role,           // Role::Nurse->value
        public readonly string $department,     // the ward's unit_code
    ) {
    }

    /** @return array{equipment_code: string, description: string, reported_by: array<string, string>, source: string} */
    public function toArray(): array
    {
        return [
            'equipment_code' => $this->equipmentCode,
            'description'    => $this->description,
            'reported_by'    => ['username' => $this->username, 'role' => $this->role, 'department' => $this->department],
            'source'         => self::SOURCE,
        ];
    }
}
