<?php

declare(strict_types=1);

namespace PharmaFlow\Service;

use LogicException;
use PDO;
use PharmaFlow\Database;
use PharmaFlow\Model\Medication;
use PharmaFlow\Model\MovementType;
use PharmaFlow\Model\Role;
use PharmaFlow\Model\StockMovement;
use PharmaFlow\Model\User;
use PharmaFlow\Repository\MedicationRepository;
use PharmaFlow\Repository\StockMovementRepository;
use PharmaFlow\ValidationException;
use Throwable;

/**
 * M8: deliveries and stock corrections, and a medication's movement history. Every change is one
 * transaction: lock the medication row, add the stock_movements row, update current_stock (ADR-004).
 * Administrators only. Inactive medications can still be counted and receive deliveries.
 */
final class StockService
{
    private readonly PDO $pdo;
    private readonly MedicationRepository $medications;
    private readonly StockMovementRepository $movements;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::get();
        $this->medications = new MedicationRepository($this->pdo);
        $this->movements = new StockMovementRepository($this->pdo);
    }

    public function find(User $admin, int $medicationId): ?Medication
    {
        self::assertAdmin($admin);
        return $this->medications->findById($medicationId);
    }

    /** @return list<StockMovement> newest first */
    public function history(User $admin, int $medicationId): array
    {
        self::assertAdmin($admin);
        return $this->movements->forMedication($medicationId);
    }

    /**
     * Adds the quantity received to the stock and returns the new stock level.
     * @throws ValidationException quantity
     */
    public function recordDelivery(User $admin, int $medicationId, string $quantity): int
    {
        self::assertAdmin($admin);
        $error = StockRules::deliveryError($quantity);
        if ($error !== null) {
            throw new ValidationException(['quantity' => $error]);
        }
        return $this->transaction(function () use ($admin, $medicationId, $quantity): int {
            $medication = $this->lock($medicationId);
            $this->movements->record($medicationId, $admin->id, MovementType::Delivery, (int) $quantity);
            $this->medications->changeStock($medicationId, (int) $quantity);
            return $medication->currentStock + (int) $quantity;
        });
    }

    /**
     * Sets the stock to the counted quantity by recording the difference, and returns that difference.
     * $shownStock is the stock the form displayed: if the locked stock differs, the count was made
     * against an old level and nothing is saved (ADR-010).
     * @throws ValidationException counted (format, stale stock or no change), reason
     */
    public function recordCorrection(User $admin, int $medicationId, string $counted, string $reason, string $shownStock): int
    {
        self::assertAdmin($admin);
        $errors = array_filter([
            'counted' => StockRules::countedError($counted),
            'reason'  => OrderRules::reasonError($reason),
        ], static fn (?string $error): bool => $error !== null);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return $this->transaction(function () use ($admin, $medicationId, $counted, $reason, $shownStock): int {
            $current = $this->lock($medicationId)->currentStock;
            // Exact text comparison: malformed values ("x", "012") count as stale, and total stock has no
            // 99999 ceiling (only one delivery or count does), so the counted-quantity rule doesn't apply here.
            if ($shownStock !== (string) $current) {
                throw new ValidationException(['counted' => StockRules::staleStockMessage($current)]);
            }
            $difference = (int) $counted - $current;
            if ($difference === 0) {
                throw new ValidationException(['counted' => StockRules::NO_CHANGE]);
            }
            $this->movements->record($medicationId, $admin->id, MovementType::Correction, $difference, trim($reason));
            $this->medications->changeStock($medicationId, $difference);
            return $difference;
        });
    }

    /** Locks the medication row FOR UPDATE; the page checks that it exists first. */
    private function lock(int $medicationId): Medication
    {
        return $this->medications->lockOne($medicationId)
            ?? throw new LogicException("Medication $medicationId not found.");
    }

    /**
     * @param callable(): int $work
     */
    private function transaction(callable $work): int
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    private static function assertAdmin(User $user): void
    {
        if ($user->role !== Role::Admin) {
            throw new LogicException('Only administrators can record stock changes.');
        }
    }
}
