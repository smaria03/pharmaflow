<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** E3: one department (ward) with open orders that need a given equipment type. */
final class DepartmentDemand
{
    /** @param list<DemandLine> $lines */
    public function __construct(
        public readonly string $code,          // wards.unit_code, shared with MedAsset
        public readonly string $name,          // PharmaFlow's ward name
        public readonly int $openOrders,       // orders, not lines
        public readonly int $urgentOrders,
        public readonly array $lines,
    ) {
    }

    /** @return array<string, mixed> one entry of `departments` (INTEGRATION_SPEC section 5) */
    public function toArray(): array
    {
        return [
            'code'          => $this->code,
            'name'          => $this->name,
            'open_orders'   => $this->openOrders,
            'urgent_orders' => $this->urgentOrders,
            'medications'   => array_map(static fn (DemandLine $line): array => $line->toArray(), $this->lines),
        ];
    }
}
