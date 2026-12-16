<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use PharmaFlow\Integration\MedAssetClient;
use PharmaFlow\Integration\MedAssetUnavailableException;
use PharmaFlow\Model\Equipment;
use PharmaFlow\Model\EquipmentType;
use PharmaFlow\Tests\Support\MedAssetStub;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * PharmaFlow as MedAsset's client (E1) over real HTTP, against tests/stub/medasset.php.
 * T2 (down / slow / broken), T3 (wrong key → 401), T4 (department MedAsset doesn't have).
 */
final class MedAssetClientTest extends TestCase
{
    private static string $url;
    /** @var list<string> */
    private array $logged = [];

    public static function setUpBeforeClass(): void
    {
        self::$url = MedAssetStub::start();
    }

    public static function tearDownAfterClass(): void
    {
        MedAssetStub::stop();
    }

    private function client(?string $url = null, string $key = MedAssetStub::KEY, int $timeoutMs = 1000): MedAssetClient
    {
        return new MedAssetClient($url ?? self::$url, $key, $timeoutMs, function (string $line): void {
            $this->logged[] = $line;
        });
    }

    public function testListsTheDepartmentsPumps(): void
    {
        $pumps = $this->client()->equipment('ICU', EquipmentType::InfusionPump);
        $this->assertSame(['EQ-0001', 'EQ-0007'], array_map(static fn (Equipment $e): string => $e->code, $pumps));
        $this->assertTrue($pumps[0]->available);
        $this->assertSame([], $this->logged);
    }

    public function testUnknownDepartmentMeansNoneRegistered(): void
    {
        // T4: MedAsset has no Internal Medicine (404 unknown_department): not an error
        $this->assertNull($this->client()->equipment('IM', EquipmentType::InfusionPump));
        $this->assertSame([], $this->logged);
    }

    public function testKnownDepartmentWithoutPumpsIsAnEmptyList(): void
    {
        $this->assertSame([], $this->client()->equipment('PED', EquipmentType::InfusionPump));
    }

    public static function failures(): iterable
    {
        yield 'wrong key (T3)'          => ['ICU', 'wrong-key', null, 'HTTP 401'];
        yield 'server error'            => ['SURG', MedAssetStub::KEY, null, 'HTTP 500'];
        yield 'not JSON'                => ['CARD', MedAssetStub::KEY, null, 'unexpected response'];
        yield 'slow (T2)'               => ['SLOW', MedAssetStub::KEY, null, 'timed out'];
        yield '404 that is not the contract (wrong base URL)' => ['ICU', MedAssetStub::KEY, '/wrong', 'HTTP 404'];
    }

    #[DataProvider('failures')]
    public function testFailuresAreReportedAndLoggedWithoutTheKey(string $department, string $key, ?string $suffix, string $logPart): void
    {
        try {
            $this->client($suffix === null ? null : self::$url . $suffix, $key)->equipment($department, EquipmentType::InfusionPump);
            $this->fail('Expected MedAssetUnavailableException');
        } catch (MedAssetUnavailableException) {
        }
        $this->assertCount(1, $this->logged);
        $this->assertStringContainsString($logPart, $this->logged[0]);
        $this->assertStringContainsString("department=$department", $this->logged[0]);
        $this->assertStringNotContainsString(MedAssetStub::KEY, $this->logged[0]);
        $this->assertStringNotContainsString('wrong-key', $this->logged[0]);
    }

    public function testMedAssetDownFailsFast(): void
    {
        $start = microtime(true);
        try {
            $this->client(MedAssetStub::deadUrl())->equipment('ICU', EquipmentType::InfusionPump);
            $this->fail('Expected MedAssetUnavailableException');
        } catch (MedAssetUnavailableException) {
        }
        $this->assertLessThan(1.5, microtime(true) - $start);
        $this->assertCount(1, $this->logged);
    }

    public function testTheDefaultTimeoutIsThreeSeconds(): void
    {
        // T2: a slow MedAsset (5 s) delays the page by at most the 3 s of INTEGRATION_SPEC 4.5
        $client = new MedAssetClient(self::$url, MedAssetStub::KEY, log: static function (): void {
        });
        $start = microtime(true);
        try {
            $client->equipment('SLOW', EquipmentType::InfusionPump);
            $this->fail('Expected MedAssetUnavailableException');
        } catch (MedAssetUnavailableException) {
        }
        $elapsed = microtime(true) - $start;
        $this->assertGreaterThan(2.5, $elapsed);
        $this->assertLessThan(3.5, $elapsed);
    }

    public function testNotConfiguredIsUnavailableWithoutAnyRequest(): void
    {
        foreach ([['', MedAssetStub::KEY], [self::$url, '']] as [$url, $key]) {
            $this->logged = [];
            try {
                $this->client($url, $key)->equipment('ICU', EquipmentType::InfusionPump);
                $this->fail('Expected MedAssetUnavailableException');
            } catch (MedAssetUnavailableException) {
            }
            $this->assertStringContainsString('not configured', $this->logged[0]);
        }
    }

    public function testOnlyHttpAndHttpsUrlsAreUsed(): void
    {
        $this->expectException(MedAssetUnavailableException::class);
        $this->client('file:///etc/passwd?')->equipment('ICU', EquipmentType::InfusionPump);
    }

    public function testPlainHttpOnlyForTheLocalStub(): void
    {
        // security review A3: the key never travels unencrypted to a remote host
        try {
            $this->client('http://medasset.example.org/api/v1')->equipment('ICU', EquipmentType::InfusionPump);
            $this->fail('Expected MedAssetUnavailableException');
        } catch (MedAssetUnavailableException) {
        }
        $this->assertStringContainsString('not configured', $this->logged[0]);
    }

    public function testTimeoutFromConfigIsClampedSoAZeroNeverMeansWaitForever(): void
    {
        $start = microtime(true);
        try {
            $this->client(timeoutMs: 0)->equipment('SLOW', EquipmentType::InfusionPump);
            $this->fail('Expected MedAssetUnavailableException');
        } catch (MedAssetUnavailableException) {
        }
        $this->assertLessThan(1.5, microtime(true) - $start);
    }

    public function testDepartmentIsUrlEncoded(): void
    {
        // a code with characters that would change the query must not reach another department
        $this->assertNull($this->client()->equipment('ICU&department=ONC', EquipmentType::InfusionPump));
    }
}
