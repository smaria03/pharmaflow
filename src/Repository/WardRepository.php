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
        $rows = $this->pdo->query('SELECT id, name FROM wards ORDER BY name')->fetchAll();
        return array_map(static fn (array $r): Ward => new Ward((int) $r['id'], (string) $r['name']), $rows);
    }

    public function exists(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM wards WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetchColumn() !== false;
    }
}
