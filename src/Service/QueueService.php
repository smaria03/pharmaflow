<?php

declare(strict_types=1);

namespace PharmaFlow\Service;

use LogicException;
use PDO;
use PharmaFlow\Database;
use PharmaFlow\Model\Order;
use PharmaFlow\Model\QueueEntry;
use PharmaFlow\Model\Role;
use PharmaFlow\Model\User;
use PharmaFlow\Repository\OrderRepository;

/** Pharmacy side of orders: the fair queue (M2) and opening any order by number. */
final class QueueService
{
    private readonly OrderRepository $orders;

    public function __construct(?PDO $pdo = null)
    {
        $this->orders = new OrderRepository($pdo ?? Database::get());
    }

    /** @return list<QueueEntry> open orders, urgent first, then oldest first */
    public function queue(User $pharmacist): array
    {
        self::assertPharmacist($pharmacist);
        return $this->orders->queue();
    }

    /** Any order, open or finished (pharmacists see every ward); null when the number does not exist. */
    public function findOrder(User $pharmacist, int $orderId): ?Order
    {
        self::assertPharmacist($pharmacist);
        return $this->orders->findById($orderId);
    }

    private static function assertPharmacist(User $user): void
    {
        if ($user->role !== Role::Pharmacist) {
            throw new LogicException('Only pharmacists can use the pharmacy queue.');
        }
    }
}
