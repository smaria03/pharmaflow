<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

use DateTimeImmutable;

/**
 * E3 response (GET /api/v1/equipment-demand, INTEGRATION_SPEC section 5): open medication orders that need
 * an equipment type, per department. Only departments with at least one counted order are listed.
 */
final class EquipmentDemand
{
    /** @param list<DepartmentDemand> $departments */
    public function __construct(
        public readonly string $type,           // as requested; an unknown type has no departments
        public readonly array $departments,
        public readonly DateTimeImmutable $generatedAt,
    ) {
    }

    /** Statuses that count as demand: the open ones (INTEGRATION_SPEC 3.4). */
    public static function countedStatuses(): array
    {
        return OrderStatus::open();
    }

    public function totalOpenOrders(): int
    {
        return array_sum(array_map(static fn (DepartmentDemand $d): int => $d->openOrders, $this->departments));
    }

    /** @return array<string, mixed> the JSON body, fields in the documented order */
    public function toArray(): array
    {
        return [
            'type'              => $this->type,
            'counted_statuses'  => array_map(static fn (OrderStatus $s): string => $s->value, self::countedStatuses()),
            'departments'       => array_map(static fn (DepartmentDemand $d): array => $d->toArray(), $this->departments),
            'total_open_orders' => $this->totalOpenOrders(),
            'generated_at'      => $this->generatedAt->format(DATE_ATOM),
        ];
    }
}
