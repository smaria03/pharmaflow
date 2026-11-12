<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use PharmaFlow\Model\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrderStatusTest extends TestCase
{
    /** Allowed transitions from SPEC section 6. Everything not listed is forbidden. */
    private const ALLOWED = [
        'submitted'      => ['in_preparation', 'partially_sent', 'sent', 'closed', 'cancelled'],
        'in_preparation' => ['partially_sent', 'sent', 'closed'],
        'partially_sent' => ['in_preparation', 'partially_sent', 'sent', 'closed'],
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

    public function testShipAndCloseFromEveryOpenStatus(): void
    {
        foreach (OrderStatus::cases() as $status) {
            $this->assertSame($status->isOpen(), $status->canShip(), "canShip {$status->value}");
            $this->assertSame($status->isOpen(), $status->canClose(), "canClose {$status->value}");
        }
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
