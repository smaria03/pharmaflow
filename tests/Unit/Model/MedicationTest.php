<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use PharmaFlow\Model\Medication;
use PharmaFlow\Model\StockStatus;
use PHPUnit\Framework\TestCase;

/** M1: each line shows the medication and its stock status. M7: the edit form's version. */
final class MedicationTest extends TestCase
{
    private static function medication(
        int $stock,
        int $min,
        string $name = 'Amoxicillin',
        string $strength = '500 mg',
        string $form = 'capsule',
        bool $isActive = true,
    ): Medication {
        return new Medication(
            id: 2,
            name: $name,
            strength: $strength,
            form: $form,
            minStock: $min,
            currentStock: $stock,
            isActive: $isActive,
        );
    }

    public function testDisplayNameJoinsNameStrengthAndForm(): void
    {
        $this->assertSame('Amoxicillin 500 mg capsule', self::medication(12, 50)->displayName());
    }

    public function testStockStatusComesFromCurrentAndMinimumStock(): void
    {
        $this->assertSame(StockStatus::Low, self::medication(12, 50)->stockStatus());
        $this->assertSame(StockStatus::OutOfStock, self::medication(0, 50)->stockStatus());
        $this->assertSame(StockStatus::InStock, self::medication(50, 50)->stockStatus());
    }

    public function testVersionChangesWithEveryEditableField(): void
    {
        $base = self::medication(12, 50)->version();
        $this->assertSame($base, self::medication(12, 50)->version());
        foreach ([
            self::medication(12, 50, name: 'Amoxicilin'),
            self::medication(12, 50, strength: '250 mg'),
            self::medication(12, 50, form: 'tablet'),
            self::medication(12, 51),
            self::medication(12, 50, isActive: false),
        ] as $changed) {
            $this->assertNotSame($base, $changed->version());
        }
    }

    public function testVersionIgnoresStockWhichTheEditFormDoesNotChange(): void
    {
        $this->assertSame(self::medication(12, 50)->version(), self::medication(7, 50)->version());
    }

    public function testVersionKeepsFieldsApart(): void
    {
        // "A" + "B C" must not look like "A B" + "C".
        $this->assertNotSame(
            self::medication(1, 1, name: 'A', strength: 'B C')->version(),
            self::medication(1, 1, name: 'A B', strength: 'C')->version()
        );
    }
}
