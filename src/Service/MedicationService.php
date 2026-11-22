<?php

declare(strict_types=1);

namespace PharmaFlow\Service;

use LogicException;
use PDO;
use PDOException;
use PharmaFlow\Database;
use PharmaFlow\Model\CatalogFilter;
use PharmaFlow\Model\CatalogPage;
use PharmaFlow\Model\Medication;
use PharmaFlow\Model\Page;
use PharmaFlow\Model\Role;
use PharmaFlow\Model\StockStatus;
use PharmaFlow\Model\User;
use PharmaFlow\Repository\MedicationRepository;
use PharmaFlow\StaleMedicationException;
use PharmaFlow\ValidationException;
use Throwable;

/**
 * Administrator side of the catalog: add and edit medications (M7), catalog order and warning count (S3).
 * Stock is never changed here (StockService, M8). Every method is for administrators only.
 */
final class MedicationService
{
    private const UNIQUE_VIOLATION = '23505';
    /** Errors are reported in the order the fields appear on the form. */
    private const FIELD_ORDER = ['name' => null, 'strength' => null, 'form' => null, 'min_stock' => null];

    private readonly PDO $pdo;
    private readonly MedicationRepository $medications;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::get();
        $this->medications = new MedicationRepository($this->pdo);
    }

    /**
     * S3: active medications Out of stock first, then Low, then the rest, each group alphabetically;
     * inactive medications last, alphabetically.
     * @return list<Medication>
     */
    public function catalog(User $admin): array
    {
        self::assertAdmin($admin);
        $all = $this->medications->all();   // alphabetical; usort is stable, so groups stay alphabetical
        usort($all, static fn (Medication $a, Medication $b): int => self::rank($a) <=> self::rank($b));
        return $all;
    }

    /**
     * S4: one page of the catalog in S3 order, after search and filter; the warning count is the whole
     * catalog's. Filtered and paged here, not in SQL, so the order and statuses come from one rule
     * (StockStatus); fine for hundreds of rows (ADR-017).
     */
    public function catalogPage(User $admin, CatalogFilter $filter, int $page): CatalogPage
    {
        $matching = array_values(array_filter($this->catalog($admin), $filter->matches(...)));
        return new CatalogPage(Page::of($matching, $page), $this->warningCount($admin));
    }

    /** S3: number of active medications that are Low or Out of stock. */
    public function warningCount(User $admin): int
    {
        self::assertAdmin($admin);
        return count(array_filter(
            $this->medications->all(),
            static fn (Medication $m): bool => $m->isActive && $m->stockStatus() !== StockStatus::InStock
        ));
    }

    public function find(User $admin, int $id): ?Medication
    {
        self::assertAdmin($admin);
        return $this->medications->findById($id);
    }

    /** M7: once used in an order item or stock movement, name, strength and form are read-only. */
    public function isUsed(User $admin, int $id): bool
    {
        self::assertAdmin($admin);
        return $this->medications->isUsed($id);
    }

    /**
     * Adds an active medication with stock 0 and returns its id.
     * @throws ValidationException name, strength, form, min_stock
     */
    public function create(User $admin, string $name, string $strength, string $form, string $minStock): int
    {
        self::assertAdmin($admin);
        $errors = self::fieldErrors(['name' => $name, 'strength' => $strength, 'form' => $form], $minStock);
        [$name, $strength] = [MedicationRules::clean($name), MedicationRules::clean($strength)];
        if ($errors === [] && $this->medications->duplicateExists($name, $strength, $form, null)) {
            $errors['name'] = MedicationRules::DUPLICATE;
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return $this->transaction(fn (): int => $this->medications->create($name, $strength, $form, (int) $minStock));
    }

    /**
     * Saves a medication. A null name, strength or form means "unchanged" (disabled fields are not posted).
     * When the medication is used, a different name, strength or form is rejected; minimum level and
     * active can always be saved. $version is Medication::version() of the values the form was loaded with:
     * if the stored row changed since, nothing is saved (ADR-014), before any field is checked.
     * @throws ValidationException name, strength, form, min_stock
     * @throws StaleMedicationException
     */
    public function update(
        User $admin,
        int $id,
        ?string $name,
        ?string $strength,
        ?string $form,
        string $minStock,
        bool $isActive,
        string $version,
    ): void {
        self::assertAdmin($admin);
        $this->transaction(function () use ($id, $name, $strength, $form, $minStock, $isActive, $version): void {
            $current = $this->medications->lockOne($id) ?? throw new LogicException("Medication $id not found.");
            if (!hash_equals($current->version(), $version)) {
                throw new StaleMedicationException();
            }
            $posted = [
                'name'     => $name ?? $current->name,
                'strength' => $strength ?? $current->strength,
                'form'     => $form ?? $current->form,
            ];
            $errors = self::fieldErrors($posted, $minStock);
            if ($this->medications->isUsed($id)) {
                // The stored value is the only fix for a locked field, so LOCKED replaces any format error.
                $stored = ['name' => $current->name, 'strength' => $current->strength, 'form' => $current->form];
                foreach ($posted as $field => $value) {
                    // Both sides cleaned: a row saved under older rules is not "changed" by being re-posted.
                    if (MedicationRules::clean($value) !== MedicationRules::clean($stored[$field])) {
                        $errors[$field] = MedicationRules::LOCKED;
                    }
                }
                $errors = array_merge(array_intersect_key(self::FIELD_ORDER, $errors), $errors);
            }
            [$newName, $newStrength] = [MedicationRules::clean($posted['name']), MedicationRules::clean($posted['strength'])];
            if ($errors === [] && $this->medications->duplicateExists($newName, $newStrength, $posted['form'], $id)) {
                $errors['name'] = MedicationRules::DUPLICATE;
            }
            if ($errors !== []) {
                throw new ValidationException($errors);
            }
            $this->medications->update($id, $newName, $newStrength, $posted['form'], (int) $minStock, $isActive);
        });
    }

    /**
     * @param array{name: string, strength: string, form: string} $identity
     * @return array<string, string> in form order
     */
    private static function fieldErrors(array $identity, string $minStock): array
    {
        return array_filter([
            'name'      => MedicationRules::nameError($identity['name']),
            'strength'  => MedicationRules::strengthError($identity['strength']),
            'form'      => MedicationRules::formError($identity['form']),
            'min_stock' => MedicationRules::minStockError($minStock),
        ], static fn (?string $error): bool => $error !== null);
    }

    /** Catalog rank (S3): 0 out of stock, 1 low, 2 in stock; inactive after all of them. */
    private static function rank(Medication $medication): int
    {
        return $medication->isActive ? $medication->stockStatus()->sortOrder() : 3;
    }

    /**
     * Runs the work in a transaction. A unique-index violation (two admins saving the same medication
     * at once) becomes the duplicate field error instead of a server error.
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function transaction(callable $work): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            if ($e instanceof PDOException && $e->getCode() === self::UNIQUE_VIOLATION) {
                throw new ValidationException(['name' => MedicationRules::DUPLICATE]);
            }
            throw $e;
        }
    }

    private static function assertAdmin(User $user): void
    {
        if ($user->role !== Role::Admin) {
            throw new LogicException('Only administrators can manage the catalog.');
        }
    }
}
