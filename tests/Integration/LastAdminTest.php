<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use PDOException;
use PharmaFlow\Database;
use PharmaFlow\Model\User;
use PharmaFlow\Repository\UserRepository;
use PharmaFlow\Service\UserRules;
use PharmaFlow\Service\UserService;
use PharmaFlow\ValidationException;

/**
 * M6: the last active administrator can't be deactivated, so the system always keeps one.
 * Two admins deactivating each other at once: deactivate locks every active admin row (ascending id)
 * before it counts them, so the second transaction waits, then sees the first one's commit and is refused.
 */
final class LastAdminTest extends DatabaseTestCase
{
    private const LOCK_NOT_AVAILABLE = '55P03';

    private UserService $service;
    private UserRepository $users;

    protected function setUp(): void
    {
        static::reloadDatabase();
        $this->service = new UserService();
        $this->users = new UserRepository(self::$pdo);
    }

    private function user(int $id): User
    {
        $user = $this->users->findById($id);
        $this->assertNotNull($user);
        return $user;
    }

    public function testAnAdminCanBeDeactivatedWhileAnotherStaysActive(): void
    {
        $second = $this->service->create($this->user(1), 'admin.02', 'admin', null);
        $this->service->deactivate($this->user($second->userId), 1);
        $this->assertFalse($this->user(1)->isActive);
    }

    /** What the losing transaction of the race sees once it gets the locks: it must not leave zero admins. */
    public function testTheLastActiveAdminCannotBeDeactivated(): void
    {
        $first = $this->user(1);   // loaded at the start of admin.01's request
        $second = $this->service->create($first, 'admin.02', 'admin', null);
        $this->service->deactivate($this->user($second->userId), 1);   // admin.02 commits first

        try {
            $this->service->deactivate($first, $second->userId);
            $this->fail('the last active administrator must not be deactivated');
        } catch (ValidationException $e) {
            $this->assertSame(['form' => UserRules::LAST_ADMIN], $e->errors());
        }
        $this->assertTrue($this->user($second->userId)->isActive);
    }

    public function testNonAdminAccountsAreNotAffected(): void
    {
        self::$pdo->exec("UPDATE users SET is_active = FALSE WHERE role = 'admin' AND id <> 1");
        $this->service->deactivate($this->user(1), 2);
        $this->assertFalse($this->user(2)->isActive);
    }

    /** Proves the locking: while another transaction holds an active admin row, deactivating an admin waits. */
    public function testDeactivatingAnAdminWaitsForTheAdminRowLocks(): void
    {
        $second = $this->service->create($this->user(1), 'admin.02', 'admin', null);
        $other = Database::connect((string) config('test_db_dsn'), (string) config('db.user'), (string) config('db.password', ''));
        $other->beginTransaction();
        $other->exec('SELECT id FROM users WHERE id = 1 FOR UPDATE');   // e.g. admin.02 deactivating admin.01
        self::$pdo->exec("SET lock_timeout = '300ms'");
        try {
            $this->service->deactivate($this->user(1), $second->userId);
            $this->fail('deactivate must wait for the lock on the other admin row');
        } catch (PDOException $e) {
            $this->assertSame(self::LOCK_NOT_AVAILABLE, $e->getCode());
        } finally {
            self::$pdo->exec('SET lock_timeout = 0');
            $other->rollBack();
        }
        $this->assertTrue($this->user($second->userId)->isActive, 'nothing saved');
    }
}
