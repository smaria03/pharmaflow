<?php

declare(strict_types=1);

namespace PharmaFlow;

use PDO;

/** PostgreSQL connection. One shared PDO per request; tests can swap in their own. */
final class Database
{
    private static ?PDO $connection = null;

    /** Opens a new connection with the app's standard settings. */
    public static function connect(string $dsn, string $user, string $password): PDO
    {
        $pdo = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET TIME ZONE 'Europe/Lisbon'");
        return $pdo;
    }

    /** The shared connection, opened on first use from config.local.php. */
    public static function get(): PDO
    {
        if (self::$connection === null) {
            self::$connection = self::connect(
                (string) config('db.dsn'),
                (string) config('db.user'),
                (string) config('db.password', '')
            );
        }
        return self::$connection;
    }

    /** Replaces the shared connection (integration tests point it at pharmaflow_test). */
    public static function useConnection(?PDO $pdo): void
    {
        self::$connection = $pdo;
    }
}
