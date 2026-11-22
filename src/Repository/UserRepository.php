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

    /** @return list<User> active first, then by username */
    public function all(): array
    {
        $rows = $this->pdo->query(self::SELECT . ' ORDER BY u.is_active DESC, u.username COLLATE "C"')->fetchAll();
        return array_map(fn (array $row): User => $this->toUser($row), $rows);
    }

    /** Reads and locks the row until the transaction ends. */
    public function lockOne(int $id): ?User
    {
        $stmt = $this->pdo->prepare(self::SELECT . ' WHERE u.id = :id FOR UPDATE OF u');
        $stmt->execute(['id' => $id]);
        return $this->map($stmt->fetch());
    }

    /** A new active account that must change its password at first sign-in. Returns its id. */
    public function create(string $username, string $passwordHash, Role $role, ?int $wardId): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (username, password_hash, role, ward_id, is_active, must_change_password)
             VALUES (:username, :hash, :role, :ward_id, TRUE, TRUE)
          RETURNING id'
        );
        $stmt->bindValue('username', $username);
        $stmt->bindValue('hash', $passwordHash);
        $stmt->bindValue('role', $role->value);
        $stmt->bindValue('ward_id', $wardId, $wardId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    /** Moves a nurse to another ward and ends their sessions (session_version + 1). */
    public function updateWard(int $id, int $wardId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users SET ward_id = :ward_id, session_version = session_version + 1 WHERE id = :id'
        );
        $stmt->execute(['ward_id' => $wardId, 'id' => $id]);
    }

    /**
     * Locks every active administrator row, in ascending id order (no deadlock between two admins), and
     * returns their ids. A transaction that waited sees the other's commit: rows it deactivated drop out.
     * @return list<int>
     */
    public function lockActiveAdmins(): array
    {
        $stmt = $this->pdo->prepare('SELECT id FROM users WHERE role = :role AND is_active ORDER BY id FOR UPDATE');
        $stmt->execute(['role' => Role::Admin->value]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Deactivates the account and ends its sessions (session_version + 1). No-op when already inactive. */
    public function deactivate(int $id): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users SET is_active = FALSE, session_version = session_version + 1 WHERE id = :id AND is_active'
        );
        $stmt->execute(['id' => $id]);
    }

    public function reactivate(int $id): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET is_active = TRUE WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /** Administrator reset (M6): temporary password, forced change, sessions ended. */
    public function resetPassword(int $id, string $passwordHash): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users
                SET password_hash = :hash, must_change_password = TRUE, session_version = session_version + 1
              WHERE id = :id'
        );
        $stmt->execute(['hash' => $passwordHash, 'id' => $id]);
    }

    /**
     * Stores a new password chosen by the user: clears must_change_password and increments
     * session_version (SPEC section 4). Saves only while the account is active and session_version is
     * still the one the user's session started with, so an administrator's reset or deactivation in
     * between is never overwritten. Returns the new session_version, or null when nothing was saved.
     */
    public function updatePassword(int $id, string $passwordHash, int $expectedSessionVersion): ?int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users
                SET password_hash = :hash, must_change_password = FALSE, session_version = session_version + 1
              WHERE id = :id AND is_active AND session_version = :expected
          RETURNING session_version'
        );
        $stmt->execute(['hash' => $passwordHash, 'id' => $id, 'expected' => $expectedSessionVersion]);
        $version = $stmt->fetchColumn();
        return $version === false ? null : (int) $version;
    }

    /** @param array<string, mixed>|false $row */
    private function map(array|false $row): ?User
    {
        return $row === false ? null : $this->toUser($row);
    }

    /** @param array<string, mixed> $row */
    private function toUser(array $row): User
    {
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
