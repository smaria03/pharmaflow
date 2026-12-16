<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use LogicException;
use PharmaFlow\Integration\MedAssetClient;
use PharmaFlow\Model\PumpState;
use PharmaFlow\Model\User;
use PharmaFlow\Repository\UserRepository;
use PharmaFlow\Service\EquipmentService;
use PharmaFlow\Tests\Support\MedAssetStub;
use PHPUnit\Framework\Attributes\DataProvider;

/** F1/F3: the nurse's ward pumps, from her ward's department code to the message (T2, T4, T7). */
final class EquipmentServiceTest extends DatabaseTestCase
{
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

    private function service(?string $url = null): EquipmentService
    {
        $client = new MedAssetClient($url ?? self::$url, MedAssetStub::KEY, 1000, static function (): void {
        });
        return new EquipmentService(self::$pdo, $client);
    }

    private function user(string $username): User
    {
        $user = (new UserRepository(self::$pdo))->findByUsername($username);
        $this->assertNotNull($user);
        return $user;
    }

    public static function wards(): iterable
    {
        yield 'ICU: available'            => ['nurse.icu03', PumpState::Available, '✓ 2 infusion pumps available in ICU', 2];
        yield 'Oncology: none available'  => ['nurse.onc01', PumpState::NoneAvailable, '⚠ No infusion pump available in Oncology (2 unavailable)', 2];
        yield 'IM: MedAsset 404 (T4)'     => ['nurse.im01', PumpState::NotRegistered, 'No infusion pumps registered in Internal Medicine', 0];
        yield 'Pediatrics: empty list'    => ['nurse.ped01', PumpState::NotRegistered, 'No infusion pumps registered in Pediatrics', 0];
        yield 'Surgery: MedAsset 500'     => ['nurse.sur02', PumpState::Unknown, 'Equipment status unavailable right now', 0];
    }

    #[DataProvider('wards')]
    public function testWardPumps(string $username, PumpState $state, string $message, int $listed): void
    {
        $pumps = $this->service()->wardPumps($this->user($username));
        $this->assertSame($state, $pumps->state);
        $this->assertSame($message, $pumps->message());
        $this->assertCount($listed, $pumps->pumps);
    }

    public function testMedAssetDownGivesTheNeutralMessage(): void
    {
        $pumps = $this->service(MedAssetStub::deadUrl())->wardPumps($this->user('nurse.icu03'));
        $this->assertSame(PumpState::Unknown, $pumps->state);
        $this->assertSame('Equipment status unavailable right now', $pumps->message());
    }

    public function testOnlyNursesHaveAWard(): void
    {
        $this->expectException(LogicException::class);
        $this->service()->wardPumps($this->user('pharm.01'));
    }

    public function testMedicationsKnowWhetherTheyNeedAPump(): void
    {
        // T7: the warning is only for pump-dependent lines; the catalog carries the flag to the form
        $catalog = (new \PharmaFlow\Service\OrderService(self::$pdo))->catalog();
        $flagged = array_values(array_map(
            static fn ($m): string => $m->name,
            array_filter($catalog, static fn ($m): bool => $m->requiresEquipment !== null)
        ));
        $this->assertSame(['Ceftriaxone', 'Heparin', 'Insulin', 'Sodium chloride 0.9%', 'Vancomycin'], $flagged);
    }
}
