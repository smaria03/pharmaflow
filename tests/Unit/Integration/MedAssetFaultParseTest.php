<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Integration;

use PharmaFlow\Integration\MedAssetFaultReports;
use PharmaFlow\Integration\MedAssetUnavailableException;
use PharmaFlow\Model\FaultReport;
use PharmaFlow\Model\FaultReportReceipt;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** T1 (consumer side) for E2: the request PharmaFlow builds and the answers it reads, as in INTEGRATION_SPEC 5 (v1.1). */
final class MedAssetFaultParseTest extends TestCase
{
    private const DOCUMENTED_201 = <<<'JSON'
        { "fault_report_id": 11, "work_order_id": 11, "work_order_state": "open",
          "created_at": "2026-12-20T10:42:00+00:00",
          "equipment": { "code": "EQ-0002", "name": "Infusion Pump", "department": "ICU" } }
        JSON;

    /** @return array<string, mixed> */
    private static function documented(): array
    {
        return json_decode(self::DOCUMENTED_201, true, 512, JSON_THROW_ON_ERROR);
    }

    private static function report(): FaultReport
    {
        return new FaultReport('EQ-0002', 'Screen goes black after a few minutes; alarms still sound.', 'nurse.icu03', 'nurse', 'ICU');
    }

    public function testBodyIsTheDocumentedShape(): void
    {
        $this->assertSame([
            'equipment_code' => 'EQ-0002',
            'description'    => 'Screen goes black after a few minutes; alarms still sound.',
            'reported_by'    => ['username' => 'nurse.icu03', 'role' => 'nurse', 'department' => 'ICU'],
            'source'         => 'pharmaflow',
        ], json_decode(MedAssetFaultReports::body(self::report()), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testBodyKeepsTextAsTyped(): void
    {
        $report = new FaultReport('EQ-0002', "Écran noir / \"alarme\" <b>", 'nurse.icu03', 'nurse', 'ICU');
        $this->assertStringContainsString('Écran noir / \"alarme\" <b>', MedAssetFaultReports::body($report));
    }

    public function testHeadersCarryTheIdempotencyKeyAndJsonType(): void
    {
        $key = '0b9f8a3e-6c1d-4f2a-9e7b-5d4c3b2a1f00';
        $this->assertSame(
            ['Content-Type: application/json', 'Idempotency-Key: ' . $key],
            MedAssetFaultReports::headers($key)
        );
    }

    public function testParsesTheDocumented201(): void
    {
        $this->assertEquals(
            new FaultReportReceipt(11, 11, 'open', '2026-12-20T10:42:00+00:00', 'EQ-0002', 'Infusion Pump', 'ICU', false),
            MedAssetFaultReports::parseReceipt(self::documented(), false)
        );
    }

    public function testAReplayIsTheSameReceipt(): void
    {
        $receipt = MedAssetFaultReports::parseReceipt(self::documented(), true);
        $this->assertTrue($receipt->replayed);
        $this->assertSame(11, $receipt->workOrderId);
    }

    public function testConfirmationNamesTheWorkOrder(): void
    {
        $receipt = MedAssetFaultReports::parseReceipt(self::documented(), false);
        $this->assertSame('Fault reported to MedAsset (work order #11)', $receipt->confirmation());
    }

    public function testExtraFieldsAreIgnored(): void
    {
        $json = self::documented() + ['priority' => 'high'];
        $json['equipment']['location'] = 'ICU Room 3';
        $this->assertSame(11, MedAssetFaultReports::parseReceipt($json, false)->faultReportId);
    }

    public static function broken(): iterable
    {
        $doc = self::documented();
        yield 'not an object'             => ['"created"'];
        yield 'id missing'                => [array_diff_key($doc, ['fault_report_id' => 1])];
        yield 'work order id a string'    => [['work_order_id' => '11'] + $doc];
        yield 'work order id zero'        => [['work_order_id' => 0] + $doc];
        yield 'state missing'             => [array_diff_key($doc, ['work_order_state' => 1])];
        yield 'created_at not a string'   => [['created_at' => 5] + $doc];
        yield 'equipment missing'         => [array_diff_key($doc, ['equipment' => 1])];
        $bad = $doc; unset($bad['equipment']['name']);
        yield 'equipment name missing'    => [$bad];
    }

    #[DataProvider('broken')]
    public function testUnexpectedShapesAreRefused(mixed $json): void
    {
        $this->expectException(MedAssetUnavailableException::class);
        MedAssetFaultReports::parseReceipt($json, false);
    }

    public function testErrorCodeAndFieldList(): void
    {
        $body = '{"error":{"code":"validation_failed","message":"Invalid","fields":["description","reported_by.department"]}}';
        $rejection = MedAssetFaultReports::rejection(422, $body);
        $this->assertSame(422, $rejection->status);
        $this->assertSame('validation_failed', $rejection->errorCode);
        $this->assertSame(['description', 'reported_by.department'], $rejection->fields);
        $this->assertTrue($rejection->hasField('reported_by.department'));
        $this->assertFalse($rejection->hasField('equipment_code'));
    }

    public function testErrorWithoutFields(): void
    {
        $rejection = MedAssetFaultReports::rejection(409, '{"error":{"code":"equipment_unavailable","message":"Open repair"}}');
        $this->assertSame('equipment_unavailable', $rejection->errorCode);
        $this->assertSame([], $rejection->fields);
    }

    public static function oddErrors(): iterable
    {
        yield 'not JSON (e.g. a 413 from Apache)' => ['<html>Too large</html>'];
        yield 'fields not a list'                 => ['{"error":{"code":"validation_failed","fields":"description"}}'];
        yield 'field names not strings'           => ['{"error":{"code":"validation_failed","fields":[1,2]}}'];
    }

    #[DataProvider('oddErrors')]
    public function testOddErrorBodiesNeverBreakTheMapping(string $body): void
    {
        $rejection = MedAssetFaultReports::rejection(422, $body);
        $this->assertSame([], $rejection->fields);
        $this->assertSame(422, $rejection->status);
    }
}
