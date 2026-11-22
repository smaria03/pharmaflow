<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** UX review #6: the error banner lists each error and links to its field, and takes focus on load. */
final class ErrorSummaryTemplateTest extends TestCase
{
    public function testEachErrorLinksToItsFieldWithLabelAndMessage(): void
    {
        $html = partial('error-summary', [
            'errors' => ['reason' => 'Enter a reason of 5 to 200 characters', 'to_send.11' => 'Enter a whole number from 0 to 40'],
            'fields' => ['reason' => ['close-reason', 'Reason for closing'], 'to_send.11' => ['to-send-11', 'To send for Paracetamol']],
        ]);
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('tabindex="-1"', $html);
        $this->assertStringContainsString('autofocus', $html);
        $this->assertStringContainsString('Please correct the errors below.', $html);
        $this->assertStringContainsString('<a class="link-standalone" href="#close-reason">Reason for closing: Enter a reason of 5 to 200 characters</a>', $html);
        $this->assertStringContainsString('<a class="link-standalone" href="#to-send-11">To send for Paracetamol: Enter a whole number from 0 to 40</a>', $html);
    }

    public function testErrorWithoutAKnownFieldIsListedWithoutALink(): void
    {
        $html = partial('error-summary', ['errors' => ['items' => 'Add at least one medication'], 'fields' => []]);
        $this->assertStringContainsString('<li>Add at least one medication</li>', $html);
    }

    public function testCustomMessageAndEscaping(): void
    {
        $html = partial('error-summary', [
            'errors' => ['name' => '<b>bad</b>'],
            'fields' => ['name' => ['name', 'Name']],
            'message' => 'Nothing was saved. Please check the form below.',
        ]);
        $this->assertStringContainsString('Nothing was saved. Please check the form below.', $html);
        $this->assertStringContainsString('Name: &lt;b&gt;bad&lt;/b&gt;', $html);
    }

    public function testNothingRenderedWithoutErrors(): void
    {
        $this->assertSame('', trim(partial('error-summary', ['errors' => [], 'fields' => []])));
    }
}
