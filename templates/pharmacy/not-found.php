<?php
/**
 * Screen 7 when the number matches no order (M2, HTTP 404): the way back and another try (UX review #15).
 * @var string $heading "Order #N not found" or "Order not found"
 * @var string $value the number as typed, '' when it wasn't a number
 */
?>
<?= partial('back-link', ['path' => '/pharmacy/queue.php', 'label' => 'Back to the queue']) ?>
<h1><?= e($heading) ?></h1>
<p>Check the number and try again.</p>
<?= partial('goto-order', ['value' => $value]) ?>
