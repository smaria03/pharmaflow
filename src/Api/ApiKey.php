<?php

declare(strict_types=1);

namespace PharmaFlow\Api;

/**
 * Checks the X-API-Key header of a REST API call (INTEGRATION_SPEC section 4.2, ADR-019).
 * Keys issued to other apps live only in config.local.php: 'api' => ['inbound_keys' => ['medasset' => '...']].
 */
final class ApiKey
{
    /** Shorter configured keys are treated as not configured, so a placeholder never opens the API. */
    public const MIN_LENGTH = 32;

    /**
     * The name of the app the key was issued to, or null when the key is missing or wrong.
     * Compared in constant time against every configured key.
     */
    public static function client(#[\SensitiveParameter] ?string $given, #[\SensitiveParameter] mixed $configured): ?string
    {
        if ($given === null || $given === '' || !is_array($configured)) {
            return null;
        }
        $match = null;
        foreach ($configured as $client => $key) {
            if (is_string($key) && strlen($key) >= self::MIN_LENGTH && hash_equals($key, $given)) {
                $match = (string) $client;
            }
        }
        return $match;
    }
}
