<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Api;

use PharmaFlow\Api\ApiKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** E3 authentication (INTEGRATION_SPEC section 4.2, T3): which X-API-Key values are accepted. */
final class ApiKeyTest extends TestCase
{
    private const KEYS = ['medasset' => 'k3y-for-medasset-0123456789abcdef'];

    public function testTheIssuedKeyIsAcceptedAndNamesTheClient(): void
    {
        $this->assertSame('medasset', ApiKey::client('k3y-for-medasset-0123456789abcdef', self::KEYS));
    }

    public static function rejected(): iterable
    {
        yield 'missing header'    => [null, self::KEYS];
        yield 'empty header'      => ['', self::KEYS];
        yield 'wrong key'         => ['wrong', self::KEYS];
        yield 'prefix of the key' => ['k3y-for-medasset', self::KEYS];
        yield 'key + extra'       => ['k3y-for-medasset-0123456789abcdefX', self::KEYS];
        yield 'different case'    => ['K3Y-FOR-MEDASSET-0123456789ABCDEF', self::KEYS];
        yield 'no keys in config' => ['anything', []];
        yield 'empty configured key never matches an empty header' => ['', ['medasset' => '']];
        yield 'non-string config' => ['1', ['medasset' => 1]];
        yield 'config not an array' => ['x', null];
    }

    #[DataProvider('rejected')]
    public function testOtherValuesAreRejected(?string $given, mixed $configured): void
    {
        $this->assertNull(ApiKey::client($given, $configured));
    }

    public function testShortConfiguredKeysAreRefused(): void
    {
        // a weak key in config.local.php is treated as not configured
        $this->assertNull(ApiKey::client('short', ['medasset' => 'short']));
    }
}
