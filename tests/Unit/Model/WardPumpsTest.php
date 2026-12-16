<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use PharmaFlow\Model\Equipment;
use PharmaFlow\Model\PumpState;
use PharmaFlow\Model\WardPumps;
use PHPUnit\Framework\TestCase;

/** F1/F3: what a nurse sees about her ward's infusion pumps (INTEGRATION_SPEC section 6, T4, T7). */
final class WardPumpsTest extends TestCase
{
    private static function pump(string $code, bool $available): Equipment
    {
        return new Equipment($code, 'Infusion Pump', 'infusion_pump', 'ICU', 'ICU Room 3', $available);
    }

    public function testSomeAvailable(): void
    {
        $pumps = WardPumps::fromEquipment('ICU', [self::pump('EQ-1', true), self::pump('EQ-2', true), self::pump('EQ-3', false)]);
        $this->assertSame(PumpState::Available, $pumps->state);
        $this->assertSame(2, $pumps->availableCount());
        $this->assertSame(1, $pumps->unavailableCount());
        $this->assertSame('✓ 2 infusion pumps available in ICU', $pumps->message());
    }

    public function testOneAvailableIsSingular(): void
    {
        $pumps = WardPumps::fromEquipment('Cardiology', [self::pump('EQ-1', true)]);
        $this->assertSame('✓ 1 infusion pump available in Cardiology', $pumps->message());
    }

    public function testNoneAvailableIsAWarningWithTheUnavailableCount(): void
    {
        $pumps = WardPumps::fromEquipment('ICU', [self::pump('EQ-1', false), self::pump('EQ-2', false)]);
        $this->assertSame(PumpState::NoneAvailable, $pumps->state);
        $this->assertTrue($pumps->state->isWarning());
        $this->assertSame('⚠ No infusion pump available in ICU (2 unavailable)', $pumps->message());
    }

    public function testNoPumpsListedMeansNotRegistered(): void
    {
        $pumps = WardPumps::fromEquipment('Pediatrics', []);
        $this->assertSame(PumpState::NotRegistered, $pumps->state);
        $this->assertSame('No infusion pumps registered in Pediatrics', $pumps->message());
        $this->assertSame(WardPumps::notRegistered('Pediatrics')->message(), $pumps->message());
    }

    public function testUnknownIsTheNeutralMessage(): void
    {
        $pumps = WardPumps::unknown('ICU');
        $this->assertSame(PumpState::Unknown, $pumps->state);
        $this->assertFalse($pumps->state->isWarning());
        $this->assertSame('Equipment status unavailable right now', $pumps->message());
        $this->assertSame([], $pumps->pumps);
    }

    public function testOnlyNoneAvailableIsAWarning(): void
    {
        $warnings = array_filter(PumpState::cases(), static fn (PumpState $s): bool => $s->isWarning());
        $this->assertSame([PumpState::NoneAvailable], array_values($warnings));
    }

    public function testEquipmentLabel(): void
    {
        $this->assertSame('Available', self::pump('EQ-1', true)->statusLabel());
        $this->assertSame('Unavailable', self::pump('EQ-1', false)->statusLabel());
    }
}
