<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use PharmaFlow\Auth;
use PharmaFlow\Model\OrderSummary;
use PharmaFlow\Model\User;
use PharmaFlow\Repository\UserRepository;
use PharmaFlow\Service\AuthService;
use PharmaFlow\Service\OrderService;
use PharmaFlow\Service\UserRules;
use PharmaFlow\Service\UserService;
use PharmaFlow\ValidationException;

/**
 * M6: deactivate, reactivate, reset password and ward change. The last three that end access also end
 * the user's open sessions at once (SPEC section 4, ADR-013). $_SESSION is a plain array in the CLI.
 */
final class UserAccountActionsTest extends DatabaseTestCase
{
    private const PASSWORD = 'PharmaFlow2026!';
    private const T0 = 1_800_000_000;

    private UserService $service;
    private UserRepository $users;
    private User $admin;

    protected function setUp(): void
    {
        static::reloadDatabase();
        $_SESSION = [];
        $this->service = new UserService();
        $this->users = new UserRepository(self::$pdo);
        $this->admin = $this->user(1);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    private function user(int $id): User
    {
        $user = $this->users->findById($id);
        $this->assertNotNull($user);
        return $user;
    }

    private function signIn(int $userId): void
    {
        Auth::login($this->user($userId), self::T0);
        $this->assertNotNull(Auth::currentUser(true, self::T0));
    }

    private function assertCannotSignIn(string $username, string $password): void
    {
        try {
            (new AuthService())->login($username, $password);
            $this->fail("$username should not be able to sign in");
        } catch (ValidationException $e) {
            $this->assertSame(AuthService::GENERIC_ERROR, $e->getMessage());
        }
    }

    public function testDeactivateBlocksSignInAndEndsTheOpenSession(): void
    {
        $this->signIn(5);
        $this->service->deactivate($this->admin, 5);

        $this->assertFalse($this->user(5)->isActive);
        $this->assertNull(Auth::currentUser(true, self::T0 + 1), 'session ended at once');
        $this->assertCannotSignIn('nurse.sur02', self::PASSWORD);
    }

    public function testDeactivateIncrementsSessionVersion(): void
    {
        $this->service->deactivate($this->admin, 3);
        $this->assertSame(2, $this->user(3)->sessionVersion);
    }

    public function testAdminCannotDeactivateOwnAccount(): void
    {
        try {
            $this->service->deactivate($this->admin, 1);
            $this->fail('own account must not be deactivated');
        } catch (ValidationException $e) {
            $this->assertSame(['form' => UserRules::OWN_DEACTIVATE], $e->errors());
        }
        $this->assertTrue($this->user(1)->isActive);
    }

    public function testAnotherAdminCanBeDeactivated(): void
    {
        $other = $this->service->create($this->admin, 'admin.02', 'admin', null);
        $this->service->deactivate($this->admin, $other->userId);
        $this->assertFalse($this->user($other->userId)->isActive);
    }

    public function testReactivateLetsTheUserSignInAgain(): void
    {
        $this->service->reactivate($this->admin, 9);   // nurse.ort05, seeded inactive
        $this->assertTrue($this->user(9)->isActive);
        $this->assertSame(9, (new AuthService())->login('nurse.ort05', self::PASSWORD)->id);
    }

    public function testResetPasswordReplacesItForcesAChangeAndEndsTheSession(): void
    {
        $this->signIn(6);
        $temporary = $this->service->resetPassword($this->admin, 6);

        $this->assertNull(Auth::currentUser(true, self::T0 + 1), 'session ended at once');
        $this->assertCannotSignIn('nurse.icu03', self::PASSWORD);
        $user = (new AuthService())->login('nurse.icu03', $temporary);
        $this->assertTrue($user->mustChangePassword);
        $this->assertSame(UserRules::TEMPORARY_PASSWORD_LENGTH, strlen($temporary));
    }

    public function testResetIsAllowedOnADeactivatedAccount(): void
    {
        $temporary = $this->service->resetPassword($this->admin, 9);
        $this->assertTrue(password_verify($temporary, $this->user(9)->passwordHash));
        $this->assertFalse($this->user(9)->isActive, 'stays inactive');
    }

    public function testAdminCannotResetOwnPassword(): void
    {
        $before = $this->user(1)->passwordHash;
        try {
            $this->service->resetPassword($this->admin, 1);
            $this->fail('own password must be changed with Change password');
        } catch (ValidationException $e) {
            $this->assertSame(['form' => UserRules::OWN_RESET], $e->errors());
        }
        $this->assertSame($before, $this->user(1)->passwordHash);
    }

    public function testWardChangeEndsTheSessionAndShowsTheNewWardsOrders(): void
    {
        $this->signIn(4);   // nurse.im01, Internal Medicine: orders 1001 and 1006
        $this->assertTrue($this->service->changeWard($this->admin, 4, 2), 'reports that the ward changed');

        $this->assertNull(Auth::currentUser(true, self::T0 + 1), 'session ended at once');
        $moved = $this->user(4);
        $this->assertSame('Surgery', $moved->wardName);
        $ids = array_map(static fn (OrderSummary $o): int => $o->id, (new OrderService())->wardOrders($moved));
        $this->assertContains(1004, $ids);
        $this->assertNotContains(1001, $ids);
        $this->assertNotContains(1006, $ids);
        $wards = self::$pdo->query('SELECT ward_id FROM orders WHERE id IN (1001, 1006)')->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertSame([1, 1], array_map('intval', $wards), 'existing orders keep their original ward');
    }

    /** UX review #29: saving the same ward reports "no change", so the page doesn't say "Ward changed". */
    public function testSameWardChangesNothing(): void
    {
        $this->assertFalse($this->service->changeWard($this->admin, 4, 1));
        $this->assertSame(1, $this->user(4)->sessionVersion);
    }

    public function testWardChangeIsOnlyForNursesAndKnownWards(): void
    {
        foreach ([[2, 3, UserRules::WARD_NOT_ALLOWED], [4, 999, UserRules::WARD_UNKNOWN], [4, null, UserRules::WARD_REQUIRED]] as [$id, $ward, $message]) {
            try {
                $this->service->changeWard($this->admin, $id, $ward);
                $this->fail("ward change of user $id should have been rejected");
            } catch (ValidationException $e) {
                $this->assertSame(['ward_id' => $message], $e->errors());
            }
        }
        $this->assertSame(1, $this->user(4)->wardId);
        $this->assertNull($this->user(2)->wardId);
    }
}
