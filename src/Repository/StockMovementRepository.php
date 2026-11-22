<?php

declare(strict_types=1);

namespace PharmaFlow\Repository;

use DateTimeImmutable;
use PDO;
use PharmaFlow\Model\MovementType;
use PharmaFlow\Model\StockMovement;

/** SQL for stock_movements, the stock ledger (ADR-004). */
final class StockMovementRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Appends one ledger row. $quantity is signed: + delivery, - shipment, +/- correction. */
    public function record(
        int $medicationId,
        int $userId,
        MovementType $type,
        int $quantity,
        ?string $reason = null,
        ?int $shipmentId = null,
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO stock_movements (medication_id, user_id, type, quantity, reason, shipment_id)
             VALUES (:medication, :user, :type, :qty, :reason, :shipment)'
        );
        $stmt->bindValue('medication', $medicationId, PDO::PARAM_INT);
        $stmt->bindValue('user', $userId, PDO::PARAM_INT);
        $stmt->bindValue('type', $type->value);
        $stmt->bindValue('qty', $quantity, PDO::PARAM_INT);
        $stmt->bindValue('reason', $reason);
        $stmt->bindValue('shipment', $shipmentId, $shipmentId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->execute();
    }

    /**
     * M8: a medication's movement history, newest first, with the user and (for shipments) the order.
     * @return list<StockMovement>
     */
    public function forMedication(int $medicationId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.type, m.quantity, m.reason, m.created_at, u.username, s.order_id
               FROM stock_movements m
               JOIN users u ON u.id = m.user_id
               LEFT JOIN shipments s ON s.id = m.shipment_id
              WHERE m.medication_id = :id
              ORDER BY m.created_at DESC, m.id DESC'
        );
        $stmt->execute(['id' => $medicationId]);
        return array_map(static fn (array $row): StockMovement => new StockMovement(
            type: MovementType::from((string) $row['type']),
            quantity: (int) $row['quantity'],
            reason: $row['reason'] === null ? null : (string) $row['reason'],
            orderId: $row['order_id'] === null ? null : (int) $row['order_id'],
            username: (string) $row['username'],
            createdAt: new DateTimeImmutable((string) $row['created_at']),
        ), $stmt->fetchAll());
    }
}
