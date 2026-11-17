<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use LogicException;
use PharmaFlow\AccessDeniedException;
use PharmaFlow\Model\OrderStatus;
use PharmaFlow\Model\User;
use PharmaFlow\Repository\UserRepository;
use PharmaFlow\Service\OrderService;
use PharmaFlow\ValidationException;

/** M1 (create an order from the catalog) and S1 (urgent with a reason). */
final class OrderServiceTest extends DatabaseTestCase
{
    private OrderService $orders;
    private User $nurse;      // nurse.im01, Internal Medicine (ward 1)

    protected function setUp(): void
    {
        $this->orders = new OrderService();
        $this->nurse = $this->user(4);
    }

    private function user(int $id): User
    {
        $user = (new UserRepository(self::$pdo))->findById($id);
        $this->assertNotNull($user);
        return $user;
    }

    /** @return array{orders: int, items: int, events: int} */
    private function counts(): array
    {
        $count = fn (string $table): int => (int) self::$pdo->query("SELECT count(*) FROM $table")->fetchColumn();
        return ['orders' => $count('orders'), 'items' => $count('order_items'), 'events' => $count('order_events')];
    }

    /** @param array<int, string> $quantities */
    private function assertRejected(array $quantities, bool $urgent, string $reason, array $expectedErrors): void
    {
        $before = $this->counts();
        try {
            $this->orders->submit($this->nurse, $quantities, $urgent, $reason);
            $this->fail('submit should have been rejected');
        } catch (ValidationException $e) {
            $this->assertSame($expectedErrors, $e->errors());
        }
        $this->assertSame($before, $this->counts(), 'nothing is saved');
    }

    public function testSubmitCreatesASubmittedOrderForTheNursesWard(): void
    {
        $id = $this->orders->submit($this->nurse, [1 => '30', 7 => '20'], false, 'ignored when not urgent');

        $this->assertGreaterThanOrEqual(1007, $id);
        $order = $this->orders->findForWard($this->nurse, $id);
        $this->assertNotNull($order);
        $this->assertSame(OrderStatus::Submitted, $order->status);
        $this->assertSame(1, $order->wardId);
        $this->assertSame(4, $order->createdBy);
        $this->assertFalse($order->isUrgent);
        $this->assertNull($order->urgentReason);
        $this->assertSame('#' . $id, $order->number());
        $this->assertSame(
            [[1, 30], [7, 20]],
            array_map(fn ($item) => [$item->medicationId, $item->qtyOrdered], $order->items)
        );

        $stmt = self::$pdo->prepare('SELECT status, user_id FROM order_events WHERE order_id = :id');
        $stmt->execute(['id' => $id]);
        $this->assertSame([['status' => 'submitted', 'user_id' => 4]], $stmt->fetchAll());
    }

    public function testUrgentOrderStoresTheTrimmedReason(): void
    {
        $id = $this->orders->submit($this->nurse, [2 => '5'], true, '  Sepsis protocol started  ');

        $order = $this->orders->findForWard($this->nurse, $id);
        $this->assertTrue($order?->isUrgent);
        $this->assertSame('Sepsis protocol started', $order?->urgentReason);
    }

    public function testUrgentReasonMustBeFiveTo200Characters(): void
    {
        $error = ['urgent_reason' => 'Enter a reason of 5 to 200 characters'];
        $this->assertRejected([1 => '10'], true, 'abcd', $error);
        $this->assertRejected([1 => '10'], true, str_repeat('a', 201), $error);
    }

    public function testAnOrderNeedsAtLeastOneItem(): void
    {
        $this->assertRejected([], false, '', ['items' => 'Add at least one medication']);
    }

    public function testTamperedKeysAloneCountAsAnEmptyOrder(): void
    {
        // Keys that are not valid medication ids (text, negative, beyond PostgreSQL's integer range)
        // are ignored, so an order made only of them has no items.
        $this->assertRejected(['abc' => '5', '-1' => '2', '99999999999' => '1'], false, '', [
            'items' => 'Add at least one medication',
        ]);
    }

    public function testBadQuantityIsReportedOnItsLine(): void
    {
        $this->assertRejected([1 => '10', 4 => '1.5'], false, '', [
            'item.4' => 'Enter a whole number from 1 to 9999',
        ]);
    }

    public function testInactiveOrUnknownMedicationIsRejectedOnItsLine(): void
    {
        $this->assertRejected([1 => '10', 14 => '5', 999 => '1'], false, '', [
            'item.14'  => 'No longer available to order',
            'item.999' => 'No longer available to order',
        ]);
    }

    public function testOrderingMoreThanTheShelfStockIsAllowedAndStockIsUnchanged(): void
    {
        $stock = fn (): int => (int) self::$pdo->query('SELECT current_stock FROM medications WHERE id = 3')->fetchColumn();
        $this->assertSame(0, $stock());

        $id = $this->orders->submit($this->nurse, [3 => '5'], false, '');

        $this->assertNotNull($this->orders->findForWard($this->nurse, $id));
        $this->assertSame(0, $stock());
    }

    public function testOnlyNursesCanSubmit(): void
    {
        $this->expectException(LogicException::class);
        $this->orders->submit($this->user(2), [1 => '10'], false, '');
    }

    public function testNurseSeesOnlyOwnWardsOrders(): void
    {
        $this->assertSame(1006, $this->orders->findForWard($this->nurse, 1006)?->id);
        $this->assertNull($this->orders->findForWard($this->nurse, 99999));

        $this->expectException(AccessDeniedException::class);
        $this->orders->findForWard($this->nurse, 1004);   // Surgery
    }

    public function testCatalogListsOnlyActiveMedications(): void
    {
        $ids = array_map(fn ($m) => $m->id, $this->orders->catalog());
        $this->assertContains(1, $ids);
        $this->assertNotContains(14, $ids);   // Ranitidine, inactive
    }
}
