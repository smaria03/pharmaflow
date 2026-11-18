<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Service;

use PharmaFlow\Service\OrderRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** M1 quantity and stock warning, S1 urgent reason. */
final class OrderRulesTest extends TestCase
{
    private const QTY_ERROR = 'Enter a whole number from 1 to 9999';
    private const REASON_ERROR = 'Enter a reason of 5 to 200 characters';

    public static function quantities(): iterable
    {
        yield 'zero'          => ['0', false];
        yield 'one'           => ['1', true];
        yield 'max'           => ['9999', true];
        yield 'above max'     => ['10000', false];
        yield 'decimal'       => ['1.5', false];
        yield 'leading space' => [' 3', false];
        yield 'plus sign'     => ['+3', false];
        yield 'text'          => ['abc', false];
        yield 'negative'      => ['-1', false];
        yield 'empty'         => ['', false];
    }

    #[DataProvider('quantities')]
    public function testQuantityIsAWholeNumberFromOneTo9999(string $raw, bool $valid): void
    {
        $this->assertSame($valid ? null : self::QTY_ERROR, OrderRules::quantityError($raw));
    }

    public static function reasons(): iterable
    {
        yield '4 characters'     => [str_repeat('a', 4), false];
        yield '5 characters'     => [str_repeat('a', 5), true];
        yield '200 characters'   => [str_repeat('a', 200), true];
        yield '201 characters'   => [str_repeat('a', 201), false];
        yield 'whitespace only'  => ['          ', false];
        yield 'padded to 5'      => ['  abcd  ', false];
        yield 'multibyte 5'      => ['ééééé', true];
        yield 'multibyte 201'    => [str_repeat('é', 201), false];
    }

    #[DataProvider('reasons')]
    public function testUrgentReasonIsFiveTo200Characters(string $reason, bool $valid): void
    {
        $this->assertSame($valid ? null : self::REASON_ERROR, OrderRules::urgentReasonError(true, $reason));
    }

    public function testUrgentReasonWithInvalidUtf8OrControlCharactersIsAFieldError(): void
    {
        foreach (["Sepsis \xC3\x28 protocol", "Sepsis\0protocol", "Sepsis\x1Bprotocol", "Sepsis\x7Fprotocol"] as $reason) {
            $this->assertSame(self::REASON_ERROR, OrderRules::urgentReasonError(true, $reason), bin2hex($reason));
        }
        $this->assertNull(OrderRules::urgentReasonError(true, "Sepsis\tprotocol\r\nstarted"));
    }

    public function testReasonIsNotCheckedWhenNotUrgent(): void
    {
        $this->assertNull(OrderRules::urgentReasonError(false, ''));
    }

    public function testStockWarningOnlyWhenOrderingMoreThanTheShelfStock(): void
    {
        $this->assertNull(OrderRules::stockWarning(12, 12));
        $this->assertNull(OrderRules::stockWarning(5, 12));
        $this->assertSame(
            'Pharmacy has 12 in stock now; the rest may stay pending',
            OrderRules::stockWarning(20, 12)
        );
        $this->assertSame(
            'Pharmacy has none in stock now; this item may stay pending',
            OrderRules::stockWarning(5, 0)
        );
    }
}
