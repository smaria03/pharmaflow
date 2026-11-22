<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use PharmaFlow\Model\OrderStatus;
use PharmaFlow\Model\WardOrderFilter;
use PharmaFlow\Model\WardStatusFilter;
use PHPUnit\Framework\TestCase;

/** S6: the status filter and "Urgent only" on My ward's orders, and their URL parameters. */
final class WardOrderFilterTest extends TestCase
{
    public function testStatusGroups(): void
    {
        $this->assertSame(['All', 'Open', 'Sent', 'Closed'],
            array_map(static fn (WardStatusFilter $s): string => $s->label(), WardStatusFilter::cases()));
        $this->assertNull(WardStatusFilter::All->statuses(), 'All: no status condition (cancelled orders too)');
        $this->assertSame(OrderStatus::open(), WardStatusFilter::Open->statuses());
        $this->assertSame([OrderStatus::Sent], WardStatusFilter::Sent->statuses());
        $this->assertSame([OrderStatus::Closed], WardStatusFilter::Closed->statuses());
    }

    public function testReadsTheQueryAndUnknownValuesCountAsAll(): void
    {
        $filter = WardOrderFilter::fromQuery(['status' => 'open', 'urgent' => '1']);
        $this->assertSame(WardStatusFilter::Open, $filter->status);
        $this->assertTrue($filter->urgentOnly);
        $bad = WardOrderFilter::fromQuery(['status' => 'cancelled', 'urgent' => 'yes']);
        $this->assertSame(WardStatusFilter::All, $bad->status);
        $this->assertFalse($bad->urgentOnly);
        $this->assertFalse(WardOrderFilter::fromQuery(['status' => ['open']])->isFiltered());
    }

    public function testListPathKeepsOnlyNonDefaultParameters(): void
    {
        $this->assertSame('/ward/orders.php', (new WardOrderFilter())->listPath());
        $this->assertSame('/ward/orders.php?status=sent&urgent=1', (new WardOrderFilter(WardStatusFilter::Sent, true))->listPath());
        $this->assertSame(['urgent' => '1'], (new WardOrderFilter(WardStatusFilter::All, true))->params());
    }
}
