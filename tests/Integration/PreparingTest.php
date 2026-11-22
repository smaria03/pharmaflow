<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use LogicException;
use PharmaFlow\Model\OrderStatus;
use PharmaFlow\Model\QueueEntry;
use PharmaFlow\StaleOrderException;

/**
 * S2 as a gate (Confirm shipment only from In preparation) and S2b (Stop preparing), ADR-018.
 * Seed: 1002 partially sent · 1003 in preparation by pharm.01 · 1004 submitted.
 */
final class PreparingTest extends ShipmentTestCase
{
    /** @param callable(): void $action */
    private function assertStale(callable $action): void
    {
        $before = $this->snapshot();
        try {
            $action();
            $this->fail('should have been refused');
        } catch (StaleOrderException) {
            $this->assertSame($before, $this->snapshot(), 'nothing is saved');
        }
    }

    private function lastKind(int $orderId): string
    {
        $stmt = self::$pdo->prepare('SELECT kind FROM order_events WHERE order_id = :id ORDER BY created_at DESC, id DESC LIMIT 1');
        $stmt->execute(['id' => $orderId]);
        return (string) $stmt->fetchColumn();
    }

    private function queueEntry(int $orderId): QueueEntry
    {
        foreach ($this->queue->queue($this->pharm01) as $entry) {
            if ($entry->id === $orderId) {
                return $entry;
            }
        }
        $this->fail("order $orderId is not in the queue");
    }

    /** A crafted POST: the service refuses a shipment from submitted or partially sent, even with a fresh version. */
    public function testConfirmIsRefusedBeforeStartPreparing(): void
    {
        $this->assertStale(fn () => $this->service->confirm($this->pharm01, 1004, [11 => '40'], $this->version(1004)));
        $this->assertStale(fn () => $this->service->confirm($this->pharm01, 1002, [4 => '1'], $this->version(1002)));
        $this->assertSame(OrderStatus::Submitted, $this->order(1004)->status);
    }

    public function testStopPreparingReturnsToSubmittedKeepsTheQueuePlaceAndIsLogged(): void
    {
        $queue = $this->queueIds();
        $version = $this->version(1003);
        $this->service->stopPreparing($this->pharm04, 1003, $version);

        $order = $this->order(1003);
        $this->assertSame(OrderStatus::Submitted, $order->status);
        $this->assertNotSame($version, $order->version(), 'a new version: open forms become stale');
        $this->assertSame($queue, $this->queueIds(), 'same place in the queue');
        $this->assertNull($this->queueEntry(1003)->preparedBy, 'no longer "In preparation by …"');
        $this->assertSame(['status' => 'submitted', 'user_id' => 3, 'note' => null], array_slice($this->events(1003), -1)[0]);
        $this->assertSame('stop_preparing', $this->lastKind(1003));
        $last = array_slice($order->events, -1)[0];
        $this->assertSame('Stopped preparing', $last->label());
        $this->assertSame('pharm.04', $last->username);
    }

    public function testStopPreparingAfterAShipmentReturnsToPartiallySent(): void
    {
        $this->prepared(1002);
        $this->service->stopPreparing($this->pharm04, 1002, $this->version(1002));
        $this->assertSame(OrderStatus::PartiallySent, $this->order(1002)->status);
    }

    public function testStopPreparingNeedsInPreparationAndTheCurrentVersion(): void
    {
        $this->assertStale(fn () => $this->service->stopPreparing($this->pharm01, 1004, $this->version(1004)));
        $stale = $this->version(1003);
        $this->service->stopPreparing($this->pharm01, 1003, $stale);
        $this->prepared(1003, $this->pharm04);
        $this->assertStale(fn () => $this->service->stopPreparing($this->pharm01, 1003, $stale));
    }

    public function testAnyPharmacistCanStartAgainAfterAStop(): void
    {
        $this->service->stopPreparing($this->pharm01, 1003, $this->version(1003));
        $this->prepared(1003, $this->pharm04);
        $this->assertSame(OrderStatus::InPreparation, $this->order(1003)->status);
        $this->assertSame('pharm.04', $this->queueEntry(1003)->preparedBy);
    }

    public function testOnlyPharmacistsStopPreparing(): void
    {
        $this->expectException(LogicException::class);
        $this->service->stopPreparing($this->user(4), 1003, $this->version(1003));
    }
}
