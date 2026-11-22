<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use PharmaFlow\Model\Role;
use PharmaFlow\Model\User;
use PharmaFlow\Repository\UserRepository;
use PharmaFlow\Service\AuthService;
use PharmaFlow\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;

/** M9: sign-in and password change against the seeded test database. */
final class AuthServiceTest extends DatabaseTestCase
{
    private const PASSWORD = 'PharmaFlow2026!';
    private const GENERIC = 'Username or password is incorrect';

    private AuthService $auth;

    protected function setUp(): void
    {
        $this->auth = new AuthService();
    }

    public function testCorrectCredentialsReturnTheUser(): void
    {
        $user = $this->auth->login('nurse.im01', self::PASSWORD);

        $this->assertSame(4, $user->id);
        $this->assertSame(Role::Nurse, $user->role);
        $this->assertSame('Internal Medicine', $user->wardName);
        $this->assertSame('Internal Medicine', $user->area());
        $this->assertFalse($user->mustChangePassword);
    }

    public function testUsernameIsTrimmedAndLowercased(): void
    {
        $this->assertSame(2, $this->auth->login('  Pharm.01 ', self::PASSWORD)->id);
    }

    /** Unknown usernames must cost as much as real ones, or response time reveals which exist. */
    public function testDummyHashSeedAndNewHashesShareOneCost(): void
    {
        $cost = AuthService::HASH_OPTIONS['cost'];
        $dummy = (new \ReflectionClassConstant(AuthService::class, 'DUMMY_HASH'))->getValue();
        $this->assertSame($cost, password_get_info($dummy)['options']['cost'] ?? null, 'dummy hash');

        foreach (self::$pdo->query('SELECT username, password_hash FROM users') as $row) {
            $this->assertSame($cost, password_get_info($row['password_hash'])['options']['cost'] ?? null, $row['username']);
        }

        $this->auth->changePassword($this->user(1), self::PASSWORD, 'admin-new-pass', 'admin-new-pass');
        $hash = self::$pdo->query('SELECT password_hash FROM users WHERE id = 1')->fetchColumn();
        $this->assertSame($cost, password_get_info($hash)['options']['cost'] ?? null, 'new password');
    }

    public static function badCredentials(): iterable
    {
        yield 'wrong password'      => ['nurse.im01', 'wrong-password'];
        yield 'unknown user'        => ['nobody.here', self::PASSWORD];
        yield 'deactivated account' => ['nurse.ort05', self::PASSWORD];
    }

    #[DataProvider('badCredentials')]
    public function testEveryFailureGivesTheSameGenericError(string $username, string $password): void
    {
        try {
            $this->auth->login($username, $password);
            $this->fail('login should have failed');
        } catch (ValidationException $e) {
            $this->assertSame(self::GENERIC, $e->getMessage());
            $this->assertSame(['form' => self::GENERIC], $e->errors());
        }
    }

    public function testEmptyFieldsAreReportedPerField(): void
    {
        try {
            $this->auth->login('  ', '');
            $this->fail('login should have failed');
        } catch (ValidationException $e) {
            $this->assertSame(
                ['username' => 'Enter your username', 'password' => 'Enter your password'],
                $e->errors()
            );
        }
    }

    public function testChangePasswordUpdatesHashClearsFlagAndBumpsVersion(): void
    {
        self::$pdo->exec("UPDATE users SET must_change_password = TRUE WHERE id = 5");

        $version = $this->auth->changePassword($this->user(5), self::PASSWORD, 'a-new-password', 'a-new-password');

        $row = self::$pdo->query('SELECT password_hash, must_change_password, session_version FROM users WHERE id = 5')
            ->fetch();
        $this->assertTrue(password_verify('a-new-password', $row['password_hash']));
        $this->assertFalse($row['must_change_password']);
        $this->assertSame(2, $row['session_version']);
        $this->assertSame(2, $version);
        $this->assertSame(5, $this->auth->login('nurse.sur02', 'a-new-password')->id);
    }

    public function testChangePasswordNeedsTheCurrentPassword(): void
    {
        $this->assertChangeRejected(6, 'not-my-password', 'a-new-password', 'a-new-password', [
            'current_password' => 'Current password is incorrect',
        ]);
    }

    public function testChangePasswordAppliesThePolicy(): void
    {
        $this->assertChangeRejected(6, self::PASSWORD, 'short', 'short', [
            'new_password' => 'Use at least 10 characters',
        ]);
        $this->assertChangeRejected(6, self::PASSWORD, self::PASSWORD, self::PASSWORD, [
            'new_password' => 'Choose a password different from the current one',
        ]);
        $this->assertChangeRejected(6, self::PASSWORD, 'a-new-password', 'another-one!', [
            'confirm_password' => 'The two passwords do not match',
        ]);
    }

    /** @param array<string, string> $expected */
    private function assertChangeRejected(int $userId, string $current, string $new, string $confirm, array $expected): void
    {
        $before = $this->passwordRow($userId);
        try {
            $this->auth->changePassword($this->user($userId), $current, $new, $confirm);
            $this->fail('change should have been rejected');
        } catch (ValidationException $e) {
            $this->assertSame($expected, $e->errors());
        }
        $after = $this->passwordRow($userId);
        $this->assertSame($before, $after, 'nothing is saved');
    }

    private function user(int $id): User
    {
        $user = (new UserRepository(self::$pdo))->findById($id);
        $this->assertNotNull($user);
        return $user;
    }

    /** @return array<string, mixed> */
    private function passwordRow(int $userId): array
    {
        $stmt = self::$pdo->prepare('SELECT password_hash, session_version FROM users WHERE id = :id');
        $stmt->execute(['id' => $userId]);
        return $stmt->fetch();
    }
}
