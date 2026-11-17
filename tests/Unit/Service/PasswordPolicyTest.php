<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Service;

use PharmaFlow\Service\PasswordPolicy;
use PHPUnit\Framework\TestCase;

/** M9: new password is at least 10 characters, different from the current one, typed twice. */
final class PasswordPolicyTest extends TestCase
{
    private static string $currentHash;

    public static function setUpBeforeClass(): void
    {
        self::$currentHash = password_hash('PharmaFlow2026!', PASSWORD_DEFAULT);
    }

    public function testValidPasswordHasNoErrors(): void
    {
        $this->assertSame([], PasswordPolicy::errors(self::$currentHash, 'abcdefghij', 'abcdefghij'));
    }

    public function testNineCharactersIsTooShort(): void
    {
        $errors = PasswordPolicy::errors(self::$currentHash, 'abcdefghi', 'abcdefghi');
        $this->assertSame(['new_password' => 'Use at least 10 characters'], $errors);
    }

    public function testLengthCountsCharactersNotBytes(): void
    {
        // 9 characters but 18 bytes: still too short
        $nine = str_repeat('é', 9);
        $this->assertArrayHasKey('new_password', PasswordPolicy::errors(self::$currentHash, $nine, $nine));
        $ten = str_repeat('é', 10);
        $this->assertSame([], PasswordPolicy::errors(self::$currentHash, $ten, $ten));
    }

    public function testSameAsCurrentIsRejected(): void
    {
        $errors = PasswordPolicy::errors(self::$currentHash, 'PharmaFlow2026!', 'PharmaFlow2026!');
        $this->assertSame(['new_password' => 'Choose a password different from the current one'], $errors);
    }

    public function testRepeatMustMatch(): void
    {
        $errors = PasswordPolicy::errors(self::$currentHash, 'abcdefghij', 'abcdefghiJ');
        $this->assertSame(['confirm_password' => 'The two passwords do not match'], $errors);
    }

    public function testShortAndMismatchedReportsBothFields(): void
    {
        $errors = PasswordPolicy::errors(self::$currentHash, 'short', 'other');
        $this->assertSame(['new_password', 'confirm_password'], array_keys($errors));
    }
}
