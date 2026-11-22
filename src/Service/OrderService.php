<?php

declare(strict_types=1);

namespace PharmaFlow\Service;

use DateTimeImmutable;
use LogicException;
use PDO;
use PharmaFlow\AccessDeniedException;
use PharmaFlow\Database;
use PharmaFlow\Model\Medication;
use PharmaFlow\Model\Order;
use PharmaFlow\Model\OrderStatus;
use PharmaFlow\Model\OrderSummary;
use PharmaFlow\Model\Role;
use PharmaFlow\Model\User;
use PharmaFlow\Model\WardOrderFilter;
use PharmaFlow\Repository\MedicationRepository;
use PharmaFlow\Repository\OrderRepository;
use PharmaFlow\ValidationException;
use Throwable;

/** Ward side of orders: new order (M1, S1), the ward's order list (M5) and the nurse's view of an order. */
final class OrderService
{
    /** M5: finished orders stay in the ward list this many days after they finished. */
    private const FINISHED_VISIBLE_DAYS = 7;
    /** M5: at most this many rows in the ward list (open and finished together). */
    private const WARD_LIST_LIMIT = 50;

    private readonly PDO $pdo;
    private readonly MedicationRepository $medications;
    private readonly OrderRepository $orders;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::get();
        $this->medications = new MedicationRepository($this->pdo);
        $this->orders = new OrderRepository($this->pdo);
    }

    /**
     * Medications for the order form: every active one, plus the given ids even if inactive,
     * so lines from a stale form can be shown again with their error.
     * @param list<int> $alsoIds
     * @return list<Medication>
     */
    public function catalog(array $alsoIds = []): array
    {
        return $this->medications->catalog($alsoIds);
    }

    /**
     * Creates a submitted order for the nurse's ward and returns its id.
     * @param array<int|string, string> $quantities medication id => quantity as typed
     * @throws ValidationException field => message: items, item.{medication id}, urgent_reason
     */
    public function submit(User $nurse, array $quantities, bool $isUrgent, string $urgentReason): int
    {
        if ($nurse->role !== Role::Nurse || $nurse->wardId === null) {
            throw new LogicException('Only nurses can submit orders.');
        }

        $errors = [];
        $lines = [];
        $lineCount = 0;
        foreach ($quantities as $medicationId => $raw) {
            $id = parse_id($medicationId);
            if ($id === null) {
                continue;   // not a valid medication id: ignore tampered keys
            }
            $lineCount++;
            $error = OrderRules::quantityError($raw);
            if ($error !== null) {
                $errors["item.$id"] = $error;
            } else {
                $lines[$id] = (int) $raw;
            }
        }
        if ($lineCount === 0) {
            $errors['items'] = 'Add at least one medication';
        }
        $reasonError = OrderRules::urgentReasonError($isUrgent, $urgentReason);
        if ($reasonError !== null) {
            $errors['urgent_reason'] = $reasonError;
        }

        $this->pdo->beginTransaction();
        try {
            $found = $this->medications->lockForOrder(array_keys($lines));
            foreach (array_keys($lines) as $id) {
                if (!isset($found[$id]) || !$found[$id]->isActive) {
                    $errors["item.$id"] = 'No longer available to order';
                }
            }
            if ($errors !== []) {
                throw new ValidationException($errors);
            }

            $orderId = $this->orders->create(
                $nurse->wardId,
                $nurse->id,
                $isUrgent,
                $isUrgent ? trim($urgentReason) : null
            );
            foreach ($lines as $id => $quantity) {
                $this->orders->addItem($orderId, $id, $quantity);
            }
            $this->orders->addEvent($orderId, $nurse->id, OrderStatus::Submitted, $isUrgent ? 'Urgent' : null);
            $this->pdo->commit();
            return $orderId;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * M5: the nurse's own ward's orders, newest first: every open order plus orders that finished
     * in the last 7 days, at most 50 rows. Older orders stay reachable by URL (findForWard).
     * S6: optionally only one status group and/or urgent orders, within the same scope.
     * @return list<OrderSummary>
     */
    public function wardOrders(User $nurse, WardOrderFilter $filter = new WardOrderFilter()): array
    {
        if ($nurse->role !== Role::Nurse || $nurse->wardId === null) {
            throw new LogicException('Only nurses have a ward order list.');
        }
        $finishedSince = new DateTimeImmutable('-' . self::FINISHED_VISIBLE_DAYS . ' days');
        return $this->orders->forWard(
            $nurse->wardId,
            $finishedSince,
            self::WARD_LIST_LIMIT,
            $filter->status->statuses(),
            $filter->urgentOnly,
        );
    }

    /**
     * An order as seen by a nurse: null when it does not exist.
     * @throws AccessDeniedException when it belongs to another ward (M5: 403)
     */
    public function findForWard(User $nurse, int $orderId): ?Order
    {
        $order = $this->orders->findById($orderId);
        if ($order !== null && ($nurse->role !== Role::Nurse || $order->wardId !== $nurse->wardId)) {
            throw new AccessDeniedException('This order belongs to another ward.');
        }
        return $order;
    }
}
