<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** F4: MedAsset's answer to a fault report (E2 201, or 200 when it is a replay of the same report). */
final class FaultReportReceipt
{
    public function __construct(
        public readonly int $faultReportId,
        public readonly int $workOrderId,
        public readonly string $workOrderState,
        public readonly string $createdAt,       // ISO 8601, as MedAsset sent it
        public readonly string $equipmentCode,
        public readonly string $equipmentName,
        public readonly string $equipmentDepartment,
        public readonly bool $replayed,          // Idempotent-Replayed: true (no new report was made)
    ) {
    }

    /** What the nurse sees after reporting (F4). */
    public function confirmation(): string
    {
        return "Fault reported to MedAsset (work order #{$this->workOrderId})";
    }
}
