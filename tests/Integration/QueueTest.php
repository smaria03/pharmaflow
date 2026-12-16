<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use LogicException;
use PharmaFlow\Model\OrderStatus;
use PharmaFlow\Model\QueueEntry;
use PharmaFlow\Model\User;
use PharmaFlow\Repository\UserRepository;
use PharmaFlow\Service\OrderService;
use PharmaFlow\Service\QueueService;

/** M2 (fair pharmacy queue) and S1 (urgent orders on top). Seed open orders: 1002–1006. */
final class QueueTest extends DatabaseTestCase
{
    private QueueService $queue;
    private User $pharmacist;   // pharm.01

    protected function setUp(): void
    {
        static::reloadDatabase();   // several tests change orders
        $this->queue = new QueueService();
        $this->pharmacist = $this->user(2);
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
        return array_map(fn (QueueEntry $entry): int => $entry->id, $this->queue->queue($this->pharmacist));
    }

    private function entry(int $id): QueueEntry
    {
        foreach ($this->queue->queue($this->pharmacist) as $entry) {
            if ($entry->id === $id) {
                return $entry;
            }
        }
        $this->fail("Order $id is not in the queue");
    }

    private function setStatus(int $orderId, OrderStatus $status): void
    {
        $stmt = self::$pdo->prepare('UPDATE orders SET status = :status WHERE id = :id');
        $stmt->execute(['status' => $status->value, 'id' => $orderId]);
    }

    public function testSeedQueueIsUrgentFirstThenOldestFirstAndHidesFinishedOrders(): void
    {
        // 1006 and 1008 urgent (oldest first); 1002 partially sent keeps its original (oldest) place; 1001 is sent.
        $this->assertSame([1006, 1008, 1002, 1003, 1004, 1005], $this->ids());
    }

    public function testEntryHasWardReceivedTimeItemCountUrgentFlagAndStatus(): void
    {
        $entry = $this->entry(1006);
        $this->assertSame('#1006', $entry->number());
        $this->assertSame('Internal Medicine', $entry->wardName);
        $this->assertSame(2, $entry->itemCount);
        $this->assertTrue($entry->isUrgent);
        $this->assertSame('Post-op patient, next dose due within the hour', $entry->urgentReason);
        $this->assertSame(OrderStatus::Submitted, $entry->status);
        $created = self::$pdo->query('SELECT created_at FROM orders WHERE id = 1006')->fetchColumn();
        $this->assertSame((new \DateTimeImmutable($created))->getTimestamp(), $entry->createdAt->getTimestamp());

        $entry = $this->entry(1003);
        $this->assertSame('ICU', $entry->wardName);
        $this->assertSame(5, $entry->itemCount);
        $this->assertFalse($entry->isUrgent);
        $this->assertNull($entry->urgentReason);
        $this->assertSame(OrderStatus::InPreparation, $entry->status);
    }

    public function testInPreparationShowsWhoStartedItAndWhen(): void
    {
        $entry = $this->entry(1003);
        $this->assertSame('pharm.01', $entry->preparedBy);
        $since = self::$pdo->query(
            "SELECT created_at FROM order_events WHERE order_id = 1003 AND status = 'in_preparation'"
        )->fetchColumn();
        $this->assertSame((new \DateTimeImmutable($since))->getTimestamp(), $entry->preparingSince?->getTimestamp());

        // 1002 had an in_preparation event earlier, but is partially sent now: no "by" line.
        $this->assertNull($this->entry(1002)->preparedBy);
        $this->assertNull($this->entry(1002)->preparingSince);
        $this->assertNull($this->entry(1004)->preparedBy);
    }

    public function testLatestInPreparationEventWins(): void
    {
        self::$pdo->exec(
            "INSERT INTO order_events (order_id, user_id, status, created_at)
             VALUES (1003, 3, 'in_preparation', now() - interval '1 minute')"
        );
        $this->assertSame('pharm.04', $this->entry(1003)->preparedBy);
    }

    public function testNewOrdersJoinTheEndOfTheirGroup(): void
    {
        $orders = new OrderService();
        $nurse = $this->user(5);   // Surgery
        $normal = $orders->submit($nurse, [1 => '10'], false, '');
        $urgent = $orders->submit($nurse, [4 => '5'], true, 'Patient deteriorating');

        $this->assertSame([1006, 1008, $urgent, 1002, 1003, 1004, 1005, $normal], $this->ids());
        $this->assertSame(1, $this->entry($normal)->itemCount);
    }

    public function testClosedCancelledAndSentOrdersLeaveTheQueue(): void
    {
        $this->setStatus(1004, OrderStatus::Closed);
        $this->setStatus(1005, OrderStatus::Cancelled);
        $this->setStatus(1002, OrderStatus::Sent);
        $this->assertSame([1006, 1008, 1003], $this->ids());
    }

    public function testEmptyQueue(): void
    {
        self::$pdo->exec("UPDATE orders SET status = 'sent'");
        $this->assertSame([], $this->queue->queue($this->pharmacist));
    }

    public function testOnlyPharmacistsCanReadTheQueue(): void
    {
        $this->expectException(LogicException::class);
        $this->queue->queue($this->user(4));   // a nurse
    }

    public function testFindOrderReturnsAnyOrderOrNull(): void
    {
        $order = $this->queue->findOrder($this->pharmacist, 1001);   // finished, another ward: still visible
        $this->assertSame(OrderStatus::Sent, $order?->status);
        $this->assertNull($this->queue->findOrder($this->pharmacist, 99999));

        $this->expectException(LogicException::class);
        $this->queue->findOrder($this->user(1), 1001);   // an admin
    }
}
