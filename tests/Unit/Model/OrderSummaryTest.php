<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use DateTimeImmutable;
use PharmaFlow\Model\OrderStatus;
use PharmaFlow\Model\OrderSummary;
use PHPUnit\Framework\TestCase;

/** M5: one row of the ward's order list. */
final class OrderSummaryTest extends TestCase
{
    public static function summary(
        int $id = 1042,
        int $itemCount = 3,
        bool $isUrgent = false,
        OrderStatus $status = OrderStatus::Submitted,
        ?DateTimeImmutable $createdAt = null,
    ): OrderSummary {
        return new OrderSummary(
            id: $id,
            createdAt: $createdAt ?? new DateTimeImmutable(),
            itemCount: $itemCount,
            isUrgent: $isUrgent,
            status: $status,
        );
    }

    public function testNumber(): void
    {
        $this->assertSame('#1042', self::summary()->number());
    }

    public function testItemCountLabel(): void
    {
        $this->assertSame('1 item', self::summary(itemCount: 1)->itemCountLabel());
        $this->assertSame('3 items', self::summary(itemCount: 3)->itemCountLabel());
    }
}
