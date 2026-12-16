<?php

declare(strict_types=1);

namespace PharmaFlow\Repository;

use PDO;
use PharmaFlow\Model\EquipmentType;
use PharmaFlow\Model\Medication;

/** SQL for the medications table. */
final class MedicationRepository
{
    private const COLUMNS = 'id, name, strength, form, min_stock, current_stock, is_active, requires_equipment';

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

    /** @return list<Medication> every medication, active or not, alphabetically (M7) */
    public function all(): array
    {
        $stmt = $this->pdo->query(
            'SELECT ' . self::COLUMNS . ' FROM medications ORDER BY lower(name), lower(strength), form'
        );
        return array_map(self::map(...), $stmt->fetchAll());
    }

    public function findById(int $id): ?Medication
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM medications WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::map($row);
    }

    /** Locks one medication row FOR UPDATE (call inside a transaction): M7 edit, M8 stock change. */
    public function lockOne(int $id): ?Medication
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM medications WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::map($row);
    }

    /** Inserts an active medication with stock 0 and returns its id. */
    public function create(string $name, string $strength, string $form, int $minStock): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO medications (name, strength, form, min_stock)
             VALUES (:name, :strength, :form, :min) RETURNING id'
        );
        $stmt->execute(['name' => $name, 'strength' => $strength, 'form' => $form, 'min' => $minStock]);
        return (int) $stmt->fetchColumn();
    }

    /** Saves the catalog fields. Never touches current_stock (M7: stock changes only through M8 or shipments). */
    public function update(int $id, string $name, string $strength, string $form, int $minStock, bool $isActive): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE medications SET name = :name, strength = :strength, form = :form,
                    min_stock = :min, is_active = :active WHERE id = :id'
        );
        $stmt->bindValue('name', $name);
        $stmt->bindValue('strength', $strength);
        $stmt->bindValue('form', $form);
        $stmt->bindValue('min', $minStock, PDO::PARAM_INT);
        $stmt->bindValue('active', $isActive, PDO::PARAM_BOOL);
        $stmt->bindValue('id', $id, PDO::PARAM_INT);
        $stmt->execute();
    }

    /** M7: used once it appears in any order item or stock movement (its identity is then fixed). */
    public function isUsed(int $id): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT EXISTS (SELECT 1 FROM order_items WHERE medication_id = :a)
                 OR EXISTS (SELECT 1 FROM stock_movements WHERE medication_id = :b)'
        );
        $stmt->execute(['a' => $id, 'b' => $id]);
        return (bool) $stmt->fetchColumn();
    }

    /** Same rule as medications_unique_idx: case-insensitive name and strength, same form. */
    public function duplicateExists(string $name, string $strength, string $form, ?int $exceptId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT EXISTS (SELECT 1 FROM medications
                             WHERE lower(name) = lower(:name) AND lower(strength) = lower(:strength)
                               AND form = :form AND id <> :except)'
        );
        $stmt->execute(['name' => $name, 'strength' => $strength, 'form' => $form, 'except' => $exceptId ?? 0]);
        return (bool) $stmt->fetchColumn();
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
            requiresEquipment: $row['requires_equipment'] === null ? null : EquipmentType::from((string) $row['requires_equipment']),
        );
    }
}
