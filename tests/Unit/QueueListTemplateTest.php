<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit;

use DateTimeImmutable;
use PharmaFlow\Model\OrderStatus;
use PharmaFlow\Tests\Unit\Model\QueueEntryTest;
use PHPUnit\Framework\TestCase;

/** M2: the queue list partial (also the polled fragment). */
final class QueueListTemplateTest extends TestCase
{
    /** @param list<\PharmaFlow\Model\QueueEntry> $entries */
    private function html(array $entries): string
    {
        return partial('queue-list', ['entries' => $entries]);
    }

    public function testEmptyQueueShowsNoPendingOrders(): void
    {
        $this->assertStringContainsString('No pending orders', $this->html([]));
        $this->assertStringNotContainsString('queue__summary', $this->html([]));
    }

    /** UX review #16: the count and the sort rule sit inside the polled fragment, so both stay current. */
    public function testSummaryCountsOrdersAndExplainsTheOrder(): void
    {
        $two = $this->html([QueueEntryTest::entry(), QueueEntryTest::entry()]);
        $this->assertStringContainsString('2 pending orders', $two);
        $this->assertStringContainsString('Urgent first, then oldest first', $two);
        $this->assertStringContainsString('1 pending order</strong>', $this->html([QueueEntryTest::entry()]));
    }

    public function testInPreparationShowsWhoAndSince(): void
    {
        $since = new DateTimeImmutable();
        $html = $this->html([QueueEntryTest::entry(
            status: OrderStatus::InPreparation,
            preparedBy: 'pharm.01',
            preparingSince: $since,
        )]);
        $this->assertStringContainsString('In preparation by pharm.01 since ' . time_tag($since, inSentence: true), $html);
    }

    public function testUrgentEntryShowsLabelAndReason(): void
    {
        $html = $this->html([QueueEntryTest::entry(isUrgent: true, urgentReason: 'Sepsis protocol')]);
        $this->assertStringContainsString('Urgent', $html);
        $this->assertStringContainsString('Sepsis protocol', $html);
        $this->assertStringContainsString('3 items', $html);
    }

    public function testDynamicValuesAreEscaped(): void
    {
        $html = $this->html([QueueEntryTest::entry(
            wardName: '<script>x</script>',
            isUrgent: true,
            urgentReason: '"><img src=x>',
        )]);
        $this->assertStringNotContainsString('<script>x', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;script&gt;x', $html);
    }
}
