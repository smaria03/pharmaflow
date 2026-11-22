<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit;

use DateTimeImmutable;
use PharmaFlow\Model\OrderStatus;
use PharmaFlow\Tests\Unit\Model\OrderSummaryTest;
use PHPUnit\Framework\TestCase;

/** M5: the ward's order list partial (also the polled fragment). */
final class WardOrderListTemplateTest extends TestCase
{
    /** @param list<\PharmaFlow\Model\OrderSummary> $orders */
    private function html(array $orders): string
    {
        return partial('ward-order-list', ['orders' => $orders]);
    }

    public function testEmptyListSaysSoAndLinksToNewOrder(): void
    {
        $html = $this->html([]);
        $this->assertStringContainsString('No orders in the last 7 days', $html);
        $this->assertStringContainsString('/ward/new-order.php', $html);
        // UX review #25: the link stands on its own line, not tacked onto the sentence
        $this->assertMatchesRegularExpression('#<p[^>]*>\s*<a class="link-standalone" href="[^"]*/ward/new-order\.php">New order</a>\s*</p>#', $html);
    }

    /** S6: with a filter applied, an empty list means no match, not "no orders". */
    public function testFilteredEmptyListSaysNoOrdersMatch(): void
    {
        $html = partial('ward-order-list', ['orders' => [], 'filtered' => true]);
        $this->assertStringContainsString('No orders match.', $html);
        $this->assertStringNotContainsString('No orders in the last 7 days', $html);
    }

    public function testRowShowsNumberTimeItemCountAndStatusWithAStableLinkId(): void
    {
        $created = new DateTimeImmutable('-1 hour');
        $html = $this->html([OrderSummaryTest::summary(
            id: 1042,
            itemCount: 2,
            status: OrderStatus::PartiallySent,
            createdAt: $created,
        )]);
        $this->assertStringContainsString('id="ward-order-1042"', $html);
        $this->assertStringContainsString('Order #1042', $html);
        $this->assertStringContainsString('/ward/order.php?id=1042', $html);
        $this->assertStringContainsString('Ordered ' . time_tag($created, inSentence: true), $html);
        $this->assertStringContainsString('2 items', $html);
        $this->assertStringContainsString('Partially sent', $html);
        $this->assertStringNotContainsString('Urgent', $html);
    }

    public function testUrgentRowShowsTheUrgentLabel(): void
    {
        $html = $this->html([OrderSummaryTest::summary(isUrgent: true)]);
        $this->assertStringContainsString('Urgent', $html);
    }

    public function testRowsKeepTheGivenOrder(): void
    {
        $html = $this->html([OrderSummaryTest::summary(id: 1010), OrderSummaryTest::summary(id: 1003)]);
        $this->assertLessThan(strpos($html, '#1003'), strpos($html, '#1010'));
    }
}
