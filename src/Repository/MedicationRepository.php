<?php

declare(strict_types=1);

namespace PharmaFlow\Repository;

use PDO;
use PharmaFlow\Model\Medication;

/** SQL for the medications table. */
final class MedicationRepository
{
    private const COLUMNS = 'id, name, strength, form, min_stock, current_stock, is_active';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Active medications sorted by name, plus the given ids even if inactive
     * (to show a line from a stale form with its error).
     * @param list<int> $alsoIds
     * @return list<Medication>
     */
    public function catalog(array $alsoIds = []): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM medications
              WHERE is_active OR id = ANY(CAST(:ids AS INTEGER[]))
              ORDER BY lower(name), lower(strength), form'
        );
        $stmt->execute(['ids' => self::intArray($alsoIds)]);
        return array_map(self::map(...), $stmt->fetchAll());
    }

    /**
     * Reads the given medications with a shared row lock (call inside a transaction), so none
     * can be deactivated between the check and the insert of an order.
     * @param list<int> $ids
     * @return array<int, Medication> keyed by id; unknown ids are missing
     */
    public function lockForOrder(array $ids): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM medications
              WHERE id = ANY(CAST(:ids AS INTEGER[])) ORDER BY id FOR SHARE'
        );
        $stmt->execute(['ids' => self::intArray($ids)]);
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[(int) $row['id']] = self::map($row);
        }
        return $result;
    }

    /**
     * Locks the given medications FOR UPDATE in ascending id order (avoids deadlocks between two
     * pharmacists, SPEC section 6). Call inside a transaction, after locking the order row.
     * @param list<int> $ids
     * @return array<int, Medication> keyed by id
     */
    public function lockForUpdate(array $ids): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM medications
              WHERE id = ANY(CAST(:ids AS INTEGER[])) ORDER BY id FOR UPDATE'
        );
        $stmt->execute(['ids' => self::intArray($ids)]);
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[(int) $row['id']] = self::map($row);
        }
        return $result;
    }

    /**
     * Adds a signed quantity to the cached balance (ADR-004). Always in the same transaction as the
     * stock_movements row; CHECK (current_stock >= 0) refuses a negative result.
     */
    public function changeStock(int $id, int $delta): void
    {
        $stmt = $this->pdo->prepare('UPDATE medications SET current_stock = current_stock + :delta WHERE id = :id');
        $stmt->execute(['delta' => $delta, 'id' => $id]);
    }

    /** PostgreSQL array literal built only from integers, passed as a bound parameter. */
    private static function intArray(array $ids): string
    {
        return '{' . implode(',', array_map('intval', $ids)) . '}';
    }

    /** @param array<string, mixed> $row */
    private static function map(array $row): Medication
    {
        return new Medication(
            id: (int) $row['id'],
            name: (string) $row['name'],
            strength: (string) $row['strength'],
            form: (string) $row['form'],
            minStock: (int) $row['min_stock'],
            currentStock: (int) $row['current_stock'],
            isActive: (bool) $row['is_active'],
        );
    }
}
