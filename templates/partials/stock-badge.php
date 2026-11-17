<?php
/**
 * Stock status label (SPEC section 5): always text, never colour alone.
 * @var \PharmaFlow\Model\StockStatus $status
 */
?>
<span class="badge badge--<?= e($status->value) ?>"><?= e($status->label()) ?></span>
