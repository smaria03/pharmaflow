<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use DateTimeImmutable;
use PharmaFlow\Model\OrderStatus;
use PharmaFlow\Model\QueueEntry;
use PHPUnit\Framework\TestCase;

final class QueueEntryTest extends TestCase
{
    public static function entry(
        int $itemCount = 3,
        string $wardName = 'ICU',
        OrderStatus $status = OrderStatus::Submitted,
        ?string $preparedBy = null,
        ?DateTimeImmutable $preparingSince = null,
        bool $isUrgent = false,
        ?string $urgentReason = null,
    ): QueueEntry {
        return new QueueEntry(
            id: 1042,
            wardName: $wardName,
            createdAt: new DateTimeImmutable(),
            itemCount: $itemCount,
            isUrgent: $isUrgent,
            urgentReason: $urgentReason,
            status: $status,
            preparedBy: $preparedBy,
            preparingSince: $preparingSince,
        );
    }

    public function testNumber(): void
    {
        $this->assertSame('#1042', self::entry()->number());
    }

    public function testItemCountLabel(): void
    {
        $this->assertSame('1 item', self::entry(itemCount: 1)->itemCountLabel());
        $this->assertSame('3 items', self::entry(itemCount: 3)->itemCountLabel());
    }
}
