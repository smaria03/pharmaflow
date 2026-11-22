<?php
/**
 * M3/M4: "Confirm shipment" on an open order. Per item: ordered, already sent, pending, in stock and
 * an editable "To send" (default min(pending, in stock)). The server re-checks every value.
 * @var \PharmaFlow\Model\Order $order
 * @var array<int, string> $toSend order item id => quantity as typed (after a validation error)
 * @var array<string, string> $errors to_send.{item id}, to_send
 * Items the shelf can't cover are marked in their row and listed above the button (UX review #5).
 */
$formError = $errors['to_send'] ?? null;
$canShip = $order->status->canShip();   // S2: a gate; otherwise shown disabled with "Start preparing first"
$disabled = $canShip ? '' : 'disabled';
$shortItems = $order->shortItems();
$canSendSomething = array_filter($order->items, static fn ($item): bool => $item->maxToSend() > 0) !== [];
?>
<form method="post" class="shipment" action="<?= e(url('/pharmacy/order.php?id=' . $order->id)) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="confirm">
    <input type="hidden" name="version" value="<?= e($order->version()) ?>">
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th scope="col">Medication</th>
                <th scope="col">Ordered</th>
                <th scope="col">Already sent</th>
                <th scope="col">Pending</th>
                <th scope="col">In stock</th>
                <th scope="col">To send</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($order->items as $item): ?>
                <?php
                $error = $errors["to_send.{$item->id}"] ?? null;
                $inputId = "to-send-{$item->id}";
                ?>
                <tr<?= $item->shortBy() > 0 ? ' class="shipment__row--short"' : '' ?>>
                    <td><?= e($item->displayName()) ?></td>
                    <td><?= e($item->qtyOrdered) ?></td>
                    <td><?= e($item->qtySent) ?></td>
                    <td><?= e($item->qtyPending) ?></td>
                    <td>
                        <?= e($item->inStock) ?>
                        <?php if ($item->shortBy() > 0): ?>
                            <span class="shipment__short"><?= e($item->shortBy()) ?> short</span>
                        <?php endif; ?>
                    </td>
                    <td class="shipment__qty">
                        <input type="number" id="<?= e($inputId) ?>" name="to_send[<?= e($item->id) ?>]"
                               value="<?= e($toSend[$item->id] ?? (string) $item->maxToSend()) ?>"
                               min="0" max="<?= e($item->maxToSend()) ?>" step="1" inputmode="numeric" <?= $disabled ?>
                               aria-label="To send for <?= e($item->displayName()) ?>"
                               <?= $error !== null ? 'aria-invalid="true" aria-describedby="' . e("$inputId-error") . '"' : '' ?>>
                        <?php if ($error !== null): ?>
                            <span class="field__error" id="<?= e("$inputId-error") ?>"><?= e($error) ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($formError !== null): ?>
        <p class="field__error" id="to_send-error"><?= e($formError) ?></p>
    <?php endif; ?>
    <?php if ($shortItems !== []): ?>
        <div class="note note--partial shipment__shortage">
            <?php foreach ($shortItems as $item): ?>
                <p><?= e(($item->inStock > 0 ? "Only {$item->inStock} in stock" : 'None in stock')
                    . " for {$item->displayName()}: {$item->shortBy()} stay pending.") ?></p>
            <?php endforeach; ?>
            <p><?= $canSendSomething ? 'If you confirm, the order will be Partially sent.' : 'Nothing can be sent now.' ?></p>
        </div>
    <?php endif; ?>
    <div class="shipment__submit">
        <button type="submit" class="button" <?= $canShip ? '' : 'disabled aria-describedby="ship-hint"' ?>>Confirm shipment</button>
        <?php if (!$canShip): ?>
            <p class="shipment__hint" id="ship-hint">Start preparing first</p>
        <?php endif; ?>
    </div>
</form>
