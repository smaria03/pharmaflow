<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit;

use PharmaFlow\Model\OrderStatus;
use PharmaFlow\Tests\Unit\Model\OrderTest;
use PHPUnit\Framework\TestCase;

/**
 * UX review #5 (pharmacy: which items the shelf can't cover) and #11 (ward: what happens to pending items).
 * Item names in OrderTest::item() are all "Paracetamol 500 mg tablet".
 */
final class OrderNotesTemplateTest extends TestCase
{
    private function shipmentForm(array $items, OrderStatus $status = OrderStatus::Submitted): string
    {
        $order = OrderTest::order($items, status: $status);
        return partial('shipment-form', ['order' => $order, 'toSend' => [], 'errors' => []]);
    }

    public function testShortItemIsMarkedInItsRowAndExplainedAboveConfirm(): void
    {
        $html = $this->shipmentForm([OrderTest::item(1, 40, 0, 460), OrderTest::item(2, 20, 0, 12)]);
        $this->assertSame(1, substr_count($html, 'shipment__row--short'));
        $this->assertStringContainsString('8 short', $html);
        $this->assertStringContainsString('Only 12 in stock for Paracetamol 500 mg tablet: 8 stay pending.', $html);
        $this->assertStringContainsString('If you confirm, the order will be Partially sent.', $html);
    }

    public function testNoNoteWhenStockCoversEverything(): void
    {
        $html = $this->shipmentForm([OrderTest::item(1, 40, 0, 460)]);
        $this->assertStringNotContainsString('shipment__row--short', $html);
        $this->assertStringNotContainsString('stay pending', $html);
    }

    public function testNothingInStockSaysSoInsteadOfPartiallySent(): void
    {
        $html = $this->shipmentForm([OrderTest::item(1, 30, 20, 0)], OrderStatus::PartiallySent);
        $this->assertStringContainsString('None in stock for Paracetamol 500 mg tablet: 10 stay pending.', $html);
        $this->assertStringContainsString('Nothing can be sent now.', $html);
        $this->assertStringNotContainsString('will be Partially sent', $html);
    }

    public function testWardSeesWhatIsStillPendingAndWhatHappensNext(): void
    {
        $order = OrderTest::order([OrderTest::item(1, 30, 20), OrderTest::item(2, 10, 10)]);
        $html = partial('ward-order-detail', ['order' => $order]);
        $this->assertStringContainsString('Still pending: 10 Paracetamol 500 mg tablet.', $html);
        $this->assertStringContainsString('They stay in the pharmacy queue and are sent when stock arrives.', $html);
        $this->assertSame(1, substr_count($html, 'order-items__pending'));   // only the non-zero cell
    }

    public function testNoPendingNoteBeforeAnyShipmentOrOnceClosed(): void
    {
        $submitted = OrderTest::order([OrderTest::item(1, 30, 0)], status: OrderStatus::Submitted);
        $this->assertStringNotContainsString('Still pending:', partial('ward-order-detail', ['order' => $submitted]));

        $closed = OrderTest::order([OrderTest::item(1, 30, 20)], status: OrderStatus::Closed);
        $html = partial('ward-order-detail', ['order' => $closed]);
        $this->assertStringNotContainsString('Still pending:', $html);
        $this->assertStringNotContainsString('order-items__pending', $html);
    }
}
