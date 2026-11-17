<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use PharmaFlow\Model\Medication;
use PharmaFlow\Model\StockStatus;
use PHPUnit\Framework\TestCase;

/** M1: each line shows the medication and its stock status. */
final class MedicationTest extends TestCase
{
    private static function medication(int $stock, int $min): Medication
    {
        return new Medication(
            id: 2,
            name: 'Amoxicillin',
            strength: '500 mg',
            form: 'capsule',
            minStock: $min,
            currentStock: $stock,
            isActive: true,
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
}
