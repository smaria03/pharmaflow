<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use PharmaFlow\Model\Order;
use PharmaFlow\Model\QueueEntry;
use PharmaFlow\Model\User;
use PharmaFlow\Repository\UserRepository;
use PharmaFlow\Service\QueueService;
use PharmaFlow\Service\ShipmentService;

/**
 * Shared setup for the pharmacy actions (M3, M4, S2), also used by the admin catalog and stock tests
 * (M7, M8), which need shipments too. The database is reloaded before every test.
 * Seed: 1001 sent · 1002 partially sent (Ceftriaxone 10 pending, stock 0) · 1003 in preparation by pharm.01
 * · 1004 submitted (items 11, 12, 13) · 1005 submitted · 1006 urgent submitted (items 15, 16; Amoxicillin stock 12)
 * · 1007 closed after a partial shipment (Surgery; 6 Ceftriaxone not supplied).
 */
abstract class ShipmentTestCase extends DatabaseTestCase
{
    protected ShipmentService $service;
    protected QueueService $queue;
    protected User $pharm01;
    protected User $pharm04;

    protected function setUp(): void
    {
        static::reloadDatabase();
        $this->service = new ShipmentService();
        $this->queue = new QueueService();
        $this->pharm01 = $this->user(2);
        $this->pharm04 = $this->user(3);
    }

    protected function user(int $id): User
    {
        $user = (new UserRepository(self::$pdo))->findById($id);
        $this->assertNotNull($user);
        return $user;
    }

    protected function order(int $id): Order
    {
        $order = $this->queue->findOrder($this->pharm01, $id);
        $this->assertNotNull($order);
        return $order;
    }

    protected function version(int $id): string
    {
        return $this->order($id)->version();
    }

    protected function stock(int $medicationId): int
    {
        $stmt = self::$pdo->prepare('SELECT current_stock FROM medications WHERE id = :id');
        $stmt->execute(['id' => $medicationId]);
        return (int) $stmt->fetchColumn();
    }

    /** @return list<int> */
    protected function queueIds(): array
    {
        return array_map(fn (QueueEntry $e): int => $e->id, $this->queue->queue($this->pharm01));
    }

    /** Everything an action could change: used to prove that nothing was saved. */
    protected function snapshot(): array
    {
        $all = fn (string $sql): array => self::$pdo->query($sql)->fetchAll();
        return [
            'orders'      => $all('SELECT id, status, updated_at FROM orders ORDER BY id'),
            'stock'       => $all('SELECT id, current_stock FROM medications ORDER BY id'),
            'shipments'   => $all('SELECT count(*) FROM shipments'),
            'items'       => $all('SELECT count(*) FROM shipment_items'),
            'movements'   => $all('SELECT count(*) FROM stock_movements'),
            'events'      => $all('SELECT count(*) FROM order_events'),
        ];
    }

    /** ADR-004: the cached balance always equals the ledger. */
    protected function assertLedgerMatchesBalance(): void
    {
        $mismatch = self::$pdo->query(
            'SELECT m.id FROM medications m
               LEFT JOIN (SELECT medication_id, sum(quantity) AS total FROM stock_movements GROUP BY medication_id) l
                      ON l.medication_id = m.id
              WHERE m.current_stock <> COALESCE(l.total, 0)'
        )->fetchAll();
        $this->assertSame([], $mismatch);
    }

    /** @return list<array{status: string, user_id: int, note: ?string}> newest last */
    /** S2 is a gate: starts preparing the order (as pharm.01 unless given), unless it already is; returns its version. */
    protected function prepared(int $orderId, ?User $by = null): string
    {
        if ($this->order($orderId)->status->canStartPreparing()) {
            $this->service->startPreparing($by ?? $this->pharm01, $orderId, $this->version($orderId));
        }
        return $this->version($orderId);
    }

    protected function events(int $orderId): array
    {
        $stmt = self::$pdo->prepare(
            'SELECT status, user_id, note FROM order_events WHERE order_id = :id ORDER BY created_at, id'
        );
        $stmt->execute(['id' => $orderId]);
        return $stmt->fetchAll();
    }
}
