<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use PharmaFlow\Auth;
use PharmaFlow\Model\TemporaryCredentials;
use PharmaFlow\TemporaryPasswordSession;
use PharmaFlow\Repository\UserRepository;
use PharmaFlow\Service\AuthService;

/**
 * M9: the session is re-checked on every request (SPEC section 4).
 * $_SESSION is a plain array in the CLI, and the clock is injected.
 */
final class AuthSessionTest extends DatabaseTestCase
{
    private const T0 = 1_800_000_000;

    private UserRepository $users;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->users = new UserRepository(self::$pdo);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    private function signIn(int $userId): void
    {
        $user = $this->users->findById($userId);
        $this->assertNotNull($user);
        Auth::login($user, self::T0);
    }

    public function testNoSessionMeansNoUser(): void
    {
        $this->assertNull(Auth::currentUser(true, self::T0));
    }

    public function testSignedInUserIsReturned(): void
    {
        $this->signIn(4);
        $this->assertSame('nurse.im01', Auth::currentUser(true, self::T0 + 5)?->username);
    }

    public function testNurseSessionExpiresAfterTenIdleMinutes(): void
    {
        $this->signIn(4);
        $this->assertNotNull(Auth::currentUser(true, self::T0 + 599));
        // activity at T0+599 restarts the clock
        $this->assertNotNull(Auth::currentUser(true, self::T0 + 599 + 599));
        $this->assertNull(Auth::currentUser(true, self::T0 + 599 + 599 + 601));
        $this->assertSame(
            [['type' => 'info', 'message' => 'Your session expired, please sign in again']],
            take_flashes()
        );
        $this->assertNull(Auth::currentUser(true, self::T0 + 2000), 'stays signed out');
    }

    public function testPharmacistSessionLastsThirtyIdleMinutes(): void
    {
        $this->signIn(2);
        $this->assertNotNull(Auth::currentUser(true, self::T0 + 1799));
        $this->assertNull(Auth::currentUser(true, self::T0 + 1799 + 1801));
    }

    public function testPollingDoesNotCountAsActivity(): void
    {
        $this->signIn(4);
        $this->assertNotNull(Auth::currentUser(false, self::T0 + 300));
        $this->assertNotNull(Auth::currentUser(false, self::T0 + 590));
        $this->assertNull(Auth::currentUser(false, self::T0 + 601), 'polls did not extend the session');
    }

    public function testDeactivationEndsTheSessionAtOnce(): void
    {
        $this->signIn(7);
        self::$pdo->exec('UPDATE users SET is_active = FALSE WHERE id = 7');

        $this->assertNull(Auth::currentUser(true, self::T0 + 1));
        $this->assertSame(
            [['type' => 'info', 'message' => 'You have been signed out. Please sign in again.']],
            take_flashes()
        );
    }

    public function testSessionVersionChangeEndsTheSessionAtOnce(): void
    {
        $this->signIn(8);
        self::$pdo->exec('UPDATE users SET session_version = session_version + 1 WHERE id = 8');

        $this->assertNull(Auth::currentUser(true, self::T0 + 1));
    }

    public function testOwnPasswordChangeKeepsTheUserSignedIn(): void
    {
        $this->signIn(3);
        $version = (new AuthService())->changePassword($this->users->findById(3), 'PharmaFlow2026!', 'pharm04-new-pass', 'pharm04-new-pass');
        Auth::refreshSessionVersion($version);

        $this->assertSame('pharm.04', Auth::currentUser(true, self::T0 + 1)?->username);
    }

    /** M6, ADR-015: an unshown temporary password doesn't outlive 60 s, whatever page the admin opens next. */
    public function testEveryRequestDropsAnExpiredTemporaryPassword(): void
    {
        $this->signIn(1);
        TemporaryPasswordSession::remember(new TemporaryCredentials(5, 'nurse.sur02', 'Abc23456789x'), self::T0);
        $this->assertNotNull(Auth::currentUser(true, self::T0 + 30));
        $this->assertArrayHasKey('temporary_password', $_SESSION, 'still fresh');
        $this->assertNotNull(Auth::currentUser(true, self::T0 + 61));
        $this->assertArrayNotHasKey('temporary_password', $_SESSION);
    }

    public function testLogoutClearsTheUser(): void
    {
        $this->signIn(1);
        Auth::logout();
        $this->assertNull(Auth::currentUser(true, self::T0 + 1));
    }
}
