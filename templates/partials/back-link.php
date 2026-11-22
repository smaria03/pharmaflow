<?php
/**
 * "← Back to …" above the h1 of a detail screen, the same place on every screen (UX review #9).
 * The arrow is drawn by CSS and hidden from screen readers.
 * @var string $path app path, e.g. /pharmacy/queue.php
 * @var string $label e.g. "Back to the queue"
 */
?>
<p class="back-link"><a class="link-standalone" href="<?= e(url($path)) ?>"><?= e($label) ?></a></p>
