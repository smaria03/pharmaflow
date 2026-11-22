<?php

declare(strict_types=1);

namespace PharmaFlow;

use PharmaFlow\Model\TemporaryCredentials;

/**
 * M6, ADR-015: carries a just-issued temporary password across the redirect to the account page, where it is
 * shown once. It expires after TTL_SECONDS, and Auth drops an expired one on every request, so a password
 * whose page was never opened doesn't stay in the session file. $now is injectable for tests.
 */
final class TemporaryPasswordSession
{
    public const TTL_SECONDS = 60;
    private const KEY = 'temporary_password';

    public static function remember(TemporaryCredentials $credentials, ?int $now = null): void
    {
        $_SESSION[self::KEY] = [
            'user_id'   => $credentials->userId,
            'password'  => $credentials->password,
            'issued_at' => $now ?? time(),
        ];
    }

    /** The password for this account if it is still fresh. Always removes it: it is shown at most once. */
    public static function take(int $userId, ?int $now = null): ?string
    {
        $entry = self::fresh($now ?? time());
        unset($_SESSION[self::KEY]);
        return $entry !== null && $entry['user_id'] === $userId ? $entry['password'] : null;
    }

    public static function forgetExpired(?int $now = null): void
    {
        if (array_key_exists(self::KEY, $_SESSION ?? []) && self::fresh($now ?? time()) === null) {
            unset($_SESSION[self::KEY]);
        }
    }

    /** @return array{user_id: int, password: string}|null */
    private static function fresh(int $now): ?array
    {
        $entry = $_SESSION[self::KEY] ?? null;
        if (!is_array($entry) || !is_int($entry['user_id'] ?? null) || !is_string($entry['password'] ?? null)
            || !is_int($entry['issued_at'] ?? null) || $now - $entry['issued_at'] > self::TTL_SECONDS) {
            return null;
        }
        return ['user_id' => $entry['user_id'], 'password' => $entry['password']];
    }
}
