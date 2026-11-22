<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use DateTimeImmutable;
use PharmaFlow\Model\MovementType;
use PharmaFlow\Model\StockMovement;
use PHPUnit\Framework\TestCase;

/** M8: one row of a medication's movement history. */
final class StockMovementTest extends TestCase
{
    private static function movement(MovementType $type, int $quantity, ?string $reason, ?int $orderId): StockMovement
    {
        return new StockMovement(
            type: $type,
            quantity: $quantity,
            reason: $reason,
            orderId: $orderId,
            username: 'admin.01',
            createdAt: new DateTimeImmutable('2026-11-20 10:42'),
        );
    }

    public function testSignedQuantityShowsPlusForIncreasesAndMinusForDecreases(): void
    {
        $this->assertSame('+200', self::movement(MovementType::Delivery, 200, null, null)->signedQuantity());
        $this->assertSame('-30', self::movement(MovementType::Shipment, -30, null, 1001)->signedQuantity());
        $this->assertSame('-4', self::movement(MovementType::Correction, -4, 'Broken vials', null)->signedQuantity());
    }

    public function testDetailIsTheReasonOrTheOrderNumber(): void
    {
        $this->assertSame('Broken vials', self::movement(MovementType::Correction, -4, 'Broken vials', null)->detail());
        $this->assertSame('Order #1001', self::movement(MovementType::Shipment, -30, null, 1001)->detail());
        $this->assertSame('', self::movement(MovementType::Delivery, 200, null, null)->detail());
    }
}
