<?php
/**
 * M3: status banner on the pharmacy order detail, also returned alone as the polled fragment.
 * Empty while the order is unchanged; poll.js swaps it in when the version moved on, so the
 * shipment form (and what the pharmacist typed) is never touched.
 * @var \PharmaFlow\Model\Order $order
 * @var bool $changed whether the order's version differs from the one the page was built from
 */
?>
<?php if ($changed): ?>
    <p class="flash flash--info order-banner">
        This order was updated –
        <a href="<?= e(url('/pharmacy/order.php?id=' . $order->id)) ?>">Reload</a>
    </p>
<?php endif; ?>
