<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use LogicException;
use PharmaFlow\Model\OrderStatus;
use PharmaFlow\Service\OrderService;
use PharmaFlow\StaleOrderException;
use PharmaFlow\ValidationException;

/** S2 (start preparing) and M4 (close an order that can't be fully supplied). */
final class OrderActionsTest extends ShipmentTestCase
{
    private function assertStale(callable $action): void
    {
        $before = $this->snapshot();
        try {
            $action();
            $this->fail('the action should have been refused');
        } catch (StaleOrderException) {
        }
        $this->assertSame($before, $this->snapshot(), 'nothing is saved');
    }

    public function testStartPreparingFromSubmittedShowsWhoIsPreparing(): void
    {
        $version = $this->version(1004);
        $this->service->startPreparing($this->pharm04, 1004, $version);

        $order = $this->order(1004);
        $this->assertSame(OrderStatus::InPreparation, $order->status);
        $this->assertNotSame($version, $order->version());
        $this->assertSame(['status' => 'in_preparation', 'user_id' => 3, 'note' => null], array_slice($this->events(1004), -1)[0]);
        $entry = array_values(array_filter($this->queue->queue($this->pharm01), fn ($e) => $e->id === 1004))[0];
        $this->assertSame('pharm.04', $entry->preparedBy);
    }

    public function testStartPreparingAgainFromPartiallySent(): void
    {
        $this->service->startPreparing($this->pharm01, 1002, $this->version(1002));
        $this->assertSame(OrderStatus::InPreparation, $this->order(1002)->status);
    }

    public function testStartPreparingIsRefusedWhenAlreadyInPreparationFinishedOrStale(): void
    {
        $this->assertStale(fn () => $this->service->startPreparing($this->pharm04, 1003, $this->version(1003)));
        $this->assertStale(fn () => $this->service->startPreparing($this->pharm04, 1001, $this->version(1001)));
        $this->assertStale(fn () => $this->service->startPreparing($this->pharm04, 1004, 'not-the-version'));
    }

    public function testCloseFromEveryOpenStatusStoresTheReasonWithoutStockChange(): void
    {
        $stockBefore = self::$pdo->query('SELECT id, current_stock FROM medications ORDER BY id')->fetchAll();
        $movementsBefore = self::$pdo->query('SELECT count(*) FROM stock_movements')->fetchColumn();

        foreach ([1004, 1003, 1002] as $id) {   // submitted, in_preparation, partially_sent
            $version = $this->version($id);
            $this->service->close($this->pharm04, $id, '  Supplier out of stock until Monday  ', $version);

            $order = $this->order($id);
            $this->assertSame(OrderStatus::Closed, $order->status);
            $this->assertNotSame($version, $order->version());
            $this->assertSame(
                ['status' => 'closed', 'user_id' => 3, 'note' => 'Supplier out of stock until Monday'],
                array_slice($this->events($id), -1)[0]
            );
            $this->assertNotContains($id, $this->queueIds());
        }
        $this->assertSame($stockBefore, self::$pdo->query('SELECT id, current_stock FROM medications ORDER BY id')->fetchAll());
        $this->assertSame($movementsBefore, self::$pdo->query('SELECT count(*) FROM stock_movements')->fetchColumn());
    }

    public function testCloseReasonMustBeFiveTo200Characters(): void
    {
        foreach (['abcd', str_repeat('a', 201)] as $reason) {
            $before = $this->snapshot();
            try {
                $this->service->close($this->pharm01, 1004, $reason, $this->version(1004));
                $this->fail('close should have been rejected');
            } catch (ValidationException $e) {
                $this->assertSame(['reason' => 'Enter a reason of 5 to 200 characters'], $e->errors());
            }
            $this->assertSame($before, $this->snapshot());
        }
    }

    public function testCloseIsRefusedOnAFinishedOrderOrAStaleVersion(): void
    {
        $this->assertStale(fn () => $this->service->close($this->pharm01, 1001, 'Already sent anyway', $this->version(1001)));
        $this->assertStale(fn () => $this->service->close($this->pharm01, 1004, 'Supplier out of stock', 'not-the-version'));
    }

    public function testTheWardSeesTheCloseReasonInTheTimeline(): void
    {
        $this->service->close($this->pharm01, 1006, 'Amoxicillin recalled by supplier', $this->version(1006));

        $order = (new OrderService())->findForWard($this->user(4), 1006);
        $last = $order->events[count($order->events) - 1];
        $this->assertSame(OrderStatus::Closed, $last->status);
        $this->assertSame('Amoxicillin recalled by supplier', $last->note);
        $this->assertSame('pharm.01', $last->username);
        $this->assertSame(OrderStatus::Submitted, $order->events[0]->status);
    }

    public function testOnlyPharmacistsCanStartPreparingOrClose(): void
    {
        $nurse = $this->user(4);
        try {
            $this->service->startPreparing($nurse, 1006, $this->version(1006));
            $this->fail('a nurse cannot start preparing');
        } catch (LogicException) {
        }
        $this->expectException(LogicException::class);
        $this->service->close($nurse, 1006, 'Not needed anymore', $this->version(1006));
    }
}
