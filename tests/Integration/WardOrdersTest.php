<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use DateTimeImmutable;
use LogicException;
use PharmaFlow\Model\OrderEvent;
use PharmaFlow\Model\OrderStatus;
use PharmaFlow\Model\OrderSummary;
use PharmaFlow\Model\User;
use PharmaFlow\Repository\UserRepository;
use PharmaFlow\Service\OrderService;
use PharmaFlow\Service\ShipmentService;

/** M5: the nurse follows their own ward's orders. Seed orders of ward 1: 1001 (sent) and 1006 (urgent). */
final class WardOrdersTest extends DatabaseTestCase
{
    private OrderService $orders;
    private User $nurse;        // nurse.im01, Internal Medicine (ward 1)

    protected function setUp(): void
    {
        static::reloadDatabase();   // tests add orders
        $this->orders = new OrderService();
        $this->nurse = $this->user(4);
    }

    private function user(int $id): User
    {
        $user = (new UserRepository(self::$pdo))->findById($id);
        $this->assertNotNull($user);
        return $user;
    }

    /** @return list<int> */
    private function ids(): array
    {
        return array_map(fn (OrderSummary $o): int => $o->id, $this->orders->wardOrders($this->nurse));
    }

    /** Inserts an order of ward 1 with the given age (created) and finish time (updated); returns its id. */
    private function insertOrder(OrderStatus $status, string $createdAgo, string $updatedAgo): int
    {
        $stmt = self::$pdo->prepare(
            "INSERT INTO orders (ward_id, created_by, status, created_at, updated_at)
             VALUES (1, 4, :status, now() - CAST(:created AS interval), now() - CAST(:updated AS interval))
             RETURNING id"
        );
        $stmt->execute(['status' => $status->value, 'created' => $createdAgo, 'updated' => $updatedAgo]);
        return (int) $stmt->fetchColumn();
    }

    public function testListsOnlyOwnWardsOrdersNewestFirst(): void
    {
        $this->assertSame([1006, 1001], $this->ids());
    }

    public function testSummaryHasNumberTimeItemCountUrgentFlagAndStatus(): void
    {
        $first = $this->orders->wardOrders($this->nurse)[0];
        $this->assertSame('#1006', $first->number());
        $this->assertSame(2, $first->itemCount);
        $this->assertTrue($first->isUrgent);
        $this->assertSame(OrderStatus::Submitted, $first->status);
        $created = (string) self::$pdo->query('SELECT created_at FROM orders WHERE id = 1006')->fetchColumn();
        $this->assertSame((new DateTimeImmutable($created))->getTimestamp(), $first->createdAt->getTimestamp());

        $sent = $this->orders->wardOrders($this->nurse)[1];
        $this->assertSame(3, $sent->itemCount);
        $this->assertFalse($sent->isUrgent);
        $this->assertSame(OrderStatus::Sent, $sent->status);
    }

    public function testOpenOrdersAreListedWhateverTheirAge(): void
    {
        $old = $this->insertOrder(OrderStatus::PartiallySent, '30 days', '30 days');
        $this->assertContains($old, $this->ids());
    }

    public function testFinishedOrdersAreListedForSevenDaysAfterTheyFinishedThenOnlyByUrl(): void
    {
        $finishedLongAgo = $this->insertOrder(OrderStatus::Sent, '9 days', '8 days');
        $finishedYesterday = $this->insertOrder(OrderStatus::Closed, '9 days', '1 day');
        $cancelledLongAgo = $this->insertOrder(OrderStatus::Cancelled, '10 days', '10 days');

        $ids = $this->ids();
        $this->assertNotContains($finishedLongAgo, $ids);
        $this->assertNotContains($cancelledLongAgo, $ids);
        $this->assertContains($finishedYesterday, $ids);

        $this->assertSame($finishedLongAgo, $this->orders->findForWard($this->nurse, $finishedLongAgo)?->id);
    }

    public function testListIsCappedAtFiftyNewestRows(): void
    {
        $newest = 0;
        for ($i = 55; $i >= 1; $i--) {
            $newest = $this->insertOrder(OrderStatus::Submitted, "$i minutes", "$i minutes");
        }
        $ids = $this->ids();
        $this->assertCount(50, $ids);
        $this->assertSame($newest, $ids[0]);
    }

    public function testOnlyNursesHaveAWardList(): void
    {
        $this->expectException(LogicException::class);
        $this->orders->wardOrders($this->user(2));   // pharm.01
    }

    public function testDetailTimelineHasOneEntryPerShipment(): void
    {
        $id = $this->orders->submit($this->nurse, [1 => '10'], false, '');
        $shipments = new ShipmentService();
        $pharmacist = $this->user(2);
        foreach (['3', '3'] as $quantity) {
            $order = $this->orders->findForWard($this->nurse, $id);
            $this->assertNotNull($order);
            $shipments->startPreparing($pharmacist, $id, $order->version());   // S2: a gate
            $order = $this->orders->findForWard($this->nurse, $id) ?? $order;
            $shipments->confirm($pharmacist, $id, [$order->items[0]->id => $quantity], $order->version());
        }

        $order = $this->orders->findForWard($this->nurse, $id);
        $this->assertNotNull($order);
        $this->assertSame(
            [OrderStatus::Submitted, OrderStatus::InPreparation, OrderStatus::PartiallySent,   // one entry per shipment,
             OrderStatus::InPreparation, OrderStatus::PartiallySent],                          // each after Start preparing
            array_map(fn (OrderEvent $e): OrderStatus => $e->status, $order->events)
        );
        $this->assertSame([10, 6, 4], [$order->items[0]->qtyOrdered, $order->items[0]->qtySent, $order->items[0]->qtyPending]);
    }
}
