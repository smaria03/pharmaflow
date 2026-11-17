<?php

declare(strict_types=1);

namespace PharmaFlow\Repository;

use DateTimeImmutable;
use PDO;
use PharmaFlow\Model\Order;
use PharmaFlow\Model\OrderItem;
use PharmaFlow\Model\OrderStatus;

/** SQL for orders, order_items and order_events. */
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

    public function addEvent(int $orderId, int $userId, OrderStatus $status, ?string $note): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO order_events (order_id, user_id, status, note) VALUES (:order, :user, :status, :note)'
        );
        $stmt->execute(['order' => $orderId, 'user' => $userId, 'status' => $status->value, 'note' => $note]);
    }

    /** The order with its items, or null when the id does not exist. */
    public function findById(int $id): ?Order
    {
        $stmt = $this->pdo->prepare(
            'SELECT o.id, o.ward_id, w.name AS ward_name, o.created_by, o.status, o.is_urgent,
                    o.urgent_reason, o.created_at, o.updated_at
               FROM orders o JOIN wards w ON w.id = o.ward_id
              WHERE o.id = :id'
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
        );
    }

    /** @return list<OrderItem> in the order they were added */
    private function items(int $orderId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT oi.id, oi.order_id, oi.medication_id, m.name, m.strength, m.form, oi.qty_ordered
               FROM order_items oi JOIN medications m ON m.id = oi.medication_id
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
        ), $stmt->fetchAll());
    }
}
