<?php
/**
 * Screen 5: Order detail (ward). Sent/pending per item, "N still pending", "Sent at HH:MM",
 * "Closed – not fully supplied" with the reason in the timeline (M3, M4). M5 adds polling.
 * @var \PharmaFlow\Model\Order $order
 */
use PharmaFlow\Model\OrderStatus;

$finishedAt = match ($order->status) {
    OrderStatus::Sent   => 'Sent at ',
    OrderStatus::Closed => 'Closed at ',
    default             => null,
};
?>
<h1>Order <?= e($order->number()) ?></h1>
<section class="card">
    <dl class="details">
        <dt>Status</dt>
        <dd>
            <span class="badge badge--<?= e($order->status->value) ?>"><?= e($order->status->label()) ?></span>
            <?php if ($finishedAt !== null): ?>
                <span class="status-time"><?= e($finishedAt . format_time($order->updatedAt)) ?></span>
            <?php endif; ?>
        </dd>
        <?php if ($order->status->isOpen() && $order->hasShipments() && $order->pendingNote() !== null): ?>
            <dt>Pending</dt>
            <dd><?= e($order->pendingNote()) ?></dd>
        <?php endif; ?>
        <dt>Ward</dt>
        <dd><?= e($order->wardName) ?></dd>
        <dt>Ordered at</dt>
        <dd><?= e(format_time($order->createdAt)) ?></dd>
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
</section>

<section class="card">
    <?= partial('order-timeline', ['events' => $order->events]) ?>
    <p><a href="<?= e(url('/ward/orders.php')) ?>">Back to my ward's orders</a></p>
</section>
