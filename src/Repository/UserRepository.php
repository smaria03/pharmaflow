<?php

declare(strict_types=1);

namespace PharmaFlow\Repository;

use PDO;
use PharmaFlow\Model\Role;
use PharmaFlow\Model\User;

/** SQL for the users table. */
final class UserRepository
{
    private const SELECT = 'SELECT u.id, u.username, u.password_hash, u.role, u.ward_id, w.name AS ward_name,
                                   u.is_active, u.must_change_password, u.session_version
                              FROM users u
                              LEFT JOIN wards w ON w.id = u.ward_id';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findById(int $id): ?User
    {
        $stmt = $this->pdo->prepare(self::SELECT . ' WHERE u.id = :id');
        $stmt->execute(['id' => $id]);
        return $this->map($stmt->fetch());
    }

    public function findByUsername(string $username): ?User
    {
        $stmt = $this->pdo->prepare(self::SELECT . ' WHERE u.username = :username');
        $stmt->execute(['username' => $username]);
        return $this->map($stmt->fetch());
    }

    /**
     * Stores a new password chosen by the user: clears must_change_password and
     * increments session_version (SPEC section 4). Returns the new session_version.
     */
    public function updatePassword(int $id, string $passwordHash): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users
                SET password_hash = :hash, must_change_password = FALSE, session_version = session_version + 1
              WHERE id = :id
          RETURNING session_version'
        );
        $stmt->execute(['hash' => $passwordHash, 'id' => $id]);
        return (int) $stmt->fetchColumn();
    }

    /** @param array<string, mixed>|false $row */
    private function map(array|false $row): ?User
    {
        if ($row === false) {
            return null;
        }
        return new User(
            id: (int) $row['id'],
            username: (string) $row['username'],
            passwordHash: (string) $row['password_hash'],
            role: Role::from((string) $row['role']),
            wardId: $row['ward_id'] === null ? null : (int) $row['ward_id'],
            wardName: $row['ward_name'] === null ? null : (string) $row['ward_name'],
            isActive: (bool) $row['is_active'],
            mustChangePassword: (bool) $row['must_change_password'],
            sessionVersion: (int) $row['session_version'],
        );
    }
}
