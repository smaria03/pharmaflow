<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Service;

use PharmaFlow\Model\Role;
use PharmaFlow\Service\PasswordPolicy;
use PharmaFlow\Service\UserRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** M6: username, role and ward rules for a new account, and the temporary password. */
final class UserRulesTest extends TestCase
{
    public function testUsernameIsTrimmedAndLowercased(): void
    {
        $this->assertSame('nurse.x', UserRules::cleanUsername("  Nurse.X \t"));
    }

    public static function validUsernames(): iterable
    {
        yield 'three characters' => ['abc'];
        yield 'forty characters' => [str_repeat('a', 40)];
        yield 'dot, underscore, digits' => ['nurse.icu_03'];
    }

    #[DataProvider('validUsernames')]
    public function testValidUsernameHasNoError(string $username): void
    {
        $this->assertNull(UserRules::usernameError($username));
    }

    public static function invalidUsernames(): iterable
    {
        yield 'empty' => [''];
        yield 'two characters' => ['ab'];
        yield 'forty-one characters' => [str_repeat('a', 41)];
        yield 'inner space' => ['nurse x'];
        yield 'hyphen' => ['nurse-x'];
        yield 'accented letter' => ['enfermeiré'];
        yield 'uppercase (not cleaned)' => ['Nurse.x'];
        yield 'trailing newline' => ["nurse.x\n"];
    }

    #[DataProvider('invalidUsernames')]
    public function testInvalidUsernameIsRejected(string $username): void
    {
        $this->assertSame(UserRules::USERNAME_FORMAT, UserRules::usernameError($username));
    }

    public function testRoleMustBeKnown(): void
    {
        $this->assertNull(UserRules::roleError('pharmacist'));
        $this->assertSame(UserRules::ROLE_REQUIRED, UserRules::roleError(''));
        $this->assertSame(UserRules::ROLE_REQUIRED, UserRules::roleError('superuser'));
    }

    public function testWardIsRequiredForNursesOnly(): void
    {
        $this->assertNull(UserRules::wardError(Role::Nurse, 3));
        $this->assertSame(UserRules::WARD_REQUIRED, UserRules::wardError(Role::Nurse, null));
        $this->assertNull(UserRules::wardError(Role::Pharmacist, null));
        $this->assertSame(UserRules::WARD_NOT_ALLOWED, UserRules::wardError(Role::Pharmacist, 3));
        $this->assertSame(UserRules::WARD_NOT_ALLOWED, UserRules::wardError(Role::Admin, 1));
    }

    public function testTemporaryPasswordIsLongEnoughAndUnambiguous(): void
    {
        $password = UserRules::temporaryPassword();
        $this->assertSame(UserRules::TEMPORARY_PASSWORD_LENGTH, strlen($password));
        $this->assertGreaterThanOrEqual(PasswordPolicy::MIN_LENGTH, strlen($password));
        $this->assertMatchesRegularExpression('/^[' . preg_quote(UserRules::TEMPORARY_PASSWORD_ALPHABET, '/') . ']+$/D', $password);
        foreach (['0', 'O', '1', 'l', 'I'] as $ambiguous) {
            $this->assertStringNotContainsString($ambiguous, UserRules::TEMPORARY_PASSWORD_ALPHABET);
        }
    }

    public function testTemporaryPasswordsDiffer(): void
    {
        $passwords = array_map(static fn (): string => UserRules::temporaryPassword(), range(1, 20));
        $this->assertCount(20, array_unique($passwords));
    }
}
