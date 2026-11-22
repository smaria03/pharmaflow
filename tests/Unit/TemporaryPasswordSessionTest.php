<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit;

use PharmaFlow\Model\TemporaryCredentials;
use PharmaFlow\TemporaryPasswordSession;
use PHPUnit\Framework\TestCase;

/**
 * M6, ADR-015: a temporary password waits in the session for the redirect to the account page, is shown
 * once, and expires after 60 seconds even if that page is never opened. $_SESSION is a plain array in the CLI.
 */
final class TemporaryPasswordSessionTest extends TestCase
{
    private const T0 = 1_800_000_000;

    protected function setUp(): void
    {
        $_SESSION = [];
        TemporaryPasswordSession::remember(new TemporaryCredentials(7, 'nurse.x', 'Abc23456789x'), self::T0);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testShownOnceForItsAccount(): void
    {
        $this->assertSame('Abc23456789x', TemporaryPasswordSession::take(7, self::T0 + 2));
        $this->assertNull(TemporaryPasswordSession::take(7, self::T0 + 3), 'second view shows nothing');
        $this->assertSame([], $_SESSION);
    }

    public function testAnotherAccountPageNeverShowsItAndDiscardsIt(): void
    {
        $this->assertNull(TemporaryPasswordSession::take(8, self::T0 + 1));
        $this->assertNull(TemporaryPasswordSession::take(7, self::T0 + 2));
    }

    public function testExpiresAfterSixtySeconds(): void
    {
        $this->assertSame(60, TemporaryPasswordSession::TTL_SECONDS);
        $this->assertNull(TemporaryPasswordSession::take(7, self::T0 + 61));
        $this->assertSame([], $_SESSION, 'removed, not left in the session file');
    }

    public function testStillShownAtSixtySeconds(): void
    {
        $this->assertSame('Abc23456789x', TemporaryPasswordSession::take(7, self::T0 + 60));
    }

    public function testForgetExpiredKeepsAFreshOneAndRemovesAnOldOne(): void
    {
        TemporaryPasswordSession::forgetExpired(self::T0 + 30);
        $this->assertNotSame([], $_SESSION);
        TemporaryPasswordSession::forgetExpired(self::T0 + 61);
        $this->assertSame([], $_SESSION);
    }

    public function testMalformedSessionValueIsIgnored(): void
    {
        $_SESSION = ['temporary_password' => 'not-an-array'];
        $this->assertNull(TemporaryPasswordSession::take(7, self::T0));
        $this->assertSame([], $_SESSION);
    }
}
