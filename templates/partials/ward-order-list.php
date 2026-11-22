<?php
/**
 * M5: the nurse's "My ward's orders" list. Also returned on its own as the polled fragment (?fragment=1).
 * Each order link has a stable id so poll.js can restore keyboard focus after a refresh.
 * @var list<\PharmaFlow\Model\OrderSummary> $orders newest first
 * @var bool|null $filtered S6: a filter is applied, so an empty list means "no match"
 */
$filtered ??= false;
?>
<?php if ($orders === [] && $filtered): ?>
    <p class="ward-orders__empty">No orders match.</p>
<?php elseif ($orders === []): ?>
    <p class="ward-orders__empty">No orders in the last 7 days.</p>
    <p><a class="link-standalone" href="<?= e(url('/ward/new-order.php')) ?>">New order</a></p>
<?php else: ?>
    <ol class="ward-orders" aria-label="My ward's orders">
        <?php foreach ($orders as $order): ?>
            <li class="ward-orders__item" data-order-id="<?= e($order->id) ?>">
                <div class="ward-orders__head">
                    <a class="ward-orders__link link-standalone" id="ward-order-<?= e($order->id) ?>"
                       href="<?= e(url('/ward/order.php?id=' . $order->id)) ?>">Order <?= e($order->number()) ?></a>
                    <?php if ($order->isUrgent): ?>
                        <span class="badge badge--urgent"><span aria-hidden="true">⚠</span> Urgent</span>
                    <?php endif; ?>
                    <span class="badge badge--<?= e($order->status->value) ?>"><?= e($order->status->label()) ?></span>
                </div>
                <p class="ward-orders__meta">
                    Ordered <?= time_tag($order->createdAt, inSentence: true) ?> · <?= e($order->itemCountLabel()) ?>
                </p>
            </li>
        <?php endforeach; ?>
    </ol>
<?php endif; ?>
