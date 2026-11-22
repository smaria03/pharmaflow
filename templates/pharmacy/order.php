<?php
/**
 * Screen 7: Order detail (pharmacy). Open orders: Start preparing (S2), Confirm shipment (M3, M4),
 * Close order (M4). Finished orders are read-only. Only the status banner polls (M3, NF1).
 * @var \PharmaFlow\Model\Order $order
 * @var array<int, string> $toSend
 * @var string $reason
 * @var array<string, string> $errors
 * @var string|null $changedMessage the stale-order message (SPEC section 6)
 * @var string $bannerHtml already-escaped HTML from partials/order-banner.php
 * @var string $bannerVersion
 * @var string $pollUrl
 */
?>
<?= partial('back-link', ['path' => '/pharmacy/queue.php', 'label' => 'Back to the queue']) ?>
<h1>Order <?= e($order->number()) ?></h1>

<?php if ($changedMessage !== null): ?>
    <div class="flash flash--error" role="alert"><?= e($changedMessage) ?></div>
<?php else: ?>
    <?php
    $fields = ['reason' => ['close-reason', 'Reason for closing']];
    foreach ($order->items as $item) {
        $fields["to_send.{$item->id}"] = ["to-send-{$item->id}", "To send for {$item->displayName()}"];
        $fields['to_send'] ??= ["to-send-{$item->id}", 'To send'];
    }
    ?>
    <?= partial('error-summary', ['errors' => $errors, 'fields' => $fields]) ?>
<?php endif; ?>

<div id="order-banner" aria-live="polite" data-poll data-version="<?= e($bannerVersion) ?>"
     data-poll-url="<?= e($pollUrl) ?>" data-poll-login="<?= e(url('/login.php')) ?>"><?= $bannerHtml ?></div>

<section class="card">
    <?php if ($order->status->isFinal()): ?>
        <p class="note note--info">This order is <?= e($order->status->label()) ?>. It can no longer be changed.</p>
    <?php endif; ?>
    <dl class="details">
        <dt>Status</dt>
        <dd><span class="badge badge--<?= e($order->status->value) ?>"><?= e($order->status->label()) ?></span></dd>
        <dt>Ward</dt>
        <dd><?= e($order->wardName) ?></dd>
        <dt>Received</dt>
        <dd><?= time_tag($order->createdAt) ?></dd>
        <?php if ($order->isUrgent): ?>
            <dt>Priority</dt>
            <dd>
                <span class="badge badge--urgent"><span aria-hidden="true">⚠</span> Urgent</span>
                <span class="urgent-reason"><?= e($order->urgentReason) ?></span>
            </dd>
        <?php endif; ?>
    </dl>

    <?php foreach (['start_preparing' => 'Start preparing', 'stop_preparing' => 'Stop preparing'] as $action => $label): ?>
        <?php if ($action === 'start_preparing' ? $order->status->canStartPreparing() : $order->status->canStopPreparing()): ?>
            <form method="post" class="order-actions" action="<?= e(url('/pharmacy/order.php?id=' . $order->id)) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= e($action) ?>">
                <input type="hidden" name="version" value="<?= e($order->version()) ?>">
                <button type="submit" class="button button--secondary"><?= e($label) ?></button>
            </form>
        <?php endif; ?>
    <?php endforeach; ?>

    <h2>Items</h2>
    <?php if ($order->status->isOpen()): ?>
        <?php /* S2 is a gate: before Start preparing the table shows, but the inputs and Confirm are disabled */ ?>
        <?= partial('shipment-form', ['order' => $order, 'toSend' => $toSend, 'errors' => $errors]) ?>
    <?php else: ?>
        <?= partial('order-items', ['order' => $order, 'sentHeading' => 'Already sent']) ?>
    <?php endif; ?>

    <?php if ($order->status->canClose()): ?>
        <?= partial('close-order-form', ['order' => $order, 'reason' => $reason, 'error' => $errors['reason'] ?? null]) ?>
    <?php endif; ?>
</section>

<section class="card">
    <?= partial('order-timeline', ['events' => $order->events]) ?>
</section>

<script src="<?= e(url('/assets/js/poll.js')) ?>" defer></script>
