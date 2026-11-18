<?php

declare(strict_types=1);

namespace PharmaFlow\Repository;

use PDO;
use PharmaFlow\Model\MovementType;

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
}
