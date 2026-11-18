<?php

declare(strict_types=1);

namespace PharmaFlow\Repository;

use PDO;

/** SQL for shipments and shipment_items (ADR-005). */
final class ShipmentRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Inserts a shipment for the order and returns its id. */
    public function create(int $orderId, int $userId): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO shipments (order_id, sent_by) VALUES (:order, :user) RETURNING id');
        $stmt->execute(['order' => $orderId, 'user' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    public function addItem(int $shipmentId, int $orderItemId, int $quantity): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO shipment_items (shipment_id, order_item_id, quantity) VALUES (:shipment, :item, :qty)'
        );
        $stmt->execute(['shipment' => $shipmentId, 'item' => $orderItemId, 'qty' => $quantity]);
    }
}
