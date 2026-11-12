<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use InvalidArgumentException;
use PharmaFlow\Model\StockStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StockStatusTest extends TestCase
{
    /** SPEC section 5: Out of stock when 0; Low when 0 < stock < min; In stock otherwise. */
    public static function cases(): iterable
    {
        yield 'zero stock'             => [0, 10, StockStatus::OutOfStock];
        yield 'zero stock, min zero'   => [0, 0, StockStatus::OutOfStock];
        yield 'one'                    => [1, 10, StockStatus::Low];
        yield 'one below minimum'      => [9, 10, StockStatus::Low];
        yield 'equal to minimum'       => [10, 10, StockStatus::InStock];
        yield 'above minimum'          => [11, 10, StockStatus::InStock];
        yield 'min zero, some stock'   => [5, 0, StockStatus::InStock];
    }

    #[DataProvider('cases')]
    public function testForStockAndMinimum(int $stock, int $min, StockStatus $expected): void
    {
        $this->assertSame($expected, StockStatus::for($stock, $min));
    }

    public function testNegativeStockIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        StockStatus::for(-1, 10);
    }

    public function testNegativeMinimumIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        StockStatus::for(5, -1);
    }

    public function testLabels(): void
    {
        $this->assertSame('Out of stock', StockStatus::OutOfStock->label());
        $this->assertSame('Low', StockStatus::Low->label());
        $this->assertSame('In stock', StockStatus::InStock->label());
    }

    public function testCatalogSortOrderPutsOutOfStockFirstThenLow(): void
    {
        $this->assertLessThan(StockStatus::Low->sortOrder(), StockStatus::OutOfStock->sortOrder());
        $this->assertLessThan(StockStatus::InStock->sortOrder(), StockStatus::Low->sortOrder());
    }
}
