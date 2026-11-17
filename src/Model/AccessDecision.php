<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** What a page does with the current request (M9, SPEC section 4). */
enum AccessDecision
{
    case Allow;
    case Login;
    case ChangePassword;
    case Forbidden;

    /**
     * @param list<Role> $roles roles allowed on the page; empty = any signed-in user
     * @param bool $isChangePasswordPage the one page a user with must_change_password may use
     */
    public static function for(?User $user, array $roles, bool $isChangePasswordPage): self
    {
        if ($user === null) {
            return self::Login;
        }
        if ($isChangePasswordPage) {
            return self::Allow;
        }
        if ($user->mustChangePassword) {
            return self::ChangePassword;
        }
        if ($roles !== [] && !in_array($user->role, $roles, true)) {
            return self::Forbidden;
        }
        return self::Allow;
    }
}
