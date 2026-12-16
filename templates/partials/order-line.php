<?php
/**
 * One line of "Your order" on the new order form (M1). order-form.js builds new lines from
 * the <template> in templates/ward/new-order.php, which mirrors this markup.
 * @var int $id medication id
 * @var \PharmaFlow\Model\Medication|null $medication null when the id is unknown
 * @var string $quantity as typed
 * @var string|null $error
 * @var \PharmaFlow\Model\WardPumps|null $pumps F1: shown when the medication needs an infusion pump
 */
use PharmaFlow\Service\OrderRules;

$name = $medication?->displayName() ?? "Unknown medication $id";
$warning = $medication !== null && OrderRules::quantityError($quantity) === null
    ? OrderRules::stockWarning((int) $quantity, $medication->currentStock)
    : null;
$equipment = $medication?->requiresEquipment !== null ? ($pumps ?? null) : null;
$describedBy = trim(($error !== null ? "item-$id-error " : '') . "item-$id-warning"
    . ($equipment !== null ? " item-$id-equipment" : ''));
?>
<li class="order-line" data-medication-id="<?= e($id) ?>" data-stock="<?= e($medication?->currentStock ?? 0) ?>">
    <div class="order-line__info">
        <span class="order-line__name"><?= e($name) ?></span>
        <?php if ($medication !== null && $medication->isActive): ?>
            <?= partial('stock-badge', ['status' => $medication->stockStatus()]) ?>
            <span class="muted"><?= e($medication->currentStock) ?> in pharmacy stock</span>
        <?php endif; ?>
    </div>
    <div class="order-line__qty">
        <label for="item-<?= e($id) ?>">Quantity</label>
        <input type="number" id="item-<?= e($id) ?>" name="items[<?= e($id) ?>]" value="<?= e($quantity) ?>"
               min="1" max="9999" step="1" inputmode="numeric" aria-describedby="<?= e($describedBy) ?>"
               <?= $error !== null ? 'aria-invalid="true"' : '' ?>>
        <button type="button" class="button button--secondary order-line__remove"
                aria-label="Remove <?= e($name) ?>">Remove</button>
    </div>
    <?php if ($error !== null): ?>
        <span class="field__error" id="item-<?= e($id) ?>-error"><?= e($error) ?></span>
    <?php endif; ?>
    <p class="order-line__warning" id="item-<?= e($id) ?>-warning" <?= $warning === null ? 'hidden' : '' ?>>
        <?= e($warning ?? '') ?>
    </p>
    <?php if ($equipment !== null): ?>
        <p class="equipment-status equipment-status--<?= e($equipment->state->value) ?>"
           id="item-<?= e($id) ?>-equipment"><?= e($equipment->message()) ?></p>
    <?php else: ?>
        <p class="equipment-status" hidden></p>
    <?php endif; ?>
</li>
