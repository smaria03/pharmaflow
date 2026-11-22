<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Service;

use PharmaFlow\Service\MedicationRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** M7: name, strength, form (fixed list) and minimum level are required; minimum is a whole number >= 0. */
final class MedicationRulesTest extends TestCase
{
    public function testNameIsRequiredUpTo100Characters(): void
    {
        $this->assertNull(MedicationRules::nameError('Paracetamol'));
        $this->assertNull(MedicationRules::nameError(str_repeat('a', 100)));
        $this->assertNull(MedicationRules::nameError('  Paracetamol  '), 'trimmed');
        foreach (['', '   ', str_repeat('a', 101), "Para\x00cetamol", "\xC3\x28"] as $bad) {
            $this->assertSame('Enter a name of 1 to 100 characters', MedicationRules::nameError($bad));
        }
    }

    public function testStrengthIsRequiredUpTo40Characters(): void
    {
        $this->assertNull(MedicationRules::strengthError('875 mg + 125 mg'));
        $this->assertNull(MedicationRules::strengthError(str_repeat('9', 40)));
        foreach (['', ' ', str_repeat('9', 41), "5\x07mg"] as $bad) {
            $this->assertSame('Enter a strength of 1 to 40 characters', MedicationRules::strengthError($bad));
        }
    }

    public function testTextOfOnlyUnicodeWhitespaceIsEmpty(): void
    {
        // No-break space, ideographic space, em space, thin space, line separator, next line.
        foreach (["\u{00A0}", "\u{3000}", " \u{2003}\u{2009} ", "\u{2028}", "\u{0085}", "\u{202F}\u{205F}\u{1680}"] as $blank) {
            $this->assertSame('Enter a name of 1 to 100 characters', MedicationRules::nameError($blank));
            $this->assertSame('Enter a strength of 1 to 40 characters', MedicationRules::strengthError($blank));
        }
    }

    public function testCleanTrimsTheEndsAndTurnsInnerWhitespaceIntoOneSpace(): void
    {
        $this->assertSame('Paracetamol', MedicationRules::clean("\u{00A0} Paracetamol\u{3000}\t"));
        // Lookalikes of "500 mg" become "500 mg", so the duplicate check sees them (security review, Medium).
        $this->assertSame('500 mg', MedicationRules::clean("500\u{00A0}mg\u{2009}"));
        $this->assertSame('10 mg/2 ml', MedicationRules::clean("10\u{2003}\u{2003}mg/2 \u{202F} ml"));
        $this->assertSame("\xC3\x28", MedicationRules::clean("\xC3\x28"), 'invalid UTF-8 is left for the error check');
    }

    public function testInvisibleAndBidiCharactersAreRejected(): void
    {
        // Zero-width space/joiners, word joiner, BOM, soft hyphen, bidi override and isolate, C1 control.
        foreach (["\u{200B}", "\u{200C}", "\u{200D}", "\u{2060}", "\u{FEFF}", "\u{00AD}", "\u{202E}", "\u{2066}", "\u{0090}"] as $char) {
            $this->assertSame('Enter a name of 1 to 100 characters', MedicationRules::nameError("Amoxicillin$char"), bin2hex($char));
            $this->assertSame('Enter a strength of 1 to 40 characters', MedicationRules::strengthError("500$char mg"), bin2hex($char));
        }
    }

    public function testLongInnerWhitespaceIsHandledInLinearTime(): void
    {
        // Used to backtrack quadratically on "a" + many spaces + "b" (security review, Low).
        $this->assertSame('a b', MedicationRules::clean('a' . str_repeat(' ', 1_000_000) . 'b'));
    }

    public function testLengthIsCountedAfterUnicodeTrimming(): void
    {
        $this->assertNull(MedicationRules::nameError("\u{00A0}" . str_repeat('a', 100) . "\u{3000}"));
        $this->assertNull(MedicationRules::strengthError("\u{2003}" . str_repeat('9', 40)));
    }

    public function testFormMustBeFromTheList(): void
    {
        $this->assertNull(MedicationRules::formError('tablet'));
        $this->assertNull(MedicationRules::formError('oral solution'));
        foreach (['', 'Tablet', 'pill', 'tablet '] as $bad) {
            $this->assertSame('Choose a form from the list', MedicationRules::formError($bad));
        }
    }

    public static function badMinimums(): iterable
    {
        foreach (['', '-1', '1.5', '01', 'abc', ' 3', '1e2', '100000'] as $raw) {
            yield "'$raw'" => [$raw];
        }
    }

    #[DataProvider('badMinimums')]
    public function testMinimumMustBeAWholeNumberFrom0To99999(string $raw): void
    {
        $this->assertSame('Enter a whole number from 0 to 99999', MedicationRules::minStockError($raw));
    }

    public function testMinimumBoundaries(): void
    {
        $this->assertNull(MedicationRules::minStockError('0'));
        $this->assertNull(MedicationRules::minStockError('99999'));
    }
}
