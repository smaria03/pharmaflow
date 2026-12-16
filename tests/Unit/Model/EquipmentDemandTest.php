<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use DateTimeImmutable;
use DateTimeZone;
use PharmaFlow\Model\DemandLine;
use PharmaFlow\Model\DepartmentDemand;
use PharmaFlow\Model\EquipmentDemand;
use PharmaFlow\Model\EquipmentType;
use PHPUnit\Framework\TestCase;

/** E3 response body (INTEGRATION_SPEC section 5): field names, types and order of the contract (T1). */
final class EquipmentDemandTest extends TestCase
{
    private function demand(): EquipmentDemand
    {
        return new EquipmentDemand(
            'infusion_pump',
            [
                new DepartmentDemand('ICU', 'ICU', 2, 1, [
                    new DemandLine('Vancomycin 1 g vial', 6),
                    new DemandLine('Sodium chloride 0.9% 500 ml bag', 20),
                ]),
                new DepartmentDemand('ONC', 'Oncology', 1, 0, [new DemandLine('Ceftriaxone 1 g vial', 10)]),
            ],
            new DateTimeImmutable('2026-12-16 10:42:00', new DateTimeZone('Europe/Lisbon')),
        );
    }

    public function testToArrayMatchesTheDocumentedExample(): void
    {
        $documented = json_decode(<<<'JSON'
            {
              "type": "infusion_pump",
              "counted_statuses": ["submitted", "in_preparation", "partially_sent"],
              "departments": [
                { "code": "ICU", "name": "ICU", "open_orders": 2, "urgent_orders": 1,
                  "medications": [
                    { "name": "Vancomycin 1 g vial", "quantity_pending": 6 },
                    { "name": "Sodium chloride 0.9% 500 ml bag", "quantity_pending": 20 } ] },
                { "code": "ONC", "name": "Oncology", "open_orders": 1, "urgent_orders": 0,
                  "medications": [ { "name": "Ceftriaxone 1 g vial", "quantity_pending": 10 } ] }
              ],
              "total_open_orders": 3,
              "generated_at": "2026-12-16T10:42:00+00:00"
            }
            JSON, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($documented, $this->demand()->toArray());
    }

    public function testTotalCountsOrdersOfEveryDepartment(): void
    {
        $this->assertSame(3, $this->demand()->totalOpenOrders());
    }

    public function testEmptyDemandStillHasEveryField(): void
    {
        $empty = new EquipmentDemand('defibrillator', [], new DateTimeImmutable('2026-07-01 09:00', new DateTimeZone('Europe/Lisbon')));
        $body = $empty->toArray();

        $this->assertSame('defibrillator', $body['type']);
        $this->assertSame([], $body['departments']);
        $this->assertSame(0, $body['total_open_orders']);
        $this->assertSame('2026-07-01T09:00:00+01:00', $body['generated_at'], 'ISO 8601 with the Lisbon offset (summer)');
        // an empty list must encode as a JSON array, not an object
        $this->assertStringContainsString('"departments":[]', json_encode($body, JSON_THROW_ON_ERROR));
    }

    public function testEquipmentTypeValueIsTheSharedCode(): void
    {
        $this->assertSame('infusion_pump', EquipmentType::InfusionPump->value);
        $this->assertSame([EquipmentType::InfusionPump], EquipmentType::cases());
    }
}
