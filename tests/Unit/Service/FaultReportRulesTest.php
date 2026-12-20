<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Service;

use PharmaFlow\Service\FaultReportRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** F4: the fault description (10–1000 characters after trimming) and the device code PharmaFlow accepts. */
final class FaultReportRulesTest extends TestCase
{
    public function testDescriptionIsTrimmedButKeepsItsLines(): void
    {
        $this->assertSame("Screen black.\nAlarms sound.", FaultReportRules::clean("  \n Screen black.\nAlarms sound. \t\n"));
    }

    public static function lengths(): iterable
    {
        yield '9 characters'             => [str_repeat('a', 9), false];
        yield '10 characters'            => [str_repeat('a', 10), true];
        yield '1000 characters'          => [str_repeat('a', 1000), true];
        yield '1001 characters'          => [str_repeat('a', 1001), false];
        yield 'empty'                    => ['', false];
        yield 'spaces do not count'      => ['   short   ', false];
        yield '10 characters, multibyte' => [str_repeat('é', 10), true];
        yield '1000 multibyte characters (2000 bytes)' => [str_repeat('é', 1000), true];
    }

    #[DataProvider('lengths')]
    public function testDescriptionLength(string $typed, bool $valid): void
    {
        $error = FaultReportRules::descriptionError(FaultReportRules::clean($typed));
        $valid ? $this->assertNull($error) : $this->assertSame('Enter a description of 10 to 1000 characters', $error);
    }

    public function testInvalidUtf8IsRefused(): void
    {
        $this->assertNotNull(FaultReportRules::descriptionError("Broken \xC3\x28 text here"));
    }

    public static function codes(): iterable
    {
        yield 'documented' => ['EQ-0001', true];
        yield 'empty'      => ['', false];
        yield 'lower case' => ['eq-0001', false];
        yield 'path'       => ['../EQ-0001', false];
        yield 'query'      => ['EQ-0001&x=1', false];
        yield 'too long'   => [str_repeat('A', 33), false];
        yield 'trailing newline (security review F4)' => ["EQ-0001\n", false];
    }

    #[DataProvider('codes')]
    public function testEquipmentCode(string $code, bool $valid): void
    {
        $this->assertSame($valid, FaultReportRules::isEquipmentCode($code));
    }
}
