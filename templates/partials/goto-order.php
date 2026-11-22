<?php
/**
 * "Go to order #" (M2): opens any order by number. On the queue, and on "Order #N not found" so the
 * pharmacist can try again at once (UX review #15).
 * @var string|null $value number to show in the field (the one that wasn't found)
 */
$value ??= '';
?>
<form class="goto card" method="get" action="<?= e(url('/pharmacy/order.php')) ?>">
    <label for="goto-id">Go to order #</label>
    <div class="goto__row">
        <input id="goto-id" name="id" type="text" inputmode="numeric" pattern="[0-9]*"
               autocomplete="off" required maxlength="10" value="<?= e($value) ?>">
        <button type="submit" class="button">Open</button>
    </div>
</form>
