<?php

declare(strict_types=1);

namespace PharmaFlow\Repository;

use PDO;
use PharmaFlow\Model\Ward;

/** SQL for the wards table (read only: wards come from db/seed.sql). */
final class WardRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<Ward> by name */
    public function all(): array
    {
        $rows = $this->pdo->query('SELECT id, name, unit_code FROM wards ORDER BY name')->fetchAll();
        return array_map(self::map(...), $rows);
    }

    public function findById(int $id): ?Ward
    {
        $stmt = $this->pdo->prepare('SELECT id, name, unit_code FROM wards WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::map($row);
    }

    /** A3: by the department code shared with MedAsset; exact, case-sensitive match. */
    public function findByUnitCode(string $code): ?Ward
    {
        $stmt = $this->pdo->prepare('SELECT id, name, unit_code FROM wards WHERE unit_code = :code');
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch();
        return $row === false ? null : self::map($row);
    }

    public function exists(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM wards WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetchColumn() !== false;
    }

    /** @param array<string, mixed> $r */
    private static function map(array $r): Ward
    {
        return new Ward((int) $r['id'], (string) $r['name'], (string) $r['unit_code']);
    }
}
