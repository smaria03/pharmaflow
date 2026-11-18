<?php
/**
 * Screen 4: My ward's orders (M5). The list refreshes itself every 4 s (poll.js, NF1);
 * the "New order" link is outside the polled area.
 * @var string $listHtml already-escaped HTML from partials/ward-order-list.php
 * @var string $version  fragment_version($listHtml)
 */
?>
<h1>My ward's orders</h1>

<p><a class="button" href="<?= e(url('/ward/new-order.php')) ?>">New order</a></p>

<section class="card">
    <div id="ward-orders" data-poll data-version="<?= e($version) ?>"
         data-poll-login="<?= e(url('/login.php')) ?>"><?= $listHtml ?></div>
</section>

<script src="<?= e(url('/assets/js/poll.js')) ?>" defer></script>
