<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use PharmaFlow\Model\Medication;
use PharmaFlow\Model\User;
use PharmaFlow\Service\MedicationService;
use PharmaFlow\Service\StockService;
use PharmaFlow\StaleMedicationException;

/**
 * M7, ADR-014: the edit form carries the version of the values it was loaded with. If the stored row
 * changed before saving (another administrator), nothing is saved. Stock changes don't count.
 */
final class MedicationStaleEditTest extends ShipmentTestCase
{
    private MedicationService $medications;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->medications = new MedicationService();
        $this->admin = $this->user(1);
    }

    /** The version an edit form opened now would carry. */
    private function formVersion(int $id): string
    {
        return $this->find($id)->version();
    }

    private function find(int $id): Medication
    {
        $medication = $this->medications->find($this->admin, $id);
        $this->assertNotNull($medication);
        return $medication;
    }

    /** @return list<array<string, mixed>> */
    private function catalogRows(): array
    {
        return self::$pdo->query('SELECT * FROM medications ORDER BY id')->fetchAll();
    }

    /** @param callable(): void $action */
    private function assertStale(callable $action): void
    {
        $before = $this->snapshot() + ['catalog' => $this->catalogRows()];
        try {
            $action();
            $this->fail('a stale form was saved');
        } catch (StaleMedicationException $e) {
            $this->assertSame('This medication changed since you opened it. Check the new values and try again.', $e->getMessage());
        }
        $this->assertSame($before, $this->snapshot() + ['catalog' => $this->catalogRows()], 'nothing is saved');
    }

    public function testEditIsRejectedWhenTheMedicationChangedAfterTheFormWasOpened(): void
    {
        // Admin A opens Amoxicillin (active, minimum 50); admin B deactivates it before A saves.
        $opened = $this->formVersion(2);
        $this->medications->update($this->admin, 2, null, null, null, '50', false, $opened);

        $this->assertStale(fn () => $this->medications->update($this->admin, 2, null, null, null, '40', true, $opened));
        $this->assertSame([50, false], [$this->find(2)->minStock, $this->find(2)->isActive], 'B\'s save is kept');
    }

    public function testStaleCheckComesBeforeFieldErrors(): void
    {
        // The typed values are replaced by fresh ones anyway, so their errors would only confuse.
        $opened = $this->formVersion(14);
        $this->medications->update($this->admin, 14, 'Famotidine', '20 mg', 'tablet', '5', true, $opened);
        $this->assertStale(fn () => $this->medications->update($this->admin, 14, '', '', 'pill', '-1', true, $opened));
    }

    public function testMissingOrMalformedVersionIsStale(): void
    {
        foreach (['', 'x', strtoupper($this->formVersion(14))] as $version) {
            $this->assertStale(fn () => $this->medications->update($this->admin, 14, null, null, null, '3', false, $version));
        }
    }

    public function testStockChangesDoNotMakeTheEditFormStale(): void
    {
        $opened = $this->formVersion(2);
        (new StockService())->recordDelivery($this->admin, 2, '30');
        $this->medications->update($this->admin, 2, null, null, null, '45', true, $opened);
        $this->assertSame([45, 42], [$this->find(2)->minStock, $this->find(2)->currentStock]);
    }

    public function testARowSavedUnderOlderRulesCanStillBeEdited(): void
    {
        // A name stored with a trailing no-break space before names were cleaned (security review, Low).
        self::$pdo->exec("UPDATE medications SET name = 'Amoxicillin' || chr(160) WHERE id = 2");
        $this->medications->update($this->admin, 2, null, null, null, '45', false, $this->formVersion(2));
        $this->assertSame([45, false], [$this->find(2)->minStock, $this->find(2)->isActive]);
    }
}
