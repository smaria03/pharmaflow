<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use DateTimeImmutable;
use PharmaFlow\Model\Order;
use PharmaFlow\Model\OrderItem;
use PharmaFlow\Model\OrderStatus;
use PHPUnit\Framework\TestCase;

/** M3/M4: sent/pending per item, "N still pending", the order's version for stale-form checks. */
final class OrderTest extends TestCase
{
    public static function item(int $id, int $ordered, int $sent, int $stock = 100): OrderItem
    {
        return new OrderItem(
            id: $id,
            orderId: 1042,
            medicationId: $id,
            medicationName: 'Paracetamol',
            strength: '500 mg',
            form: 'tablet',
            qtyOrdered: $ordered,
            qtySent: $sent,
            qtyPending: $ordered - $sent,
            inStock: $stock,
        );
    }

    /** @param list<OrderItem> $items */
    public static function order(
        array $items,
        string $updatedAt = '2026-11-17 10:42:05.123456+00',
        OrderStatus $status = OrderStatus::PartiallySent,
    ): Order {
        return new Order(
            id: 1042,
            wardId: 1,
            wardName: 'ICU',
            createdBy: 4,
            status: $status,
            isUrgent: false,
            urgentReason: null,
            createdAt: new DateTimeImmutable('2026-11-17 09:00:00+00'),
            updatedAt: new DateTimeImmutable($updatedAt),
            items: $items,
            events: [],
        );
    }

    public function testMaxToSendIsMinOfPendingAndStock(): void
    {
        $this->assertSame(30, self::item(1, 40, 10, 100)->maxToSend());
        $this->assertSame(12, self::item(1, 20, 0, 12)->maxToSend());
        $this->assertSame(0, self::item(1, 30, 20, 0)->maxToSend());
        $this->assertSame(0, self::item(1, 10, 10, 50)->maxToSend());
    }

    public function testPendingItemCountAndNoteCountLinesNotUnits(): void
    {
        $none = self::order([self::item(1, 10, 10), self::item(2, 5, 5)]);
        $this->assertSame(0, $none->pendingItemCount());
        $this->assertNull($none->pendingNote());

        $one = self::order([self::item(1, 30, 20), self::item(2, 5, 5)]);
        $this->assertSame(1, $one->pendingItemCount());
        $this->assertSame('1 item still pending', $one->pendingNote());

        $two = self::order([self::item(1, 30, 20), self::item(2, 5, 0)]);
        $this->assertSame('2 items still pending', $two->pendingNote());
    }

    public function testHasShipmentsWhenAnythingWasSent(): void
    {
        $this->assertFalse(self::order([self::item(1, 10, 0)])->hasShipments());
        $this->assertTrue(self::order([self::item(1, 10, 0), self::item(2, 5, 1)])->hasShipments());
    }

    public function testVersionKeepsMicroseconds(): void
    {
        $a = self::order([], '2026-11-17 10:42:05.123456+00');
        $b = self::order([], '2026-11-17 10:42:05.123457+00');
        $this->assertSame('2026-11-17T10:42:05.123456+00:00', $a->version());
        $this->assertSame($a->version(), self::order([], '2026-11-17 10:42:05.123456+00')->version());
        $this->assertNotSame($a->version(), $b->version());
    }

    /** UX review #5: how much of the pending quantity the shelf can't cover. */
    public function testShortByIsPendingMinusStockNeverNegative(): void
    {
        $this->assertSame(8, self::item(1, 20, 0, 12)->shortBy());
        $this->assertSame(10, self::item(1, 30, 20, 0)->shortBy());
        $this->assertSame(0, self::item(1, 40, 0, 460)->shortBy());
        $this->assertSame(0, self::item(1, 10, 10, 0)->shortBy());   // nothing pending, nothing short
    }

    public function testShortItemsAndPendingItemsKeepOrderOfLines(): void
    {
        $order = self::order([self::item(1, 40, 0, 460), self::item(2, 20, 0, 12), self::item(3, 5, 5, 0)]);
        $this->assertSame([2], array_map(static fn ($i) => $i->id, $order->shortItems()));
        $this->assertSame([1, 2], array_map(static fn ($i) => $i->id, $order->pendingItems()));
    }
}
