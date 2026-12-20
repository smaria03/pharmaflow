<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Integration;

use PharmaFlow\Integration\IdempotencyKey;
use PHPUnit\Framework\TestCase;

/** F4 / E2: every fault report gets a new UUID v4 as its Idempotency-Key. */
final class IdempotencyKeyTest extends TestCase
{
    private const UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    public function testIsAUuidVersion4(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $this->assertMatchesRegularExpression(self::UUID_V4, IdempotencyKey::generate());
        }
    }

    public function testEveryKeyIsNew(): void
    {
        $keys = array_map(static fn (): string => IdempotencyKey::generate(), range(1, 200));
        $this->assertCount(200, array_unique($keys));
    }
}
