<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use DateTimeImmutable;
use PharmaFlow\Service\EquipmentDemandService;
use PharmaFlow\UnknownDepartmentException;
use PharmaFlow\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * E3 (INTEGRATION_SPEC section 5): open medication orders that need an infusion pump, per department.
 * T4 (department without orders is absent), T5 (bad input), T7 (only open orders, only pump lines with pending > 0).
 */
final class EquipmentDemandServiceTest extends DatabaseTestCase
{
    private EquipmentDemandService $service;

    protected function setUp(): void
    {
        static::reloadDatabase();   // several tests change orders
        $this->service = new EquipmentDemandService(self::$pdo);
    }

    /** @return array<string, mixed> the response body without generated_at */
    private function body(mixed $type, mixed $department = null): array
    {
        $body = $this->service->demand($type, $department)->toArray();
        unset($body['generated_at']);
        return $body;
    }

    public function testSeedGivesExactlyTheDocumentedExample(): void
    {
        // INTEGRATION_SPEC section 5, E3 example. Medications are sorted by name.
        $this->assertSame([
            'type' => 'infusion_pump',
            'counted_statuses' => ['submitted', 'in_preparation', 'partially_sent'],
            'departments' => [
                ['code' => 'ICU', 'name' => 'ICU', 'open_orders' => 2, 'urgent_orders' => 1, 'medications' => [
                    ['name' => 'Sodium chloride 0.9% 500 ml bag', 'quantity_pending' => 20],
                    ['name' => 'Vancomycin 1 g vial', 'quantity_pending' => 6],
                ]],
                ['code' => 'ONC', 'name' => 'Oncology', 'open_orders' => 1, 'urgent_orders' => 0, 'medications' => [
                    ['name' => 'Ceftriaxone 1 g vial', 'quantity_pending' => 10],
                ]],
            ],
            'total_open_orders' => 3,
        ], $this->body('infusion_pump'));
    }

    public function testGeneratedAtIsNow(): void
    {
        $generated = $this->service->demand('infusion_pump', null)->generatedAt;
        $this->assertEqualsWithDelta(time(), $generated->getTimestamp(), 5);
        $this->assertSame('Europe/Lisbon', $generated->getTimezone()->getName());
    }

    public function testFinishedOrdersDoNotCount(): void
    {
        // #1003 (ICU, Vancomycin) is sent, #1008 (ICU, NaCl) cancelled: ICU disappears
        self::$pdo->exec("UPDATE orders SET status = 'sent' WHERE id = 1003");
        self::$pdo->exec("UPDATE orders SET status = 'cancelled' WHERE id = 1008");
        $this->assertSame(['ONC'], array_column($this->body('infusion_pump')['departments'], 'code'));

        // #1002 (ONC) closed: nothing left
        self::$pdo->exec("UPDATE orders SET status = 'closed' WHERE id = 1002");
        $body = $this->body('infusion_pump');
        $this->assertSame([], $body['departments']);
        $this->assertSame(0, $body['total_open_orders']);
    }

    public function testOrderWhosePumpLinesAreFullySentDoesNotCount(): void
    {
        // Surgery, partially sent: NaCl fully sent, Paracetamol still pending (not a pump medication)
        self::$pdo->exec("
            INSERT INTO orders (id, ward_id, created_by, status) VALUES (2001, 2, 5, 'partially_sent');
            INSERT INTO order_items (id, order_id, medication_id, qty_ordered) VALUES (901, 2001, 5, 10), (902, 2001, 1, 10);
            INSERT INTO shipments (id, order_id, sent_by) VALUES (901, 2001, 2);
            INSERT INTO shipment_items (shipment_id, order_item_id, quantity) VALUES (901, 901, 10);
        ");
        $this->assertNotContains('SURG', array_column($this->body('infusion_pump')['departments'], 'code'));
    }

    public function testPendingIsOrderedMinusSentAndSumsAcrossOrdersOfTheWard(): void
    {
        // a second ICU order: 8 Vancomycin of which 3 sent, plus Heparin 5; and a non-pump line
        self::$pdo->exec("
            INSERT INTO orders (id, ward_id, created_by, status, is_urgent, urgent_reason)
                 VALUES (2002, 3, 6, 'partially_sent', TRUE, 'Sepsis protocol');
            INSERT INTO order_items (id, order_id, medication_id, qty_ordered)
                 VALUES (903, 2002, 13, 8), (904, 2002, 15, 5), (905, 2002, 1, 20);
            INSERT INTO shipments (id, order_id, sent_by) VALUES (902, 2002, 2);
            INSERT INTO shipment_items (shipment_id, order_item_id, quantity) VALUES (902, 903, 3);
        ");
        $icu = $this->body('infusion_pump', 'ICU')['departments'][0];

        $this->assertSame(3, $icu['open_orders']);
        $this->assertSame(2, $icu['urgent_orders']);
        $this->assertSame([
            ['name' => 'Heparin 25,000 IU/5 ml vial', 'quantity_pending' => 5],
            ['name' => 'Sodium chloride 0.9% 500 ml bag', 'quantity_pending' => 20],
            ['name' => 'Vancomycin 1 g vial', 'quantity_pending' => 6 + 5],
        ], $icu['medications']);
    }

    public function testDepartmentFilterReturnsOnlyThatDepartment(): void
    {
        $body = $this->body('infusion_pump', 'ONC');
        $this->assertSame(['ONC'], array_column($body['departments'], 'code'));
        $this->assertSame(1, $body['total_open_orders']);
    }

    public function testKnownDepartmentWithoutOrdersIsAbsent(): void
    {
        // T4: Internal Medicine has open orders, none with a pump medication; Emergency has none at all
        foreach (['IM', 'ED'] as $code) {
            $body = $this->body('infusion_pump', $code);
            $this->assertSame([], $body['departments'], $code);
            $this->assertSame(0, $body['total_open_orders'], $code);
        }
    }

    public function testUnknownTypeGivesEmptyDepartments(): void
    {
        $body = $this->body('defibrillator');
        $this->assertSame('defibrillator', $body['type']);
        $this->assertSame([], $body['departments']);
    }

    public static function unknownDepartments(): iterable
    {
        yield 'MedAsset only' => ['RAD'];
        yield 'lower case'    => ['icu'];
        yield 'made up'       => ['XX'];
        yield 'SQL-ish'       => ["ICU' OR '1'='1"];
    }

    #[DataProvider('unknownDepartments')]
    public function testUnknownDepartmentIsRefused(string $code): void
    {
        $this->expectException(UnknownDepartmentException::class);
        $this->service->demand('infusion_pump', $code);
    }

    public static function invalidParameters(): iterable
    {
        yield 'type missing'       => [null, null, 'type'];
        yield 'type empty'         => ['', null, 'type'];
        yield 'type array'         => [['infusion_pump'], null, 'type'];
        yield 'type too long'      => [str_repeat('a', 101), null, 'type'];
        yield 'type not UTF-8'     => ["infusion\xff", null, 'type'];
        yield 'department empty'   => ['infusion_pump', '', 'department'];
        yield 'department array'   => ['infusion_pump', ['ICU'], 'department'];
    }

    #[DataProvider('invalidParameters')]
    public function testInvalidParametersAreRefused(mixed $type, mixed $department, string $field): void
    {
        try {
            $this->service->demand($type, $department);
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertTrue($e->has($field), "error for $field");
        }
    }

    public function testNewPumpOrderRaisesDemand(): void
    {
        // T8 on PharmaFlow's side: an IV order placed in Emergency appears in the demand
        $before = $this->body('infusion_pump')['total_open_orders'];
        self::$pdo->exec("
            INSERT INTO users (id, username, password_hash, role, ward_id) VALUES (50, 'nurse.ed50', 'x', 'nurse', 9);
            INSERT INTO orders (id, ward_id, created_by) VALUES (2003, 9, 50);
            INSERT INTO order_items (order_id, medication_id, qty_ordered) VALUES (2003, 16, 4);
        ");
        $body = $this->body('infusion_pump');
        $this->assertSame($before + 1, $body['total_open_orders']);
        $ed = array_values(array_filter($body['departments'], fn (array $d) => $d['code'] === 'ED'))[0];
        $this->assertSame('Emergency', $ed['name']);
        $this->assertSame([['name' => 'Insulin 100 IU/ml vial', 'quantity_pending' => 4]], $ed['medications']);
    }

    public function testNowCanBeFixedForTests(): void
    {
        $now = new DateTimeImmutable('2026-12-16T10:42:00+00:00');
        $this->assertSame('2026-12-16T10:42:00+00:00', $this->service->demand('infusion_pump', null, $now)->toArray()['generated_at']);
    }
}
