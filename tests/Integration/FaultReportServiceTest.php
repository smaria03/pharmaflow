<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use LogicException;
use PharmaFlow\Integration\MedAssetClient;
use PharmaFlow\Integration\MedAssetFaultReports;
use PharmaFlow\Model\User;
use PharmaFlow\Repository\UserRepository;
use PharmaFlow\Service\FaultReportRules;
use PharmaFlow\Service\FaultReportService;
use PharmaFlow\Tests\Support\MedAssetStub;
use PharmaFlow\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * F4: a nurse reports a fault on an available pump of her own ward (checked against E1 first), and every answer of
 * MedAsset becomes the message she sees (ADR-020). Stub: ICU EQ-0001 → 201, EQ-0007 → 409; Oncology both unavailable.
 */
final class FaultReportServiceTest extends DatabaseTestCase
{
    private const TEXT = 'Screen goes black after a few minutes; alarms still sound.';

    private static string $url;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$url = MedAssetStub::start();
    }

    public static function tearDownAfterClass(): void
    {
        MedAssetStub::stop();
        parent::tearDownAfterClass();
    }

    private function service(?string $url = null, string $key = MedAssetStub::KEY): FaultReportService
    {
        $quiet = static function (): void {
        };
        return new FaultReportService(
            self::$pdo,
            new MedAssetClient($url ?? self::$url, $key, 1000, $quiet),
            new MedAssetFaultReports($url ?? self::$url, $key, 1000, $quiet),
        );
    }

    private function user(string $username): User
    {
        $user = (new UserRepository(self::$pdo))->findByUsername($username);
        $this->assertNotNull($user);
        return $user;
    }

    /** @return array<string, string> the errors of the refused report */
    private function refused(callable $call): array
    {
        try {
            $call();
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            return $e->errors();
        }
    }

    public function testNurseReportsAFaultOnHerWardsAvailablePump(): void
    {
        $before = count(MedAssetStub::allAttempts());
        $receipt = $this->service()->report($this->user('nurse.icu03'), 'EQ-0001', "  " . self::TEXT . "\n");
        $this->assertMatchesRegularExpression('/^Fault reported to MedAsset \(work order #\d+\)$/', $receipt->confirmation());

        $sent = array_slice(MedAssetStub::allAttempts(), $before);
        $this->assertCount(1, $sent);
        $this->assertSame('EQ-0001', $sent[0]['equipment_code']);
        $this->assertSame(['username' => 'nurse.icu03', 'role' => 'nurse', 'department' => 'ICU'], $sent[0]['reported_by']);
    }

    public function testEverySubmitHasANewKey(): void
    {
        $before = count(MedAssetStub::allAttempts());
        $this->service()->report($this->user('nurse.icu03'), 'EQ-0001', self::TEXT);
        $this->service()->report($this->user('nurse.icu03'), 'EQ-0001', self::TEXT);
        $keys = array_column(array_slice(MedAssetStub::allAttempts(), $before), 'key');
        $this->assertCount(2, array_unique($keys));
    }

    public static function refusedBeforeSending(): iterable
    {
        yield 'description too short'          => ['nurse.icu03', 'EQ-0001', 'Too short', 'description', FaultReportRules::DESCRIPTION_ERROR];
        yield 'another ward\'s device'         => ['nurse.icu03', 'EQ-0002', self::TEXT, 'form', FaultReportRules::NOT_REPORTABLE];
        yield 'unavailable device'             => ['nurse.onc01', 'EQ-0002', self::TEXT, 'form', FaultReportRules::NOT_REPORTABLE];
        yield 'not a device code'              => ['nurse.icu03', 'EQ-0001&x=1', self::TEXT, 'form', FaultReportRules::NOT_REPORTABLE];
        yield 'ward MedAsset does not have'    => ['nurse.im01', 'EQ-0001', self::TEXT, 'form', FaultReportRules::NOT_REPORTABLE];
        yield 'E1 failing (Surgery: 500)'      => ['nurse.sur02', 'EQ-0001', self::TEXT, 'form', FaultReportRules::UNAVAILABLE];
    }

    #[DataProvider('refusedBeforeSending')]
    public function testRefusedBeforeAnythingIsSent(string $username, string $code, string $text, string $field, string $message): void
    {
        $before = count(MedAssetStub::allAttempts());
        $errors = $this->refused(fn () => $this->service()->report($this->user($username), $code, $text));
        $this->assertSame([$field => $message], $errors);
        $this->assertCount($before, MedAssetStub::allAttempts(), 'nothing was sent to MedAsset');
    }

    public function testMedAssetDownIsUnavailable(): void
    {
        $errors = $this->refused(fn () => $this->service(MedAssetStub::deadUrl())->report($this->user('nurse.icu03'), 'EQ-0001', self::TEXT));
        $this->assertSame(['form' => FaultReportRules::UNAVAILABLE], $errors);
    }

    public static function answers(): iterable
    {
        yield '409 equipment_unavailable'      => ['EQ-0007', '', 'form', FaultReportRules::OPEN_REPAIR];
        yield '404 unknown_equipment'          => ['EQ-0001', ' [stub:404]', 'form', FaultReportRules::UNKNOWN_DEVICE];
        yield '403 forbidden'                  => ['EQ-0001', ' [stub:403]', 'form', FaultReportRules::FORBIDDEN];
        yield '422 on the description'         => ['EQ-0001', ' [stub:422-description]', 'description', FaultReportRules::MEDASSET_DESCRIPTION];
        yield '422 on another field'           => ['EQ-0001', ' [stub:422-department]', 'form', FaultReportRules::UNAVAILABLE];
        yield '415'                            => ['EQ-0001', ' [stub:415]', 'form', FaultReportRules::UNAVAILABLE];
        yield '5xx twice'                      => ['EQ-0001', ' [stub:503]', 'form', FaultReportRules::UNCONFIRMED];
        yield '202 accepted'                   => ['EQ-0001', ' [stub:202]', 'form', FaultReportRules::UNCONFIRMED];
    }

    #[DataProvider('answers')]
    public function testMedAssetAnswersBecomeMessages(string $code, string $marker, string $field, string $message): void
    {
        $errors = $this->refused(fn () => $this->service()->report($this->user('nurse.icu03'), $code, self::TEXT . $marker));
        $this->assertSame([$field => $message], $errors);
    }

    public function testWrongKeyIsUnavailable(): void
    {
        // 401 comes from E1 first: the pre-check fails, nothing is reported
        $errors = $this->refused(fn () => $this->service(key: 'wrong-key')->report($this->user('nurse.icu03'), 'EQ-0001', self::TEXT));
        $this->assertSame(['form' => FaultReportRules::UNAVAILABLE], $errors);
    }

    public function testMessages(): void
    {
        $this->assertSame('MedAsset is unavailable right now, your report was not sent', FaultReportRules::UNAVAILABLE);
        $this->assertSame('MedAsset did not confirm your report. Check Ward equipment before reporting again.', FaultReportRules::UNCONFIRMED);
        $this->assertSame('This device already has an open repair in MedAsset', FaultReportRules::OPEN_REPAIR);
        $this->assertSame('MedAsset does not know this device', FaultReportRules::UNKNOWN_DEVICE);
        $this->assertSame('MedAsset did not accept a report for this device from your ward', FaultReportRules::FORBIDDEN);
    }

    public function testOnlyNursesReport(): void
    {
        $this->expectException(LogicException::class);
        $this->service()->report($this->user('pharm.01'), 'EQ-0001', self::TEXT);
    }

    public function testDeviceForTheForm(): void
    {
        $device = $this->service()->device($this->user('nurse.icu03'), 'EQ-0001');
        $this->assertSame('ICU Room 3', $device->location);

        $errors = $this->refused(fn () => $this->service()->device($this->user('nurse.onc01'), 'EQ-0002'));
        $this->assertSame(['form' => FaultReportRules::NOT_REPORTABLE], $errors);
    }
}
