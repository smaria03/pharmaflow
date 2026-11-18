<?php
/**
 * Read-only items with ordered / sent / pending (M4, M5). On a closed order the unsent quantity
 * is "Not supplied" instead of "Pending" (it will never be sent).
 * @var \PharmaFlow\Model\Order $order
 * @var string $sentHeading "Sent" (ward) or "Already sent" (pharmacy)
 */
use PharmaFlow\Model\OrderStatus;

$pendingHeading = $order->status === OrderStatus::Closed ? 'Not supplied' : 'Pending';
?>
<div class="table-wrap">
    <table>
        <thead>
        <tr>
            <th scope="col">Medication</th>
            <th scope="col">Ordered</th>
            <th scope="col"><?= e($sentHeading) ?></th>
            <th scope="col"><?= e($pendingHeading) ?></th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($order->items as $item): ?>
            <tr>
                <td><?= e($item->displayName()) ?></td>
                <td><?= e($item->qtyOrdered) ?></td>
                <td><?= e($item->qtySent) ?></td>
                <td><?= e($item->qtyPending) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
