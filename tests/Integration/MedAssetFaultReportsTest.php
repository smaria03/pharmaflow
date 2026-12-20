<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use PharmaFlow\Integration\IdempotencyKey;
use PharmaFlow\Integration\MedAssetFaultReports;
use PharmaFlow\Integration\MedAssetRejectedException;
use PharmaFlow\Integration\MedAssetUnconfirmedException;
use PharmaFlow\Integration\MedAssetUnavailableException;
use PharmaFlow\Model\FaultReport;
use PharmaFlow\Tests\Support\MedAssetStub;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * F4: PharmaFlow as MedAsset's E2 client over real HTTP, against tests/stub/medasset-faults.php.
 * 201, replay (T6), every error, and one retry with the same Idempotency-Key on timeout / 5xx (T2).
 */
final class MedAssetFaultReportsTest extends TestCase
{
    private const TEXT = 'Screen goes black after a few minutes; alarms still sound.';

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

    private function client(?string $url = null, string $key = MedAssetStub::KEY): MedAssetFaultReports
    {
        return new MedAssetFaultReports($url ?? self::$url, $key, 1000, function (string $line): void {
            $this->logged[] = $line;
        });
    }

    private static function report(string $code = 'EQ-0001', string $description = self::TEXT, string $department = 'ICU'): FaultReport
    {
        return new FaultReport($code, $description, 'nurse.icu03', 'nurse', $department);
    }

    public function testCreatesTheReportAndWorkOrder(): void
    {
        $key = IdempotencyKey::generate();
        $receipt = $this->client()->send(self::report(), $key);
        $this->assertGreaterThan(0, $receipt->workOrderId);
        $this->assertSame('open', $receipt->workOrderState);
        $this->assertSame('EQ-0001', $receipt->equipmentCode);
        $this->assertFalse($receipt->replayed);

        $attempts = MedAssetStub::attempts($key);
        $this->assertCount(1, $attempts);
        $this->assertStringStartsWith('application/json', $attempts[0]['content_type']);
        $this->assertSame([], $this->logged);
    }

    public function testSameKeyAndBodyIsAReplayOfTheSameReport(): void
    {
        // T6: MedAsset answers 200 with the first answer and Idempotent-Replayed: true; no duplicate
        $key = IdempotencyKey::generate();
        $first = $this->client()->send(self::report(), $key);
        $again = $this->client()->send(self::report(), $key);
        $this->assertTrue($again->replayed);
        $this->assertSame($first->faultReportId, $again->faultReportId);
        $this->assertSame($first->workOrderId, $again->workOrderId);
        $this->assertSame($first->createdAt, $again->createdAt);
    }

    public static function rejections(): iterable
    {
        yield '400 not a UUID key'               => [null, self::TEXT, 'not-a-uuid', 400, 'invalid_parameter', []];
        yield '401 wrong key (T3)'               => ['wrong-key', self::TEXT, null, 401, 'unauthorized', []];
        yield '403 forbidden'                    => [null, self::TEXT . ' [stub:403]', null, 403, 'forbidden', []];
        yield '404 unknown equipment'            => [null, self::TEXT, null, 404, 'unknown_equipment', [], 'EQ-9999'];
        yield '409 open repair'                  => [null, self::TEXT, null, 409, 'equipment_unavailable', [], 'EQ-0007'];
        yield '413 too large'                    => [null, str_repeat('a', 20000), null, 413, 'payload_too_large', []];
        yield '415 not JSON'                     => [null, self::TEXT . ' [stub:415]', null, 415, 'unsupported_media_type', []];
        yield '422 description (T5)'             => [null, 'Too short', null, 422, 'validation_failed', ['description']];
        yield '422 department'                   => [null, self::TEXT, null, 422, 'validation_failed', ['reported_by.department'], 'EQ-0001', ''];
    }

    /** @param list<string> $fields */
    #[DataProvider('rejections')]
    public function testErrorsAreRejectionsAndAreNeverRetried(
        ?string $apiKey, string $description, ?string $idempotencyKey, int $status, string $code, array $fields,
        string $equipment = 'EQ-0001', string $department = 'ICU',
    ): void {
        $key = $idempotencyKey ?? IdempotencyKey::generate();
        try {
            $this->client(key: $apiKey ?? MedAssetStub::KEY)->send(self::report($equipment, $description, $department), $key);
            $this->fail('Expected MedAssetRejectedException');
        } catch (MedAssetRejectedException $e) {
            $this->assertSame($status, $e->status);
            $this->assertSame($code, $e->errorCode);
            $this->assertSame($fields, $e->fields);
        }
        $this->assertCount(1, MedAssetStub::attempts($key), 'a 4xx is never retried');
        $this->assertCount(1, $this->logged);
        $this->assertStringContainsString("HTTP $status", $this->logged[0]);
        $this->assertNothingSecretLogged($key, $description);
    }

    public function testSameKeyWithAnotherBodyIsRefused(): void
    {
        $key = IdempotencyKey::generate();
        $this->client()->send(self::report(), $key);
        try {
            $this->client()->send(self::report(description: self::TEXT . ' And it beeps.'), $key);
            $this->fail('Expected MedAssetRejectedException');
        } catch (MedAssetRejectedException $e) {
            $this->assertSame(409, $e->status);
            $this->assertSame('idempotency_key_reused', $e->errorCode);
        }
    }

    public function testServerErrorIsRetriedOnceWithTheSameKey(): void
    {
        $key = IdempotencyKey::generate();
        $description = self::TEXT . ' [stub:503]';
        try {
            $this->client()->send(self::report(description: $description), $key);
            $this->fail('Expected MedAssetUnconfirmedException');
        } catch (MedAssetUnconfirmedException) {
        }
        $this->assertCount(2, MedAssetStub::attempts($key), 'one retry, then give up');
        $this->assertCount(2, $this->logged);
        $this->assertStringContainsString('HTTP 503', $this->logged[1]);
        $this->assertNothingSecretLogged($key, $description);
    }

    public function testTimeoutIsRetriedOnceWithTheSameKey(): void
    {
        // T2: two attempts of at most 1 s each (the test client's timeout), never more
        $key = IdempotencyKey::generate();
        $start = microtime(true);
        try {
            $this->client()->send(self::report(description: self::TEXT . ' [stub:slow]'), $key);
            $this->fail('Expected MedAssetUnconfirmedException');
        } catch (MedAssetUnconfirmedException) {
        }
        $elapsed = microtime(true) - $start;
        $this->assertGreaterThan(1.8, $elapsed);
        $this->assertLessThan(3.0, $elapsed);
        $this->assertStringContainsString('timed out', $this->logged[0]);
        $this->assertCount(2, $this->logged);
        usleep(300_000);   // the stub logs the second attempt when it arrives
        $this->assertCount(2, MedAssetStub::attempts($key));
    }

    public function testAcceptedButNotCreatedIsUnconfirmedAndNotRetried(): void
    {
        // 202 is not in the contract: MedAsset may still create the report, so the nurse must not be told "not sent"
        $key = IdempotencyKey::generate();
        try {
            $this->client()->send(self::report(description: self::TEXT . ' [stub:202]'), $key);
            $this->fail('Expected MedAssetUnconfirmedException');
        } catch (MedAssetUnconfirmedException) {
        }
        $this->assertCount(1, MedAssetStub::attempts($key));
        $this->assertStringContainsString('HTTP 202', $this->logged[0]);
    }

    public function testRetrySucceedsWhenMedAssetRecovers(): void
    {
        $key = IdempotencyKey::generate();
        $receipt = $this->client()->send(self::report(description: self::TEXT . ' [stub:flaky]'), $key);
        $this->assertGreaterThan(0, $receipt->workOrderId);
        $this->assertCount(2, MedAssetStub::attempts($key));
        $this->assertCount(1, $this->logged);   // the failed first attempt
    }

    public function testMedAssetDownIsUnavailable(): void
    {
        $this->expectException(MedAssetUnavailableException::class);
        $this->client(MedAssetStub::deadUrl())->send(self::report(), IdempotencyKey::generate());
    }

    public function testNotConfiguredSendsNothing(): void
    {
        foreach (['', 'http://medasset.example.org/api/v1'] as $url) {
            $this->logged = [];
            try {
                $this->client($url)->send(self::report(), IdempotencyKey::generate());
                $this->fail('Expected MedAssetUnavailableException');
            } catch (MedAssetUnavailableException) {
            }
            $this->assertStringContainsString('not configured', $this->logged[0]);
            $this->assertCount(1, $this->logged, 'a configuration problem is not retried (security review F4)');
        }
    }

    private function assertNothingSecretLogged(string $idempotencyKey, string $description): void
    {
        foreach ($this->logged as $line) {
            $this->assertStringNotContainsString(MedAssetStub::KEY, $line);
            $this->assertStringNotContainsString('wrong-key', $line);
            $this->assertStringNotContainsString($idempotencyKey, $line);
            $this->assertStringNotContainsString(substr($description, 0, 20), $line);
        }
    }
}
