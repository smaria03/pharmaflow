<?php

declare(strict_types=1);

namespace PharmaFlow\Repository;

use PDO;
use PharmaFlow\Model\DemandLine;
use PharmaFlow\Model\DepartmentDemand;
use PharmaFlow\Model\EquipmentType;
use PharmaFlow\Model\OrderStatus;

/** SQL for E3: pending order lines of medications that need an equipment type (ADR-019). */
final class EquipmentDemandRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Departments with at least one order in $statuses that still has a line of a medication needing $type
     * with quantity pending > 0. Departments by code, medications by display name.
     * @param list<OrderStatus> $statuses
     * @return list<DepartmentDemand>
     */
    public function byDepartment(EquipmentType $type, array $statuses, ?int $wardId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT w.unit_code, w.name AS ward_name, o.id AS order_id, o.is_urgent,
                    m.name || ' ' || m.strength || ' ' || m.form AS medication,
                    p.qty_pending
               FROM orders o
               JOIN wards w                ON w.id = o.ward_id
               JOIN order_item_progress p  ON p.order_id = o.id
               JOIN medications m          ON m.id = p.medication_id
              WHERE o.status = ANY(CAST(:statuses AS TEXT[]))
                AND m.requires_equipment = :type
                AND p.qty_pending > 0
                AND (CAST(:ward_id AS INTEGER) IS NULL OR o.ward_id = CAST(:ward_id2 AS INTEGER))
              ORDER BY w.unit_code, medication"
        );
        $stmt->execute([
            'statuses' => '{' . implode(',', array_map(static fn (OrderStatus $s): string => $s->value, $statuses)) . '}',
            'type'     => $type->value,
            'ward_id'  => $wardId,
            'ward_id2' => $wardId,
        ]);

        // one row per pending pump line → per department: distinct orders, urgent orders, quantity per medication
        $departments = [];
        foreach ($stmt->fetchAll() as $row) {
            $code = (string) $row['unit_code'];
            $departments[$code] ??= ['name' => (string) $row['ward_name'], 'orders' => [], 'lines' => []];
            $departments[$code]['orders'][(int) $row['order_id']] = (bool) $row['is_urgent'];
            $medication = (string) $row['medication'];
            $departments[$code]['lines'][$medication] = ($departments[$code]['lines'][$medication] ?? 0) + (int) $row['qty_pending'];
        }

        $result = [];
        foreach ($departments as $code => $d) {
            $lines = [];
            foreach ($d['lines'] as $medication => $quantity) {
                $lines[] = new DemandLine((string) $medication, $quantity);
            }
            $result[] = new DepartmentDemand(
                (string) $code,
                $d['name'],
                count($d['orders']),
                count(array_filter($d['orders'])),
                $lines,
            );
        }
        return $result;
    }
}
