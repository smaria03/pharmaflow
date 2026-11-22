<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use DateTimeImmutable;
use PharmaFlow\Model\OrderEvent;
use PharmaFlow\Model\OrderEventKind;
use PharmaFlow\Model\OrderStatus;
use PHPUnit\Framework\TestCase;

/** The timeline label of an event: its status, or "Stopped preparing" for S2b (ADR-018). */
final class OrderEventTest extends TestCase
{
    public function testLabel(): void
    {
        $at = new DateTimeImmutable();
        $this->assertSame('In preparation', (new OrderEvent(OrderStatus::InPreparation, 'pharm.01', null, $at))->label());
        $stopped = new OrderEvent(OrderStatus::Submitted, 'pharm.04', null, $at, OrderEventKind::StopPreparing);
        $this->assertSame('Stopped preparing', $stopped->label());
        $this->assertSame(['status', 'stop_preparing'], array_map(static fn ($k) => $k->value, OrderEventKind::cases()));
    }
}
