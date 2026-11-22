<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use PharmaFlow\Model\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrderStatusTest extends TestCase
{
    /**
     * Allowed transitions from SPEC section 6. Everything not listed is forbidden. Confirm shipment only from
     * in_preparation (S2 is a gate); Stop preparing (S2b) returns to submitted, or partially_sent after a shipment.
     */
    private const ALLOWED = [
        'submitted'      => ['in_preparation', 'closed', 'cancelled'],
        'in_preparation' => ['submitted', 'partially_sent', 'sent', 'closed'],
        'partially_sent' => ['in_preparation', 'closed'],
        'sent'           => [],
        'closed'         => [],
        'cancelled'      => [],
    ];

    public static function everyPair(): iterable
    {
        foreach (OrderStatus::cases() as $from) {
            foreach (OrderStatus::cases() as $to) {
                yield "{$from->value} -> {$to->value}" => [$from, $to];
            }
        }
    }

    #[DataProvider('everyPair')]
    public function testTransitionMatrixMatchesSpec(OrderStatus $from, OrderStatus $to): void
    {
        $expected = in_array($to->value, self::ALLOWED[$from->value], true);
        $this->assertSame($expected, $from->canTransitionTo($to));
    }

    public function testValuesMatchDatabase(): void
    {
        $this->assertSame(
            ['submitted', 'in_preparation', 'partially_sent', 'sent', 'closed', 'cancelled'],
            array_map(fn (OrderStatus $s) => $s->value, OrderStatus::cases())
        );
    }

    public function testLabels(): void
    {
        $this->assertSame('Submitted', OrderStatus::Submitted->label());
        $this->assertSame('In preparation', OrderStatus::InPreparation->label());
        $this->assertSame('Partially sent', OrderStatus::PartiallySent->label());
        $this->assertSame('Sent', OrderStatus::Sent->label());
        $this->assertSame('Closed – not fully supplied', OrderStatus::Closed->label());
        $this->assertSame('Cancelled', OrderStatus::Cancelled->label());
    }

    public function testOpenAndFinal(): void
    {
        $this->assertSame(
            [OrderStatus::Submitted, OrderStatus::InPreparation, OrderStatus::PartiallySent],
            OrderStatus::open()
        );
        foreach (OrderStatus::cases() as $status) {
            $this->assertNotSame($status->isOpen(), $status->isFinal(), $status->value);
        }
        $this->assertTrue(OrderStatus::Sent->isFinal());
        $this->assertTrue(OrderStatus::Closed->isFinal());
        $this->assertTrue(OrderStatus::Cancelled->isFinal());
    }

    public function testStartPreparingOnlyFromSubmittedOrPartiallySent(): void
    {
        $allowed = array_filter(OrderStatus::cases(), fn (OrderStatus $s) => $s->canStartPreparing());
        $this->assertSame([OrderStatus::Submitted, OrderStatus::PartiallySent], array_values($allowed));
    }

    /** S2 is a gate: Confirm shipment only after Start preparing. Close stays allowed from every open status. */
    public function testShipOnlyInPreparationAndCloseFromEveryOpenStatus(): void
    {
        $shippable = array_filter(OrderStatus::cases(), fn (OrderStatus $s) => $s->canShip());
        $this->assertSame([OrderStatus::InPreparation], array_values($shippable));
        foreach (OrderStatus::cases() as $status) {
            $this->assertSame($status->isOpen(), $status->canClose(), "canClose {$status->value}");
        }
    }

    /** S2b: Stop preparing only from in_preparation, back to where the order was. */
    public function testStopPreparing(): void
    {
        $allowed = array_filter(OrderStatus::cases(), fn (OrderStatus $s) => $s->canStopPreparing());
        $this->assertSame([OrderStatus::InPreparation], array_values($allowed));
        $this->assertSame(OrderStatus::Submitted, OrderStatus::afterStopPreparing(hasShipments: false));
        $this->assertSame(OrderStatus::PartiallySent, OrderStatus::afterStopPreparing(hasShipments: true));
    }

    public function testCancelOnlyWhileSubmitted(): void
    {
        $allowed = array_filter(OrderStatus::cases(), fn (OrderStatus $s) => $s->canCancel());
        $this->assertSame([OrderStatus::Submitted], array_values($allowed));
    }

    public function testStatusAfterShipment(): void
    {
        $this->assertSame(OrderStatus::Sent, OrderStatus::afterShipment(allSent: true));
        $this->assertSame(OrderStatus::PartiallySent, OrderStatus::afterShipment(allSent: false));
    }
}
