<?php

declare(strict_types=1);

namespace PharmaFlow\Service;

use PharmaFlow\Model\Role;

/** Input rules for user accounts (M6) and the temporary password. Pure: no database. */
final class UserRules
{
    public const USERNAME_FORMAT = 'Use 3 to 40 characters: lowercase letters, digits, dot or underscore';
    public const USERNAME_TAKEN = 'This username is already taken';
    public const ROLE_REQUIRED = 'Choose a role';
    public const WARD_REQUIRED = 'Choose a ward for a nurse';
    public const WARD_NOT_ALLOWED = 'Only nurses have a ward';
    public const WARD_UNKNOWN = 'Choose a ward from the list';
    public const OWN_DEACTIVATE = "You can't deactivate your own account";
    public const LAST_ADMIN = "You can't deactivate the last active administrator";
    public const OWN_RESET = 'Use Change password for your own account';

    public const USERNAME_MAX = 40;
    public const TEMPORARY_PASSWORD_LENGTH = 12;
    /** Letters and digits without lookalikes (0/O, 1/l/I), so it can be read out or copied by hand. */
    public const TEMPORARY_PASSWORD_ALPHABET = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** Usernames are stored lowercase; sign-in lowercases too (AuthService::login). */
    public static function cleanUsername(string $username): string
    {
        return strtolower(trim($username));
    }

    /** Checks a cleaned username against the format (same rule as the users table CHECK). */
    public static function usernameError(string $username): ?string
    {
        return preg_match('/^[a-z0-9._]{3,40}$/D', $username) === 1 ? null : self::USERNAME_FORMAT;
    }

    public static function roleError(string $role): ?string
    {
        return Role::tryFrom($role) === null ? self::ROLE_REQUIRED : null;
    }

    /** Nurses need a ward; pharmacists and administrators must not have one. */
    public static function wardError(Role $role, ?int $wardId): ?string
    {
        if ($role->requiresWard()) {
            return $wardId === null ? self::WARD_REQUIRED : null;
        }
        return $wardId === null ? null : self::WARD_NOT_ALLOWED;
    }

    /** A random temporary password from a cryptographically secure source (random_int). */
    public static function temporaryPassword(): string
    {
        $alphabet = self::TEMPORARY_PASSWORD_ALPHABET;
        $max = strlen($alphabet) - 1;
        $password = '';
        for ($i = 0; $i < self::TEMPORARY_PASSWORD_LENGTH; $i++) {
            $password .= $alphabet[random_int(0, $max)];
        }
        return $password;
    }
}
