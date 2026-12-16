<?php
/**
 * Screen 3: New order (M1, S1). Search + catalog with "Add", then "Your order" with editable quantities.
 * @var list<\PharmaFlow\Model\Medication> $catalog active medications (+ inactive ones already on a line)
 * @var array<int, string> $quantities valid medication id => quantity as typed
 * @var bool $isUrgent
 * @var string $urgentReason
 * @var array<string, string> $errors
 * @var \PharmaFlow\Model\WardPumps $pumps F1: shown on lines of medications that need an infusion pump
 */
use PharmaFlow\Model\Page;

$byId = [];
foreach ($catalog as $medication) {
    $byId[$medication->id] = $medication;
}
?>
<h1>New order</h1>
<?php
$fields = ['items' => ['order-heading', 'Your order'], 'urgent_reason' => ['urgent_reason', 'Reason for urgency']];
foreach ($quantities as $id => $quantity) {
    $fields["item.$id"] = ["item-$id", isset($byId[$id]) ? $byId[$id]->displayName() : "Medication $id"];
}
?>
<?= partial('error-summary', ['errors' => $errors, 'fields' => $fields]) ?>

<form id="new-order" method="post" action="<?= e(url('/ward/new-order.php')) ?>" novalidate
      data-equipment-message="<?= e($pumps->message()) ?>" data-equipment-state="<?= e($pumps->state->value) ?>">
    <?= csrf_field() ?>
    <div class="order-form">
        <section class="card" aria-labelledby="catalog-heading">
            <h2 id="catalog-heading">Catalog</h2>
            <div class="field">
                <label for="search">Search medications</label>
                <input type="search" id="search" autocomplete="off" aria-controls="catalog-list">
            </div>
            <p class="list-summary" id="catalog-summary" role="status" aria-live="polite" hidden></p>
            <ul class="catalog" id="catalog-list" data-page-size="<?= e(Page::SIZE) ?>">
                <?php foreach ($catalog as $medication): ?>
                    <?php if (!$medication->isActive) { continue; } ?>
                    <?php $name = $medication->displayName(); ?>
                    <li class="catalog__item" data-search="<?= e(mb_strtolower($medication->name)) ?>"
                        data-id="<?= e($medication->id) ?>" data-name="<?= e($name) ?>"
                        data-stock="<?= e($medication->currentStock) ?>"
                        <?= $medication->requiresEquipment !== null ? 'data-equipment="1"' : '' ?>>
                        <div class="catalog__info">
                            <span class="catalog__name"><?= e($name) ?></span>
                            <span class="catalog__stock">
                                <?= partial('stock-badge', ['status' => $medication->stockStatus()]) ?>
                                <span class="muted"><?= e($medication->currentStock) ?> in pharmacy stock</span>
                            </span>
                            <?php if ($medication->requiresEquipment !== null): ?>
                                <span class="catalog__equipment">Needs an infusion pump</span>
                            <?php endif; ?>
                            <span class="catalog__in-order" hidden></span>
                        </div>
                        <div class="catalog__add">
                            <input type="number" value="1" min="1" max="9999" step="1" inputmode="numeric"
                                   aria-label="Quantity for <?= e($name) ?>">
                            <button type="button" class="button button--secondary catalog__add-button"
                                    aria-label="Add <?= e($name) ?>">Add</button>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="muted" id="catalog-empty" hidden>No medications match your search.</p>
            <?php /* S7: pages of the catalog, shown by order-form.js; without JavaScript the whole list shows */ ?>
            <nav class="pagination catalog-pager" aria-label="Catalog pages" hidden>
                <button type="button" class="pagination__button" data-step="-1" aria-controls="catalog-list">← Previous</button>
                <span class="pagination__position" id="catalog-position"></span>
                <button type="button" class="pagination__button" data-step="1" aria-controls="catalog-list">Next →</button>
            </nav>
            <p id="order-status" class="visually-hidden" role="status" aria-live="polite"></p>
            <a class="order-jump" id="order-jump" href="#order-heading" hidden><span id="order-jump-text">Your
                    order (0)</span><span aria-hidden="true">&nbsp;↓</span></a>
        </section>

        <section class="card" aria-labelledby="order-heading">
            <h2 id="order-heading">Your order</h2>
            <?php if (isset($errors['items'])): ?>
                <p class="field__error" id="items-error"><?= e($errors['items']) ?></p>
            <?php endif; ?>
            <p class="muted" id="order-empty" <?= $quantities !== [] ? 'hidden' : '' ?>>No medications added yet.</p>
            <ul class="order-lines" id="order-lines">
                <?php foreach ($quantities as $id => $quantity): ?>
                    <?= partial('order-line', [
                        'id'         => $id,
                        'medication' => $byId[$id] ?? null,
                        'quantity'   => $quantity,
                        'error'      => $errors["item.$id"] ?? null,
                        'pumps'      => $pumps,
                    ]) ?>
                <?php endforeach; ?>
            </ul>

            <div class="field field--checkbox">
                <input type="checkbox" id="is_urgent" name="is_urgent" value="1" <?= $isUrgent ? 'checked' : '' ?>>
                <label for="is_urgent">Urgent</label>
            </div>
            <div class="field">
                <label for="urgent_reason">Reason for urgency</label>
                <span class="field__hint" id="urgent_reason-hint">Required when urgent, 5 to 200 characters.</span>
                <textarea id="urgent_reason" name="urgent_reason" rows="2" maxlength="200"
                          aria-describedby="urgent_reason-hint<?= isset($errors['urgent_reason']) ? ' urgent_reason-error' : '' ?>"
                          <?= isset($errors['urgent_reason']) ? 'aria-invalid="true"' : '' ?>><?= e($urgentReason) ?></textarea>
                <?php if (isset($errors['urgent_reason'])): ?>
                    <span class="field__error" id="urgent_reason-error"><?= e($errors['urgent_reason']) ?></span>
                <?php endif; ?>
            </div>

            <button type="submit" class="button" id="submit-order">Submit order</button>
        </section>
    </div>
</form>

<template id="order-line-template">
    <li class="order-line">
        <div class="order-line__info">
            <span class="order-line__name"></span>
            <span class="badge"></span>
            <span class="muted order-line__stock"></span>
        </div>
        <div class="order-line__qty">
            <label>Quantity</label>
            <input type="number" min="1" max="9999" step="1" inputmode="numeric">
            <button type="button" class="button button--secondary order-line__remove">Remove</button>
        </div>
        <p class="order-line__warning" hidden></p>
        <p class="equipment-status" hidden></p>
    </li>
</template>
<script src="<?= e(url('/assets/js/order-form.js')) ?>" defer></script>
