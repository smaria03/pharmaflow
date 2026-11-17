<?php
/**
 * Screen 7: Order detail (pharmacy). Minimal read-only view for M2; M3 adds the shipment form.
 * @var \PharmaFlow\Model\Order $order
 */
?>
<h1>Order <?= e($order->number()) ?></h1>
<section class="card">
    <dl class="details">
        <dt>Status</dt>
        <dd><span class="badge badge--<?= e($order->status->value) ?>"><?= e($order->status->label()) ?></span></dd>
        <dt>Ward</dt>
        <dd><?= e($order->wardName) ?></dd>
        <dt>Received</dt>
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
    <div class="table-wrap">
        <table>
            <thead><tr><th scope="col">Medication</th><th scope="col">Ordered</th></tr></thead>
            <tbody>
            <?php foreach ($order->items as $item): ?>
                <tr><td><?= e($item->displayName()) ?></td><td><?= e($item->qtyOrdered) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p><a href="<?= e(url('/pharmacy/queue.php')) ?>">Back to the queue</a></p>
</section>
