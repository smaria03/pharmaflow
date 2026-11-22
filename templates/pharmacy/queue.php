<?php
/**
 * Screen 6: Pharmacy queue (M2). The list refreshes itself every 4 s (poll.js, NF1);
 * the "Go to order #" form is outside the polled area so typing is never interrupted.
 * @var string $listHtml already-escaped HTML from partials/queue-list.php
 * @var string $version  fragment_version($listHtml)
 */
?>
<h1>Queue</h1>

<?= partial('goto-order') ?>

<section class="card">
    <div id="queue" data-poll data-version="<?= e($version) ?>"
         data-poll-login="<?= e(url('/login.php')) ?>"><?= $listHtml ?></div>
</section>

<script src="<?= e(url('/assets/js/poll.js')) ?>" defer></script>
