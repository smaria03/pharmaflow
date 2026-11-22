<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use LogicException;
use PharmaFlow\Model\OrderStatus;
use PharmaFlow\Service\OrderService;
use PharmaFlow\StaleOrderException;
use PharmaFlow\ValidationException;

/** M3 (confirm shipment) and M4 (partial shipment). */
final class ShipmentServiceTest extends ShipmentTestCase
{
    /** @param array<int, string> $toSend */
    private function assertRejected(int $orderId, array $toSend, array $expectedErrors): void
    {
        $version = $this->prepared($orderId);
        $before = $this->snapshot();
        try {
            $this->service->confirm($this->pharm01, $orderId, $toSend, $version);
            $this->fail('confirm should have been rejected');
        } catch (ValidationException $e) {
            $this->assertSame($expectedErrors, $e->errors());
        }
        $this->assertSame($before, $this->snapshot(), 'nothing is saved');
    }

    public function testFullShipmentUpdatesStockLedgerStatusAndTimelineInOneGo(): void
    {
        $this->prepared(1004);
        $before = $this->order(1004);
        $order = $this->service->confirm($this->pharm01, 1004, [11 => '40', 12 => '30', 13 => '20'], $before->version());

        $this->assertSame(OrderStatus::Sent, $order->status);
        $this->assertNotSame($before->version(), $order->version());
        $this->assertSame([420, 280, 130], [$this->stock(1), $this->stock(4), $this->stock(12)]);

        $shipment = self::$pdo->query('SELECT id, sent_by FROM shipments WHERE order_id = 1004')->fetchAll();
        $this->assertCount(1, $shipment);
        $this->assertSame(2, $shipment[0]['sent_by']);
        $items = self::$pdo->query(
            "SELECT order_item_id, quantity FROM shipment_items WHERE shipment_id = {$shipment[0]['id']} ORDER BY 1"
        )->fetchAll();
        $this->assertSame([[11, 40], [12, 30], [13, 20]], array_map(fn ($r) => [$r['order_item_id'], $r['quantity']], $items));
        $moves = self::$pdo->query(
            "SELECT medication_id, user_id, type, quantity FROM stock_movements
              WHERE shipment_id = {$shipment[0]['id']} ORDER BY medication_id"
        )->fetchAll();
        $this->assertSame([
            ['medication_id' => 1, 'user_id' => 2, 'type' => 'shipment', 'quantity' => -40],
            ['medication_id' => 4, 'user_id' => 2, 'type' => 'shipment', 'quantity' => -30],
            ['medication_id' => 12, 'user_id' => 2, 'type' => 'shipment', 'quantity' => -20],
        ], $moves);

        $this->assertSame(['status' => 'sent', 'user_id' => 2, 'note' => null], array_slice($this->events(1004), -1)[0]);
        $this->assertNotContains(1004, $this->queueIds());
        $this->assertLedgerMatchesBalance();
    }

    public function testDefaultToSendIsMinOfPendingAndStock(): void
    {
        $this->assertSame([40, 12], array_map(fn ($i) => $i->maxToSend(), $this->order(1006)->items));
        $item = $this->order(1002)->items[0];   // Ceftriaxone: 20 of 30 sent, stock 0
        $this->assertSame([20, 10, 0, 0], [$item->qtySent, $item->qtyPending, $item->inStock, $item->maxToSend()]);
    }

    public function testPartialShipmentKeepsItsPlaceAndTheWardSeesWhatIsPending(): void
    {
        $queueBefore = $this->queueIds();
        $order = $this->service->confirm($this->pharm01, 1006, [15 => '40', 16 => '12'], $this->prepared(1006));

        $this->assertSame(OrderStatus::PartiallySent, $order->status);
        $this->assertSame(0, $this->stock(2));
        $this->assertSame($queueBefore, $this->queueIds());

        $ward = (new OrderService())->findForWard($this->user(4), 1006);
        $this->assertSame([[40, 0], [12, 8]], array_map(fn ($i) => [$i->qtySent, $i->qtyPending], $ward->items));
        $this->assertSame('1 item still pending', $ward->pendingNote());
        $this->assertLedgerMatchesBalance();
    }

    public function testEveryShipmentAddsAnEventEvenWhenTheStatusStaysPartiallySent(): void
    {
        self::$pdo->exec("UPDATE medications SET current_stock = 5 WHERE id = 3");
        self::$pdo->exec("INSERT INTO stock_movements (medication_id, user_id, type, quantity) VALUES (3, 1, 'delivery', 5)");

        $order = $this->service->confirm($this->pharm04, 1002, [4 => '5'], $this->prepared(1002, $this->pharm04));

        $this->assertSame(OrderStatus::PartiallySent, $order->status);
        $partial = array_filter($this->events(1002), fn ($e) => $e['status'] === 'partially_sent');
        $this->assertCount(2, $partial);
        $this->assertSame(5, $order->items[0]->qtyPending);
        $this->assertLedgerMatchesBalance();
    }

    public function testToSendAbovePendingOrStockIsRejectedOnItsLine(): void
    {
        $this->assertRejected(1006, [15 => '41', 16 => '13'], [
            'to_send.15' => 'Enter a whole number from 0 to 40',
            'to_send.16' => 'Only 12 in stock now',
        ]);
    }

    public function testBadFormatsAreRejected(): void
    {
        foreach (['', '-1', '1.5', 'abc'] as $raw) {
            $this->assertRejected(1006, [15 => $raw, 16 => '1'], ['to_send.15' => 'Enter a whole number from 0 to 40']);
        }
    }

    public function testAShipmentNeedsAtLeastOneQuantity(): void
    {
        $error = ['to_send' => 'Enter a quantity to send for at least one item'];
        $this->assertRejected(1006, [15 => '0', 16 => '0'], $error);
        $this->assertRejected(1006, [], $error);
        $this->assertRejected(1006, [11 => '5'], $error);   // item 11 belongs to order 1004: ignored
    }

    public function testStockLoweredAfterTheFormWasLoadedIsRejectedWithTheNewValue(): void
    {
        $version = $this->prepared(1004);
        self::$pdo->exec('UPDATE medications SET current_stock = 10 WHERE id = 12');
        $before = $this->snapshot();
        try {
            $this->service->confirm($this->pharm01, 1004, [11 => '40', 13 => '20'], $version);
            $this->fail('confirm should have been rejected');
        } catch (ValidationException $e) {
            $this->assertSame(['to_send.13' => 'Only 10 in stock now'], $e->errors());
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function testAStaleVersionIsRefused(): void
    {
        $version = $this->version(1004);
        $this->service->startPreparing($this->pharm04, 1004, $version);
        $before = $this->snapshot();

        $this->expectException(StaleOrderException::class);
        $this->expectExceptionMessage('This order changed since you opened it. Check the new values and try again.');
        try {
            $this->service->confirm($this->pharm01, 1004, [11 => '40'], $version);
        } finally {
            $this->assertSame($before, $this->snapshot());
        }
    }

    public function testAFinishedOrderCannotBeShipped(): void
    {
        $this->expectException(StaleOrderException::class);
        $this->service->confirm($this->pharm01, 1001, [1 => '1'], $this->version(1001));
    }

    public function testADeactivatedMedicationCanStillBeShipped(): void
    {
        self::$pdo->exec('UPDATE medications SET is_active = FALSE WHERE id = 12');
        $order = $this->service->confirm($this->pharm01, 1004, [13 => '20'], $this->prepared(1004));
        $this->assertSame(OrderStatus::PartiallySent, $order->status);
        $this->assertSame(130, $this->stock(12));
    }

    public function testAnyPharmacistCanConfirmAnOrderAnotherOneIsPreparing(): void
    {
        $toSend = [6 => '20', 7 => '6', 8 => '10', 9 => '10', 10 => '10'];   // 1003, started by pharm.01
        $order = $this->service->confirm($this->pharm04, 1003, $toSend, $this->version(1003));
        $this->assertSame(OrderStatus::Sent, $order->status);
    }

    public function testOnlyPharmacistsCanConfirm(): void
    {
        $this->expectException(LogicException::class);
        $this->service->confirm($this->user(4), 1006, [15 => '1'], $this->version(1006));
    }
}
