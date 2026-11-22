<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use PharmaFlow\Model\User;
use PharmaFlow\Repository\UserRepository;
use PharmaFlow\Service\AuthService;
use PharmaFlow\Service\UserService;
use PharmaFlow\SessionEndedException;
use PharmaFlow\ValidationException;

/**
 * M9 + M6: an administrator resets or deactivates an account while its user is on Change password.
 * The user's save must not overwrite the administrator's action: changePassword only updates the row
 * while session_version and is_active still match the session (conditional UPDATE). Otherwise nothing
 * is saved and the session ends (SessionEndedException).
 */
final class PasswordChangeRaceTest extends DatabaseTestCase
{
    private const PASSWORD = 'PharmaFlow2026!';
    private const NEW_PASSWORD = 'my-own-new-password';

    private UserRepository $users;
    private UserService $admin;
    private User $adminUser;

    protected function setUp(): void
    {
        static::reloadDatabase();
        $this->users = new UserRepository(self::$pdo);
        $this->admin = new UserService();
        $this->adminUser = $this->user(1);
    }

    private function user(int $id): User
    {
        $user = $this->users->findById($id);
        $this->assertNotNull($user);
        return $user;
    }

    private function assertChangeRefused(User $loadedWithPage): void
    {
        try {
            (new AuthService())->changePassword($loadedWithPage, self::PASSWORD, self::NEW_PASSWORD, self::NEW_PASSWORD);
            $this->fail('the change must be refused');
        } catch (SessionEndedException) {
            $this->addToAssertionCount(1);
        }
        $this->assertFalse(password_verify(self::NEW_PASSWORD, $this->user($loadedWithPage->id)->passwordHash));
    }

    public function testResetBetweenLoadingAndSavingWins(): void
    {
        $nurse = $this->user(5);   // the session's view when Change password was loaded
        $temporary = $this->admin->resetPassword($this->adminUser, 5);

        $this->assertChangeRefused($nurse);

        $after = $this->user(5);
        $this->assertTrue(password_verify($temporary, $after->passwordHash), "the admin's reset stands");
        $this->assertTrue($after->mustChangePassword);
        $this->assertSame(2, $after->sessionVersion);
    }

    public function testDeactivateBetweenLoadingAndSavingWins(): void
    {
        $nurse = $this->user(6);
        $this->admin->deactivate($this->adminUser, 6);

        $this->assertChangeRefused($nurse);

        $after = $this->user(6);
        $this->assertFalse($after->isActive, "the admin's deactivation stands");
        $this->assertTrue(password_verify(self::PASSWORD, $after->passwordHash));
    }

    /** The window after the service's own checks: the UPDATE itself must carry the condition. */
    public function testConditionalUpdateSavesNothingWhenVersionOrActiveChanged(): void
    {
        $hash = password_hash(self::NEW_PASSWORD, PASSWORD_BCRYPT, AuthService::HASH_OPTIONS);

        self::$pdo->exec('UPDATE users SET session_version = session_version + 1 WHERE id = 7');
        $this->assertNull($this->users->updatePassword(7, $hash, 1), 'version changed');

        self::$pdo->exec('UPDATE users SET is_active = FALSE WHERE id = 8');
        $this->assertNull($this->users->updatePassword(8, $hash, 1), 'deactivated');

        $this->assertTrue(password_verify(self::PASSWORD, $this->user(7)->passwordHash));
        $this->assertTrue(password_verify(self::PASSWORD, $this->user(8)->passwordHash));
        $this->assertSame(2, $this->users->updatePassword(4, $hash, 1), 'unchanged row is updated');
    }

    public function testValidationErrorsStillComeFirstWhenNothingChanged(): void
    {
        $this->expectException(ValidationException::class);
        (new AuthService())->changePassword($this->user(3), 'wrong-current', self::NEW_PASSWORD, self::NEW_PASSWORD);
    }
}
