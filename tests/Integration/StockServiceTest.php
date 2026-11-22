<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use LogicException;
use PharmaFlow\Model\MovementType;
use PharmaFlow\Model\StockMovement;
use PharmaFlow\Model\User;
use PharmaFlow\Service\StockRules;
use PharmaFlow\Service\StockService;
use PharmaFlow\ValidationException;

/**
 * M8: deliveries and corrections, each one ledger row in the same transaction as the stock update (NF2),
 * and the stale-stock check on corrections (ADR-010).
 * Seed: Amoxicillin (2) stock 12; Paracetamol (1) has an opening count, a delivery and a shipment for #1001.
 */
final class StockServiceTest extends ShipmentTestCase
{
    private StockService $stockService;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockService = new StockService();
        $this->admin = $this->user(1);
    }

    /** @param callable(): void $action */
    private function assertRejected(callable $action, array $expectedErrors): void
    {
        $before = $this->snapshot();
        try {
            $action();
            $this->fail('should have been rejected');
        } catch (ValidationException $e) {
            $this->assertSame($expectedErrors, $e->errors());
        }
        $this->assertSame($before, $this->snapshot(), 'nothing is saved');
    }

    /** @return array<string, mixed> the newest ledger row */
    private function lastMovement(): array
    {
        return self::$pdo->query(
            'SELECT medication_id, user_id, type, quantity, reason, shipment_id FROM stock_movements ORDER BY id DESC LIMIT 1'
        )->fetch();
    }

    public function testDeliveryIncreasesStockAndRecordsWhoDidIt(): void
    {
        $this->stockService->recordDelivery($this->admin, 2, '50');

        $this->assertSame(62, $this->stock(2));
        $this->assertSame(
            ['medication_id' => 2, 'user_id' => 1, 'type' => 'delivery', 'quantity' => 50, 'reason' => null, 'shipment_id' => null],
            $this->lastMovement()
        );
        $this->assertLedgerMatchesBalance();
    }

    public function testInvalidDeliverySavesNothing(): void
    {
        foreach (['0', '100000', '-5', '2.5', ''] as $raw) {
            $this->assertRejected(
                fn () => $this->stockService->recordDelivery($this->admin, 2, $raw),
                ['quantity' => 'Enter a whole number from 1 to 99999']
            );
        }
    }

    public function testCorrectionStoresTheDifferenceInEitherDirection(): void
    {
        $this->assertSame(-2, $this->stockService->recordCorrection($this->admin, 2, '10', ' Two capsules damaged ', '12'));
        $this->assertSame(10, $this->stock(2));
        $this->assertSame(
            ['medication_id' => 2, 'user_id' => 1, 'type' => 'correction', 'quantity' => -2, 'reason' => 'Two capsules damaged', 'shipment_id' => null],
            $this->lastMovement()
        );

        $this->assertSame(5, $this->stockService->recordCorrection($this->admin, 2, '15', 'Box found in storeroom', '10'));
        $this->assertSame(15, $this->stock(2));
        $this->assertLedgerMatchesBalance();
    }

    public function testCorrectionToZeroIsAllowed(): void
    {
        $this->assertSame(-12, $this->stockService->recordCorrection($this->admin, 2, '0', 'Whole batch recalled', '12'));
        $this->assertSame(0, $this->stock(2));
    }

    public function testCountedEqualToCurrentIsNoChangeToRecord(): void
    {
        $this->assertRejected(
            fn () => $this->stockService->recordCorrection($this->admin, 2, '12', 'Weekly count', '12'),
            ['counted' => 'No change to record']
        );
    }

    public function testCorrectionNeedsAValidCountAndAReason(): void
    {
        $this->assertRejected(
            fn () => $this->stockService->recordCorrection($this->admin, 2, 'abc', 'abc', '12'),
            [
                'counted' => 'Enter a whole number from 0 to 99999',
                'reason'  => 'Enter a reason of 5 to 200 characters',
            ]
        );
    }

    public function testCorrectionIsRejectedWhenStockChangedAfterTheFormWasOpened(): void
    {
        // The admin opens the form while Amoxicillin shows 12; a pharmacist then ships 5 of order #1006.
        $order = $this->order(1006);
        $this->service->confirm($this->pharm01, 1006, [15 => '0', 16 => '5'], $order->version());
        $this->assertSame(7, $this->stock(2));

        $this->assertRejected(
            fn () => $this->stockService->recordCorrection($this->admin, 2, '10', 'Weekly count', '12'),
            ['counted' => StockRules::staleStockMessage(7)]
        );
        // Even a count that matches the new level must be redone: it was counted before the shipment.
        $this->assertRejected(
            fn () => $this->stockService->recordCorrection($this->admin, 2, '7', 'Weekly count', '12'),
            ['counted' => StockRules::staleStockMessage(7)]
        );
        $this->assertLedgerMatchesBalance();
    }

    public function testMalformedShownStockIsTreatedAsStale(): void
    {
        $this->assertRejected(
            fn () => $this->stockService->recordCorrection($this->admin, 2, '10', 'Weekly count', 'x'),
            ['counted' => StockRules::staleStockMessage(12)]
        );
    }

    public function testStockAbove99999CanStillBeCorrected(): void
    {
        $this->stockService->recordDelivery($this->admin, 2, '99999');   // stock 12 + 99999 = 100011
        $this->assertSame(-12, $this->stockService->recordCorrection($this->admin, 2, '99999', 'Counted after delivery', '100011'));
        $this->assertSame(99999, $this->stock(2));
    }

    public function testStockOfAnInactiveMedicationCanStillBeCorrected(): void
    {
        $this->assertSame(5, $this->stockService->recordCorrection($this->admin, 14, '5', 'Found on the shelf', '0'));
        $this->assertSame(5, $this->stock(14));
    }

    public function testHistoryIsNewestFirstWithUserAndReasonOrOrderNumber(): void
    {
        $this->stockService->recordDelivery($this->admin, 1, '25');

        $history = $this->stockService->history($this->admin, 1);
        $this->assertSame(
            [
                [MovementType::Delivery, '+25', '', 'admin.01'],
                [MovementType::Shipment, '-30', 'Order #1001', 'pharm.01'],
                [MovementType::Delivery, '+200', '', 'admin.01'],
                [MovementType::Correction, '+290', 'Opening stock count', 'admin.01'],
            ],
            array_map(fn (StockMovement $m) => [$m->type, $m->signedQuantity(), $m->detail(), $m->username], $history)
        );
    }

    public function testOnlyAdministratorsRecordStock(): void
    {
        foreach ([
            fn () => $this->stockService->recordDelivery($this->pharm01, 2, '5'),
            fn () => $this->stockService->recordCorrection($this->user(4), 2, '10', 'Weekly count', '12'),
            fn () => $this->stockService->history($this->pharm01, 2),
        ] as $action) {
            try {
                $action();
                $this->fail('a non-administrator was allowed');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testUnknownMedicationIsALogicError(): void
    {
        $this->expectException(LogicException::class);
        $this->stockService->recordDelivery($this->admin, 999, '5');
    }
}
