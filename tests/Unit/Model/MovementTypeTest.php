<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use PharmaFlow\Model\MovementType;
use PHPUnit\Framework\TestCase;

final class MovementTypeTest extends TestCase
{
    public function testValuesMatchDatabase(): void
    {
        $this->assertSame(
            ['delivery', 'correction', 'shipment'],
            array_map(fn (MovementType $t) => $t->value, MovementType::cases())
        );
    }

    public function testLabels(): void
    {
        $this->assertSame('Delivery', MovementType::Delivery->label());
        $this->assertSame('Correction', MovementType::Correction->label());
        $this->assertSame('Shipment', MovementType::Shipment->label());
    }

    public function testOnlyCorrectionsRequireAReason(): void
    {
        $this->assertFalse(MovementType::Delivery->requiresReason());
        $this->assertTrue(MovementType::Correction->requiresReason());
        $this->assertFalse(MovementType::Shipment->requiresReason());
    }
}
