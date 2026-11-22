<?php
/**
 * Screen 5: Order detail (ward). The detail refreshes itself every 4 s (poll.js, NF1, M5).
 * @var \PharmaFlow\Model\Order $order
 * @var string $detailHtml already-escaped HTML from partials/ward-order-detail.php
 * @var string $version    fragment_version($detailHtml)
 */
?>
<?= partial('back-link', ['path' => '/ward/orders.php', 'label' => "Back to my ward's orders"]) ?>
<h1>Order <?= e($order->number()) ?></h1>

<div id="ward-order" data-poll data-version="<?= e($version) ?>"
     data-poll-login="<?= e(url('/login.php')) ?>"><?= $detailHtml ?></div>


<script src="<?= e(url('/assets/js/poll.js')) ?>" defer></script>
