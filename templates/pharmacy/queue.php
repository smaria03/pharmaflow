<?php
/**
 * Screen 6: Pharmacy queue (M2). The list refreshes itself every 4 s (poll.js, NF1);
 * the "Go to order #" form is outside the polled area so typing is never interrupted.
 * @var string $listHtml already-escaped HTML from partials/queue-list.php
 * @var string $version  fragment_version($listHtml)
 */
?>
<h1>Queue</h1>

<form class="goto card" method="get" action="<?= e(url('/pharmacy/order.php')) ?>">
    <label for="goto-id">Go to order #</label>
    <div class="goto__row">
        <input id="goto-id" name="id" type="text" inputmode="numeric" pattern="[0-9]*"
               autocomplete="off" required maxlength="10">
        <button type="submit" class="button">Open</button>
    </div>
</form>

<section class="card">
    <div id="queue" data-poll data-version="<?= e($version) ?>"
         data-poll-login="<?= e(url('/login.php')) ?>"><?= $listHtml ?></div>
</section>

<script src="<?= e(url('/assets/js/poll.js')) ?>" defer></script>
