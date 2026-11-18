<?php
/**
 * M4: "Close order" on an open order. The disclosure is the confirmation step: the pharmacist opens
 * it, enters a reason (5–200 characters) and confirms. Open again after a reason error.
 * @var \PharmaFlow\Model\Order $order
 * @var string $reason as typed
 * @var string|null $error
 */
?>
<details class="close-order"<?= $error !== null ? ' open' : '' ?>>
    <summary class="close-order__summary">Close order</summary>
    <form method="post" action="<?= e(url('/pharmacy/order.php?id=' . $order->id)) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="close">
        <input type="hidden" name="version" value="<?= e($order->version()) ?>">
        <p>The order leaves the queue. Pending quantities are not supplied, and stock does not change.</p>
        <div class="field">
            <label for="close-reason">Reason for closing</label>
            <span class="field__hint" id="close-reason-hint">5 to 200 characters</span>
            <textarea id="close-reason" name="reason" rows="3" maxlength="200" required
                      aria-describedby="close-reason-hint<?= $error !== null ? ' close-reason-error' : '' ?>"
                      <?= $error !== null ? 'aria-invalid="true"' : '' ?>><?= e($reason) ?></textarea>
            <?php if ($error !== null): ?>
                <span class="field__error" id="close-reason-error"><?= e($error) ?></span>
            <?php endif; ?>
        </div>
        <button type="submit" class="button button--secondary">Confirm close order</button>
    </form>
</details>
