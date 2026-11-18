<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Service;

use PharmaFlow\Service\ShipmentRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** M3 "To send" range and M4 close reason. */
final class ShipmentRulesTest extends TestCase
{
    public static function badFormats(): iterable
    {
        foreach (['', '-1', '1.5', '01', 'abc', ' 3', '1e2'] as $raw) {
            yield "'$raw'" => [$raw];
        }
    }

    #[DataProvider('badFormats')]
    public function testToSendMustBeAWholeNumber(string $raw): void
    {
        $this->assertSame('Enter a whole number from 0 to 5', ShipmentRules::toSendError($raw, 5, 12));
    }

    public function testToSendFromZeroToMinOfPendingAndStock(): void
    {
        $this->assertNull(ShipmentRules::toSendError('0', 5, 12));
        $this->assertNull(ShipmentRules::toSendError('5', 5, 12));
        $this->assertSame('Enter a whole number from 0 to 5', ShipmentRules::toSendError('6', 5, 12));
    }

    public function testToSendWithinPendingButAboveStockSaysHowManyAreLeft(): void
    {
        $this->assertNull(ShipmentRules::toSendError('12', 20, 12));
        $this->assertSame('Only 12 in stock now', ShipmentRules::toSendError('13', 20, 12));
        $this->assertSame('Only 0 in stock now', ShipmentRules::toSendError('1', 20, 0));
    }

    public function testCloseReasonIsFiveTo200CharactersAfterTrimming(): void
    {
        $error = 'Enter a reason of 5 to 200 characters';
        $this->assertSame($error, ShipmentRules::closeReasonError('abcd'));
        $this->assertSame($error, ShipmentRules::closeReasonError('   abcd   '));
        $this->assertNull(ShipmentRules::closeReasonError('abcde'));
        $this->assertNull(ShipmentRules::closeReasonError(str_repeat('é', 200)));
        $this->assertSame($error, ShipmentRules::closeReasonError(str_repeat('a', 201)));
    }

    public function testCloseReasonWithInvalidUtf8OrControlCharactersIsAFieldError(): void
    {
        $error = 'Enter a reason of 5 to 200 characters';
        foreach (["Out of \xC3\x28 stock", "Out of\0stock", "Out of\x1Bstock", "Out of\x7Fstock"] as $reason) {
            $this->assertSame($error, ShipmentRules::closeReasonError($reason), bin2hex($reason));
        }
        $this->assertNull(ShipmentRules::closeReasonError("Out of stock\r\nuntil\tMonday"));
    }
}
