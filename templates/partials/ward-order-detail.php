<?php
/**
 * M5: order detail as the ward sees it. Sent/pending per item, "N still pending", "Sent today at 15:00" (#33),
 * "Closed – not fully supplied" with the reason in the timeline (M3, M4). Also returned on its own
 * as the polled fragment (?fragment=1); there are no forms in it, so replacing it loses nothing.
 * @var \PharmaFlow\Model\Order $order
 */
use PharmaFlow\Model\OrderStatus;

$finishedAt = match ($order->status) {
    OrderStatus::Sent   => 'Sent ',     // + "today at 15:00" (#33)
    OrderStatus::Closed => 'Closed ',
    default             => null,
};
?>
<section class="card">
    <dl class="details">
        <dt>Status</dt>
        <dd>
            <span class="badge badge--<?= e($order->status->value) ?>"><?= e($order->status->label()) ?></span>
            <?php if ($finishedAt !== null): ?>
                <span class="status-time"><?= e($finishedAt) ?><?= time_tag($order->updatedAt, inSentence: true) ?></span>
            <?php endif; ?>
        </dd>
        <?php if ($order->status->isOpen() && $order->hasShipments() && $order->pendingNote() !== null): ?>
            <dt>Pending</dt>
            <dd><?= e($order->pendingNote()) ?></dd>
        <?php endif; ?>
        <dt>Ward</dt>
        <dd><?= e($order->wardName) ?></dd>
        <dt>Ordered at</dt>
        <dd><?= time_tag($order->createdAt) ?></dd>
        <?php if ($order->isUrgent): ?>
            <dt>Priority</dt>
            <dd>
                <span class="badge badge--urgent"><span aria-hidden="true">⚠</span> Urgent</span>
                <span class="urgent-reason"><?= e($order->urgentReason) ?></span>
            </dd>
        <?php endif; ?>
    </dl>

    <h2>Items</h2>
    <?= partial('order-items', ['order' => $order, 'sentHeading' => 'Sent']) ?>
    <?php if ($order->status->isOpen() && $order->hasShipments() && $order->pendingItems() !== []): ?>
        <?php
        $pendingList = implode(', ', array_map(
            static fn ($item): string => "{$item->qtyPending} {$item->displayName()}",
            $order->pendingItems(),
        ));
        ?>
        <div class="note note--partial">
            <p>Still pending: <?= e($pendingList) ?>.
                They stay in the pharmacy queue and are sent when stock arrives.</p>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <?= partial('order-timeline', ['events' => $order->events]) ?>
</section>
