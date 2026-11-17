<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use PharmaFlow\Model\AccessDecision;
use PharmaFlow\Model\Role;
use PharmaFlow\Model\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** M9: who may open which page (SPEC section 4). */
final class AccessDecisionTest extends TestCase
{
    private static function user(Role $role, bool $mustChange = false): User
    {
        return new User(
            id: 1,
            username: 'someone',
            passwordHash: 'x',
            role: $role,
            wardId: $role === Role::Nurse ? 1 : null,
            wardName: $role === Role::Nurse ? 'Internal Medicine' : null,
            isActive: true,
            mustChangePassword: $mustChange,
            sessionVersion: 1,
        );
    }

    public static function cases(): iterable
    {
        yield 'not signed in'                   => [null, [Role::Nurse], false, AccessDecision::Login];
        yield 'not signed in, change password'  => [null, [], true, AccessDecision::Login];
        yield 'nurse on nurse page'             => [self::user(Role::Nurse), [Role::Nurse], false, AccessDecision::Allow];
        yield 'nurse on pharmacy page'          => [self::user(Role::Nurse), [Role::Pharmacist], false, AccessDecision::Forbidden];
        yield 'admin on nurse page'             => [self::user(Role::Admin), [Role::Nurse], false, AccessDecision::Forbidden];
        yield 'pharmacist, one of two roles'    => [self::user(Role::Pharmacist), [Role::Nurse, Role::Pharmacist], false, AccessDecision::Allow];
        yield 'must change, normal page'        => [self::user(Role::Nurse, true), [Role::Nurse], false, AccessDecision::ChangePassword];
        yield 'must change, other role page'    => [self::user(Role::Nurse, true), [Role::Admin], false, AccessDecision::ChangePassword];
        yield 'must change, change password'    => [self::user(Role::Nurse, true), [], true, AccessDecision::Allow];
        yield 'any role on change password'     => [self::user(Role::Admin), [], true, AccessDecision::Allow];
    }

    /** @param list<Role> $roles */
    #[DataProvider('cases')]
    public function testDecision(?User $user, array $roles, bool $isChangePasswordPage, AccessDecision $expected): void
    {
        $this->assertSame($expected, AccessDecision::for($user, $roles, $isChangePasswordPage));
    }
}
