<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Service;

use PharmaFlow\Service\StockRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** M8: delivery quantity 1–99999, counted quantity 0–99999, the stale-stock message (ADR-010). */
final class StockRulesTest extends TestCase
{
    public static function badFormats(): iterable
    {
        foreach (['', '-1', '+5', '1.5', '01', 'abc', ' 3', '1e2', '100000'] as $raw) {
            yield "'$raw'" => [$raw];
        }
    }

    #[DataProvider('badFormats')]
    public function testDeliveryQuantityMustBeAWholeNumberFrom1To99999(string $raw): void
    {
        $this->assertSame('Enter a whole number from 1 to 99999', StockRules::deliveryError($raw));
    }

    public function testDeliveryBoundaries(): void
    {
        $this->assertSame('Enter a whole number from 1 to 99999', StockRules::deliveryError('0'));
        $this->assertNull(StockRules::deliveryError('1'));
        $this->assertNull(StockRules::deliveryError('99999'));
    }

    #[DataProvider('badFormats')]
    public function testCountedQuantityMustBeAWholeNumberFrom0To99999(string $raw): void
    {
        $this->assertSame('Enter a whole number from 0 to 99999', StockRules::countedError($raw));
    }

    public function testCountedBoundaries(): void
    {
        $this->assertNull(StockRules::countedError('0'));
        $this->assertNull(StockRules::countedError('99999'));
    }

    public function testStaleStockMessageNamesTheNewLevel(): void
    {
        $this->assertSame(
            'Stock changed since you opened this form (now 37). Please recount.',
            StockRules::staleStockMessage(37)
        );
    }
}
