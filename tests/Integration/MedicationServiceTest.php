<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use LogicException;
use PharmaFlow\Model\Medication;
use PharmaFlow\Model\User;
use PharmaFlow\Service\MedicationService;
use PharmaFlow\Service\OrderService;
use PharmaFlow\Service\StockService;
use PharmaFlow\ValidationException;

/**
 * M7 (catalog maintenance) and S3 (stock warnings). The edit form's stale check: MedicationStaleEditTest.
 * Seed: every medication 1–13 is used (opening count); 14 Ranitidine is inactive, stock 0 and unused.
 */
final class MedicationServiceTest extends ShipmentTestCase
{
    private const LOCKED = 'Used in orders – deactivate and add a new medication to change this';
    private const DUPLICATE = 'A medication with this name, strength and form already exists';

    private MedicationService $medications;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->medications = new MedicationService();
        $this->admin = $this->user(1);
    }

    private function find(int $id): Medication
    {
        $medication = $this->medications->find($this->admin, $id);
        $this->assertNotNull($medication);
        return $medication;
    }

    /** The version an edit form opened now would carry. */
    private function formVersion(int $id): string
    {
        return $this->find($id)->version();
    }

    /** @param callable(): void $action */
    private function assertRejected(callable $action, array $expectedErrors): void
    {
        $before = $this->snapshot() + ['catalog' => self::$pdo->query('SELECT * FROM medications ORDER BY id')->fetchAll()];
        try {
            $action();
            $this->fail('should have been rejected');
        } catch (ValidationException $e) {
            $this->assertSame($expectedErrors, $e->errors());
        }
        $after = $this->snapshot() + ['catalog' => self::$pdo->query('SELECT * FROM medications ORDER BY id')->fetchAll()];
        $this->assertSame($before, $after, 'nothing is saved');
    }

    public function testCreateAddsAnActiveMedicationWithZeroStockAndTrimmedValues(): void
    {
        $id = $this->medications->create($this->admin, '  Morphine ', ' 10 mg/1 ml ', 'ampoule', '25');

        $medication = $this->find($id);
        $this->assertSame(['Morphine', '10 mg/1 ml', 'ampoule', 25, 0, true], [
            $medication->name, $medication->strength, $medication->form,
            $medication->minStock, $medication->currentStock, $medication->isActive,
        ]);
        $this->assertFalse($this->medications->isUsed($this->admin, $id));
    }

    public function testCreateReportsEveryFieldError(): void
    {
        $this->assertRejected(
            fn () => $this->medications->create($this->admin, ' ', '', 'pill', '-1'),
            [
                'name'      => 'Enter a name of 1 to 100 characters',
                'strength'  => 'Enter a strength of 1 to 40 characters',
                'form'      => 'Choose a form from the list',
                'min_stock' => 'Enter a whole number from 0 to 99999',
            ]
        );
    }

    public function testDuplicateNameStrengthAndFormIsRejectedCaseInsensitively(): void
    {
        $this->assertRejected(
            fn () => $this->medications->create($this->admin, 'PARACETAMOL', '500 MG', 'tablet', '10'),
            ['name' => self::DUPLICATE]
        );
        // Same name and strength in another form is a different medication.
        $this->assertGreaterThan(14, $this->medications->create($this->admin, 'Paracetamol', '500 mg', 'oral solution', '10'));
    }

    public function testUnusedMedicationCanChangeItsIdentity(): void
    {
        $this->medications->update($this->admin, 14, 'Famotidine', '20 mg', 'tablet', '5', true, $this->formVersion(14));

        $medication = $this->find(14);
        $this->assertSame(['Famotidine', '20 mg', 'tablet', 5, true], [
            $medication->name, $medication->strength, $medication->form, $medication->minStock, $medication->isActive,
        ]);
    }

    public function testUpdateRejectsADuplicateOfAnotherMedicationButNotOfItself(): void
    {
        $this->assertRejected(
            fn () => $this->medications->update($this->admin, 14, 'ibuprofen', '400 mg', 'tablet', '0', false, $this->formVersion(14)),
            ['name' => self::DUPLICATE]
        );
        $this->medications->update($this->admin, 14, 'Ranitidine', '150 mg', 'tablet', '3', false, $this->formVersion(14));
        $this->assertSame(3, $this->find(14)->minStock);
    }

    public function testIdentityIsLockedOnceUsedInAnOrder(): void
    {
        $this->assertTrue($this->medications->isUsed($this->admin, 1));
        $this->assertRejected(
            fn () => $this->medications->update($this->admin, 1, 'Paracetamol forte', '500 mg', 'capsule', '100', true, $this->formVersion(1)),
            ['name' => self::LOCKED, 'form' => self::LOCKED]
        );
    }

    public function testIdentityIsLockedOnceUsedInAStockMovementOnly(): void
    {
        $id = $this->medications->create($this->admin, 'Morphine', '10 mg/1 ml', 'ampoule', '25');
        (new StockService())->recordDelivery($this->admin, $id, '10');

        $this->assertTrue($this->medications->isUsed($this->admin, $id));
        $this->assertRejected(
            fn () => $this->medications->update($this->admin, $id, 'Morphine', '20 mg/1 ml', 'ampoule', '25', true, $this->formVersion($id)),
            ['strength' => self::LOCKED]
        );
    }

    public function testMinimumAndActiveStayEditableWhenUsed(): void
    {
        // Disabled fields are not posted: null means "unchanged". Re-posting the same values is fine too.
        $this->medications->update($this->admin, 1, null, null, null, '120', false, $this->formVersion(1));
        $this->medications->update($this->admin, 2, 'Amoxicillin', '500 mg', 'capsule', '40', true, $this->formVersion(2));

        $this->assertSame([120, false], [$this->find(1)->minStock, $this->find(1)->isActive]);
        $this->assertSame([40, true], [$this->find(2)->minStock, $this->find(2)->isActive]);
        $this->assertSame('Paracetamol', $this->find(1)->name);
    }

    public function testUpdateNeverChangesStock(): void
    {
        $this->medications->update($this->admin, 2, null, null, null, '0', false, $this->formVersion(2));
        $this->assertSame(12, $this->stock(2));
        $this->assertLedgerMatchesBalance();
    }

    public function testInactiveMedicationIsHiddenFromOrderingButStaysInExistingOrders(): void
    {
        $this->medications->update($this->admin, 1, null, null, null, '100', false, $this->formVersion(1));

        $orderable = array_filter((new OrderService())->catalog(), fn (Medication $m) => $m->isActive);
        $this->assertNotContains(1, array_map(fn (Medication $m) => $m->id, $orderable));
        $this->assertSame('Paracetamol 500 mg tablet', $this->order(1004)->items[0]->displayName());
    }

    public function testCatalogListsOutOfStockThenLowThenTheRestAlphabeticallyAndInactiveLast(): void
    {
        $this->assertSame(
            [3, 2, 9, 12, 6, 15, 4, 16, 8, 7, 11, 1, 10, 5, 13, 14],   // A3: + Heparin 15, Insulin 16
            array_map(fn (Medication $m) => $m->id, $this->medications->catalog($this->admin))
        );
    }

    public function testWarningCountCountsActiveLowAndOutOfStockOnly(): void
    {
        $this->assertSame(3, $this->medications->warningCount($this->admin));   // Ceftriaxone, Amoxicillin, Furosemide
        $this->medications->update($this->admin, 3, null, null, null, '20', false, $this->formVersion(3));
        $this->assertSame(2, $this->medications->warningCount($this->admin));
    }

    public function testUnknownMedicationIsNotFound(): void
    {
        $this->assertNull($this->medications->find($this->admin, 999));
    }

    public function testOnlyAdministratorsManageTheCatalog(): void
    {
        foreach ([
            fn () => $this->medications->catalog($this->pharm01),
            fn () => $this->medications->create($this->pharm01, 'Morphine', '10 mg', 'ampoule', '1'),
            fn () => $this->medications->update($this->user(4), 1, null, null, null, '1', true, $this->formVersion(1)),
        ] as $action) {
            try {
                $action();
                $this->fail('a non-administrator was allowed');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testNameAndStrengthOfOnlyUnicodeWhitespaceAreRejected(): void
    {
        $this->assertRejected(
            fn () => $this->medications->create($this->admin, "\u{00A0}\u{3000}", "\u{2003}", 'tablet', '1'),
            ['name' => 'Enter a name of 1 to 100 characters', 'strength' => 'Enter a strength of 1 to 40 characters']
        );
    }

    public function testInvisibleCharactersAndInnerNoBreakSpacesCannotMakeALookalikeDuplicate(): void
    {
        $this->assertRejected(
            fn () => $this->medications->create($this->admin, "Amoxicillin\u{200B}", '500 mg', 'capsule', '1'),
            ['name' => 'Enter a name of 1 to 100 characters']
        );
        $this->assertRejected(
            fn () => $this->medications->create($this->admin, 'Amoxicillin', "500\u{00A0}mg", 'capsule', '1'),
            ['name' => self::DUPLICATE]
        );
    }

    public function testUnicodeWhitespaceIsTrimmedBeforeSavingAndBeforeTheDuplicateCheck(): void
    {
        $this->assertRejected(
            fn () => $this->medications->create($this->admin, "\u{00A0}Paracetamol\u{3000}", "500 mg\u{2009}", 'tablet', '1'),
            ['name' => self::DUPLICATE]
        );
        $id = $this->medications->create($this->admin, "\u{2003}Morphine\u{00A0}", "\u{202F}10 mg", 'ampoule', '1');
        $this->assertSame(['Morphine', '10 mg'], [$this->find($id)->name, $this->find($id)->strength]);
        // Re-posting a used medication's name with padding is not a change to its locked identity.
        $this->medications->update($this->admin, 2, "\u{00A0}Amoxicillin", '500 mg', 'capsule', '40', true, $this->formVersion(2));
        $this->assertSame([40, 'Amoxicillin'], [$this->find(2)->minStock, $this->find(2)->name]);
    }
}
