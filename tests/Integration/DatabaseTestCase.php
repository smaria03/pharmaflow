<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use PDO;
use PharmaFlow\Database;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Base class for tests that need the database (ADR-008).
 * Before each test class, pharmaflow_test is rebuilt from db/schema.sql + db/seed.sql,
 * and the app's shared connection (Database::get()) points at it.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected static PDO $pdo;

    public static function setUpBeforeClass(): void
    {
        $dsn = config('test_db_dsn');
        if (!is_string($dsn) || !str_contains($dsn, 'test')) {
            // Safety net: never wipe a database that is not clearly a test database.
            throw new RuntimeException('config.local.php must set test_db_dsn to a *_test database.');
        }

        static::$pdo = Database::connect($dsn, (string) config('db.user'), (string) config('db.password', ''));
        static::reloadDatabase();
        Database::useConnection(static::$pdo);
    }

    public static function tearDownAfterClass(): void
    {
        Database::useConnection(null);
    }

    /** Drops and recreates every table, then loads the demo data. */
    protected static function reloadDatabase(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['db/schema.sql', 'db/seed.sql'] as $file) {
            $sql = file_get_contents("$root/$file");
            if ($sql === false) {
                throw new RuntimeException("Cannot read $file");
            }
            static::$pdo->exec($sql);
        }
    }
}
