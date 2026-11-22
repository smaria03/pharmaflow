<?php

declare(strict_types=1);

namespace PharmaFlow\Service;

use LogicException;
use PDO;
use PharmaFlow\Database;
use PharmaFlow\Model\MovementType;
use PharmaFlow\Model\Order;
use PharmaFlow\Model\OrderEventKind;
use PharmaFlow\Model\OrderStatus;
use PharmaFlow\Model\Role;
use PharmaFlow\Model\User;
use PharmaFlow\Repository\MedicationRepository;
use PharmaFlow\Repository\OrderRepository;
use PharmaFlow\Repository\ShipmentRepository;
use PharmaFlow\Repository\StockMovementRepository;
use PharmaFlow\StaleOrderException;
use PharmaFlow\ValidationException;
use Throwable;

/**
 * Pharmacist actions on an order: start preparing (S2), confirm shipment (M3, M4), close (M4).
 * Each action is one transaction that first locks the order row and checks the version and the
 * status (SPEC section 6); a shipment then locks the medication rows in ascending id order.
 */
final class ShipmentService
{
    private readonly PDO $pdo;
    private readonly OrderRepository $orders;
    private readonly MedicationRepository $medications;
    private readonly ShipmentRepository $shipments;
    private readonly StockMovementRepository $movements;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::get();
        $this->orders = new OrderRepository($this->pdo);
        $this->medications = new MedicationRepository($this->pdo);
        $this->shipments = new ShipmentRepository($this->pdo);
        $this->movements = new StockMovementRepository($this->pdo);
    }

    /**
     * S2: marks the order In preparation (from submitted or partially sent).
     * @throws StaleOrderException when the version differs or the status doesn't allow it
     */
    public function startPreparing(User $pharmacist, int $orderId, string $version): void
    {
        self::assertPharmacist($pharmacist);
        $this->transaction(function () use ($pharmacist, $orderId, $version): void {
            $this->lockOrder($orderId, $version, static fn (OrderStatus $s): bool => $s->canStartPreparing());
            $this->orders->updateStatus($orderId, OrderStatus::InPreparation);
            $this->orders->addEvent($orderId, $pharmacist->id, OrderStatus::InPreparation, null);
        });
    }

    /**
     * S2b: stops preparing an order In preparation. It returns to Submitted, or Partially sent when something was
     * already shipped; its queue place (created_at) is kept, and the timeline shows "Stopped preparing" (ADR-018).
     * @throws StaleOrderException when the version differs or the order is not In preparation
     */
    public function stopPreparing(User $pharmacist, int $orderId, string $version): void
    {
        self::assertPharmacist($pharmacist);
        $this->transaction(function () use ($pharmacist, $orderId, $version): void {
            $order = $this->lockOrder($orderId, $version, static fn (OrderStatus $s): bool => $s->canStopPreparing());
            $next = OrderStatus::afterStopPreparing($order->hasShipments());
            $this->orders->updateStatus($orderId, $next);
            $this->orders->addEvent($orderId, $pharmacist->id, $next, null, OrderEventKind::StopPreparing);
        });
    }

    /**
     * M3/M4: sends the given quantities and returns the updated order (Sent or Partially sent).
     * Only the order's own items are read from $toSend; a missing item counts as 0.
     * @param array<int|string, mixed> $toSend order item id => quantity as typed
     * @throws ValidationException to_send.{item id} or to_send; nothing is saved
     * @throws StaleOrderException when the version differs or the order is finished
     */
    public function confirm(User $pharmacist, int $orderId, array $toSend, string $version): Order
    {
        self::assertPharmacist($pharmacist);
        $this->transaction(function () use ($pharmacist, $orderId, $toSend, $version): void {
            $order = $this->lockOrder($orderId, $version, static fn (OrderStatus $s): bool => $s->canShip());
            $stock = $this->medications->lockForUpdate(
                array_map(static fn ($item): int => $item->medicationId, $order->items)
            );

            $errors = [];
            $lines = [];   // order item id => [medication id, quantity]
            $allSent = true;
            foreach ($order->items as $item) {
                $raw = $toSend[$item->id] ?? '0';
                $raw = is_string($raw) ? $raw : '';
                $error = ShipmentRules::toSendError($raw, $item->qtyPending, $stock[$item->medicationId]->currentStock);
                if ($error !== null) {
                    $errors["to_send.{$item->id}"] = $error;
                    continue;
                }
                $quantity = (int) $raw;
                if ($quantity > 0) {
                    $lines[$item->id] = [$item->medicationId, $quantity];
                }
                if ($quantity < $item->qtyPending) {
                    $allSent = false;
                }
            }
            if ($errors === [] && $lines === []) {
                $errors['to_send'] = ShipmentRules::NOTHING_TO_SEND;
            }
            if ($errors !== []) {
                throw new ValidationException($errors);
            }

            $shipmentId = $this->shipments->create($orderId, $pharmacist->id);
            foreach ($lines as $itemId => [$medicationId, $quantity]) {
                $this->shipments->addItem($shipmentId, $itemId, $quantity);
                $this->movements->record($medicationId, $pharmacist->id, MovementType::Shipment, -$quantity, null, $shipmentId);
                $this->medications->changeStock($medicationId, -$quantity);
            }
            $status = OrderStatus::afterShipment($allSent);
            $this->orders->updateStatus($orderId, $status);
            $this->orders->addEvent($orderId, $pharmacist->id, $status, null);
        });

        $order = $this->orders->findById($orderId);
        if ($order === null) {
            throw new LogicException("Order $orderId disappeared after a shipment.");
        }
        return $order;
    }

    /**
     * M4: closes an open order that can't be fully supplied. No stock change.
     * @throws ValidationException reason
     * @throws StaleOrderException when the version differs or the order is finished
     */
    public function close(User $pharmacist, int $orderId, string $reason, string $version): void
    {
        self::assertPharmacist($pharmacist);
        $error = ShipmentRules::closeReasonError($reason);
        if ($error !== null) {
            throw new ValidationException(['reason' => $error]);
        }
        $this->transaction(function () use ($pharmacist, $orderId, $reason, $version): void {
            $this->lockOrder($orderId, $version, static fn (OrderStatus $s): bool => $s->canClose());
            $this->orders->updateStatus($orderId, OrderStatus::Closed);
            $this->orders->addEvent($orderId, $pharmacist->id, OrderStatus::Closed, trim($reason));
        });
    }

    /**
     * Locks the order row and checks it is still the version the form was built from, and that its
     * status allows the action. Unknown order: also stale (the page checks existence first).
     * @param callable(OrderStatus): bool $allowed
     */
    private function lockOrder(int $orderId, string $version, callable $allowed): Order
    {
        $order = $this->orders->lockForUpdate($orderId);
        if ($order === null || !hash_equals($order->version(), $version) || !$allowed($order->status)) {
            throw new StaleOrderException();
        }
        return $order;
    }

    private function transaction(callable $work): void
    {
        $this->pdo->beginTransaction();
        try {
            $work();
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    private static function assertPharmacist(User $user): void
    {
        if ($user->role !== Role::Pharmacist) {
            throw new LogicException('Only pharmacists can prepare, ship or close orders.');
        }
    }
}
