<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Integration;

use PharmaFlow\Integration\MedAssetClient;
use PharmaFlow\Integration\MedAssetUnavailableException;
use PharmaFlow\Model\Equipment;
use PharmaFlow\Model\EquipmentType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** T1 (consumer side): PharmaFlow reads MedAsset's E1 response exactly as documented in INTEGRATION_SPEC section 5. */
final class MedAssetParseTest extends TestCase
{
    private const DOCUMENTED = <<<'JSON'
        {
          "department": { "code": "ICU", "name": "Intensive Care Unit" },
          "type": "infusion_pump",
          "counts": { "total": 2, "available": 2, "unavailable": 0 },
          "equipment": [
            { "code": "EQ-0001", "name": "Infusion Pump", "type": "infusion_pump",
              "department": "ICU", "location": "ICU Room 3", "available": true },
            { "code": "EQ-0007", "name": "Infusion Pump", "type": "infusion_pump",
              "department": "ICU", "location": "ICU Room 2", "available": true }
          ]
        }
        JSON;

    /** @return array<string, mixed> */
    private static function documented(): array
    {
        return json_decode(self::DOCUMENTED, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testParsesTheDocumentedExample(): void
    {
        $pumps = MedAssetClient::parseEquipment(self::documented(), EquipmentType::InfusionPump);
        $this->assertEquals([
            new Equipment('EQ-0001', 'Infusion Pump', 'infusion_pump', 'ICU', 'ICU Room 3', true),
            new Equipment('EQ-0007', 'Infusion Pump', 'infusion_pump', 'ICU', 'ICU Room 2', true),
        ], $pumps);
    }

    public function testExtraOptionalFieldsAreIgnored(): void
    {
        // INTEGRATION_SPEC 4.4: adding optional fields is not a breaking change
        $json = self::documented();
        $json['generated_at'] = '2026-12-16T10:00:00+00:00';
        $json['equipment'][0]['serial_number'] = 'SN-1';
        $this->assertCount(2, MedAssetClient::parseEquipment($json, EquipmentType::InfusionPump));
    }

    public function testOtherEquipmentTypesAreLeftOut(): void
    {
        // if MedAsset ever ignores ?type=, PharmaFlow still counts infusion pumps only
        $json = self::documented();
        $json['equipment'][1]['type'] = 'ventilator';
        $pumps = MedAssetClient::parseEquipment($json, EquipmentType::InfusionPump);
        $this->assertSame(['EQ-0001'], array_map(static fn (Equipment $e): string => $e->code, $pumps));
    }

    public function testDevicesOfAnotherDepartmentAreLeftOut(): void
    {
        $json = self::documented();
        $json['equipment'][1]['department'] = 'ONC';
        $pumps = MedAssetClient::parseEquipment($json, EquipmentType::InfusionPump, 'ICU');
        $this->assertSame(['EQ-0001'], array_map(static fn (Equipment $e): string => $e->code, $pumps));
    }

    public function testAtMostAHundredDevicesAreKept(): void
    {
        $json = self::documented();
        $json['equipment'] = array_fill(0, 500, $json['equipment'][0]);
        $this->assertCount(100, MedAssetClient::parseEquipment($json, EquipmentType::InfusionPump, 'ICU'));
    }

    public function testEmptyListAndNullLocationAreFine(): void
    {
        $json = self::documented();
        $json['equipment'] = [];
        $this->assertSame([], MedAssetClient::parseEquipment($json, EquipmentType::InfusionPump));

        $json = self::documented();
        $json['equipment'][0]['location'] = null;
        $this->assertSame('', MedAssetClient::parseEquipment($json, EquipmentType::InfusionPump)[0]->location);
    }

    public static function broken(): iterable
    {
        $doc = self::documented();
        yield 'not an object'             => ['[]'];
        yield 'equipment missing'         => [array_diff_key($doc, ['equipment' => 1])];
        yield 'equipment not a list'      => [['equipment' => 'none'] + $doc];
        yield 'item not an object'        => [['equipment' => ['EQ-0001']] + $doc];
        $bad = $doc; $bad['equipment'][0]['available'] = 'yes';
        yield 'available not boolean'     => [$bad];
        $bad = $doc; unset($bad['equipment'][0]['code']);
        yield 'code missing'              => [$bad];
        $bad = $doc; $bad['equipment'][0]['code'] = 7;
        yield 'code not a string'         => [$bad];
        $bad = $doc; unset($bad['equipment'][1]['type']);
        yield 'type missing'              => [$bad];
    }

    #[DataProvider('broken')]
    public function testUnexpectedShapesAreRefused(mixed $json): void
    {
        $this->expectException(MedAssetUnavailableException::class);
        MedAssetClient::parseEquipment($json, EquipmentType::InfusionPump);
    }
}
