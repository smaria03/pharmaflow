<?php

declare(strict_types=1);

namespace PharmaFlow\Repository;

use DateTimeImmutable;
use PDO;
use PharmaFlow\Model\Order;
use PharmaFlow\Model\OrderEvent;
use PharmaFlow\Model\OrderEventKind;
use PharmaFlow\Model\OrderItem;
use PharmaFlow\Model\OrderStatus;
use PharmaFlow\Model\OrderSummary;
use PharmaFlow\Model\QueueEntry;

/** SQL for orders, order_items and order_events (plus the order_item_progress view). */
final class OrderRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Inserts a submitted order and returns its id (the order number). */
    public function create(int $wardId, int $userId, bool $isUrgent, ?string $urgentReason): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO orders (ward_id, created_by, status, is_urgent, urgent_reason)
             VALUES (:ward, :user, :status, :urgent, :reason) RETURNING id'
        );
        $stmt->bindValue('ward', $wardId, PDO::PARAM_INT);
        $stmt->bindValue('user', $userId, PDO::PARAM_INT);
        $stmt->bindValue('status', OrderStatus::Submitted->value);
        $stmt->bindValue('urgent', $isUrgent, PDO::PARAM_BOOL);
        $stmt->bindValue('reason', $urgentReason);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    public function addItem(int $orderId, int $medicationId, int $quantity): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO order_items (order_id, medication_id, qty_ordered) VALUES (:order, :medication, :qty)'
        );
        $stmt->execute(['order' => $orderId, 'medication' => $medicationId, 'qty' => $quantity]);
    }

    public function addEvent(int $orderId, int $userId, OrderStatus $status, ?string $note, OrderEventKind $kind = OrderEventKind::Status): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO order_events (order_id, user_id, status, note, kind)
                                     VALUES (:order, :user, :status, :note, :kind)');
        $stmt->execute(['order' => $orderId, 'user' => $userId, 'status' => $status->value, 'note' => $note, 'kind' => $kind->value]);
    }

    /** The order with its items and timeline, or null when the id does not exist. */
    public function findById(int $id): ?Order
    {
        return $this->load($id, false);
    }

    /**
     * Same as findById, but locks the order row (SELECT … FOR UPDATE) until the transaction ends.
     * Call inside a transaction, before locking any medication rows (SPEC section 6).
     */
    public function lockForUpdate(int $id): ?Order
    {
        return $this->load($id, true);
    }

    /** Sets a new status and moves the version on (updated_at strictly increases). */
    public function updateStatus(int $orderId, OrderStatus $status): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE orders SET status = :status,
                    updated_at = greatest(now(), updated_at + interval '1 microsecond')
              WHERE id = :id"
        );
        $stmt->execute(['status' => $status->value, 'id' => $orderId]);
    }

    private function load(int $id, bool $forUpdate): ?Order
    {
        $stmt = $this->pdo->prepare(
            'SELECT o.id, o.ward_id, w.name AS ward_name, o.created_by, o.status, o.is_urgent,
                    o.urgent_reason, o.created_at, o.updated_at
               FROM orders o JOIN wards w ON w.id = o.ward_id
              WHERE o.id = :id' . ($forUpdate ? ' FOR UPDATE OF o' : '')
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        return new Order(
            id: (int) $row['id'],
            wardId: (int) $row['ward_id'],
            wardName: (string) $row['ward_name'],
            createdBy: (int) $row['created_by'],
            status: OrderStatus::from((string) $row['status']),
            isUrgent: (bool) $row['is_urgent'],
            urgentReason: $row['urgent_reason'] === null ? null : (string) $row['urgent_reason'],
            createdAt: new DateTimeImmutable((string) $row['created_at']),
            updatedAt: new DateTimeImmutable((string) $row['updated_at']),
            items: $this->items($id),
            events: $this->events($id),
        );
    }

    /**
     * Open orders in fair order (SPEC section 6): urgent first, then oldest first.
     * In preparation: who started it and when, from the latest in_preparation event.
     * @return list<QueueEntry>
     */
    public function queue(): array
    {
        $open = OrderStatus::open();
        $placeholders = implode(', ', array_map(static fn (int $i): string => ":open$i", array_keys($open)));
        $stmt = $this->pdo->prepare(
            "SELECT o.id, w.name AS ward_name, o.created_at, o.is_urgent, o.urgent_reason, o.status,
                    (SELECT count(*) FROM order_items oi WHERE oi.order_id = o.id) AS item_count,
                    prep.username AS prepared_by, prep.created_at AS preparing_since
               FROM orders o
               JOIN wards w ON w.id = o.ward_id
               LEFT JOIN LATERAL (
                    SELECT u.username, e.created_at
                      FROM order_events e JOIN users u ON u.id = e.user_id
                     WHERE e.order_id = o.id AND e.status = :event_preparing AND o.status = :order_preparing
                     ORDER BY e.created_at DESC, e.id DESC
                     LIMIT 1
               ) prep ON TRUE
              WHERE o.status IN ($placeholders)
              ORDER BY o.is_urgent DESC, o.created_at ASC, o.id ASC"
        );
        $stmt->bindValue('event_preparing', OrderStatus::InPreparation->value);
        $stmt->bindValue('order_preparing', OrderStatus::InPreparation->value);
        foreach ($open as $i => $status) {
            $stmt->bindValue("open$i", $status->value);
        }
        $stmt->execute();
        return array_map(static fn (array $row): QueueEntry => new QueueEntry(
            id: (int) $row['id'],
            wardName: (string) $row['ward_name'],
            createdAt: new DateTimeImmutable((string) $row['created_at']),
            itemCount: (int) $row['item_count'],
            isUrgent: (bool) $row['is_urgent'],
            urgentReason: $row['urgent_reason'] === null ? null : (string) $row['urgent_reason'],
            status: OrderStatus::from((string) $row['status']),
            preparedBy: $row['prepared_by'] === null ? null : (string) $row['prepared_by'],
            preparingSince: $row['preparing_since'] === null ? null : new DateTimeImmutable((string) $row['preparing_since']),
        ), $stmt->fetchAll());
    }

    /**
     * A ward's orders, newest first (M5): every open order, plus finished ones whose last change
     * (updated_at = finish time) is at or after $finishedSince; at most $limit rows in total.
     * @param list<OrderStatus>|null $statuses S6: only these statuses (null: all)
     * @param bool $urgentOnly S6: only urgent orders
     * @return list<OrderSummary>
     */
    public function forWard(
        int $wardId,
        DateTimeImmutable $finishedSince,
        int $limit,
        ?array $statuses = null,
        bool $urgentOnly = false,
    ): array {
        $open = OrderStatus::open();
        $placeholders = implode(', ', array_map(static fn (int $i): string => ":open$i", array_keys($open)));
        // S6: the filter is part of the query, so the row limit applies to matching orders only (ADR-017)
        $only = $statuses === null ? [] : array_values($statuses);
        $statusCondition = $only === [] ? '' : ' AND o.status IN ('
            . implode(', ', array_map(static fn (int $i): string => ":only$i", array_keys($only))) . ')';
        $urgentCondition = $urgentOnly ? ' AND o.is_urgent' : '';
        $stmt = $this->pdo->prepare(
            "SELECT o.id, o.created_at, o.is_urgent, o.status,
                    (SELECT count(*) FROM order_items oi WHERE oi.order_id = o.id) AS item_count
               FROM orders o
              WHERE o.ward_id = :ward AND (o.status IN ($placeholders) OR o.updated_at >= :since)
                    $statusCondition$urgentCondition
              ORDER BY o.created_at DESC, o.id DESC
              LIMIT :limit"
        );
        foreach ($only as $i => $status) {
            $stmt->bindValue("only$i", $status->value);
        }
        $stmt->bindValue('ward', $wardId, PDO::PARAM_INT);
        $stmt->bindValue('since', $finishedSince->format('Y-m-d\\TH:i:s.uP'));
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        foreach ($open as $i => $status) {
            $stmt->bindValue("open$i", $status->value);
        }
        $stmt->execute();
        return array_map(static fn (array $row): OrderSummary => new OrderSummary(
            id: (int) $row['id'],
            createdAt: new DateTimeImmutable((string) $row['created_at']),
            itemCount: (int) $row['item_count'],
            isUrgent: (bool) $row['is_urgent'],
            status: OrderStatus::from((string) $row['status']),
        ), $stmt->fetchAll());
    }

    /** @return list<OrderItem> in the order they were added, with sent/pending and shelf stock */
    private function items(int $orderId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT oi.id, oi.order_id, oi.medication_id, m.name, m.strength, m.form, oi.qty_ordered,
                    p.qty_sent, p.qty_pending, m.current_stock
               FROM order_items oi
               JOIN medications m ON m.id = oi.medication_id
               JOIN order_item_progress p ON p.order_item_id = oi.id
              WHERE oi.order_id = :id ORDER BY oi.id'
        );
        $stmt->execute(['id' => $orderId]);
        return array_map(static fn (array $row): OrderItem => new OrderItem(
            id: (int) $row['id'],
            orderId: (int) $row['order_id'],
            medicationId: (int) $row['medication_id'],
            medicationName: (string) $row['name'],
            strength: (string) $row['strength'],
            form: (string) $row['form'],
            qtyOrdered: (int) $row['qty_ordered'],
            qtySent: (int) $row['qty_sent'],
            qtyPending: (int) $row['qty_pending'],
            inStock: (int) $row['current_stock'],
        ), $stmt->fetchAll());
    }

    /** @return list<OrderEvent> oldest first */
    private function events(int $orderId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT e.status, e.note, e.created_at, e.kind, u.username
               FROM order_events e JOIN users u ON u.id = e.user_id
              WHERE e.order_id = :id ORDER BY e.created_at, e.id'
        );
        $stmt->execute(['id' => $orderId]);
        return array_map(static fn (array $row): OrderEvent => new OrderEvent(
            status: OrderStatus::from((string) $row['status']),
            username: (string) $row['username'],
            note: $row['note'] === null ? null : (string) $row['note'],
            createdAt: new DateTimeImmutable((string) $row['created_at']),
            kind: OrderEventKind::from((string) $row['kind']),
        ), $stmt->fetchAll());
    }
}
