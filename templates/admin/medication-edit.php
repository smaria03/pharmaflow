<?php
/**
 * Screen 9: Add or edit a medication (M7). Stock is not edited here (M8: stock page).
 * @var \PharmaFlow\Model\Medication|null $medication null when adding
 * @var bool $isUsed name, strength and form are read-only (shown disabled, not posted)
 * @var array{name: string, strength: string, form: string, min_stock: string, is_active: bool} $values
 * @var array<string, string> $errors name, strength, form, min_stock
 * @var string|null $changedMessage another admin saved since the form was opened (ADR-014)
 * @var string $back the catalog as the admin left it (S4); Save returns there
 * @var string $list its query, carried by the form and the stock link
 */
use PharmaFlow\Model\MedicationForm;
use PharmaFlow\Service\MedicationRules;

$action = with_query('/admin/medication-edit.php', ['id' => $medication?->id, 'list' => $list]);
/** aria-describedby for a field: its hint (if any) and its error (if any). */
$describedBy = static function (string $field, ?string $hint) use ($errors): string {
    $ids = trim(($hint ?? '') . (isset($errors[$field]) ? " $field-error" : ''));
    return ($ids !== '' ? 'aria-describedby="' . e($ids) . '"' : '')
        . (isset($errors[$field]) ? ' aria-invalid="true"' : '');
};
$error = static fn (string $field): string => isset($errors[$field])
    ? '<span class="field__error" id="' . e("$field-error") . '">' . e($errors[$field]) . '</span>'
    : '';
$lockHint = $isUsed ? 'identity-locked' : null;
$disabled = $isUsed ? 'disabled' : '';
?>
<section class="card card--narrow">
    <h1><?= $medication === null ? 'Add medication' : 'Edit medication' ?></h1>
    <?php if ($changedMessage !== null): ?>
        <div class="flash flash--error" role="alert"><?= e($changedMessage) ?></div>
    <?php else: ?>
        <?= partial('error-summary', ['errors' => $errors, 'fields' => [
            'name' => ['name', 'Name'], 'strength' => ['strength', 'Strength'],
            'form' => ['form', 'Form'], 'min_stock' => ['min_stock', 'Minimum level'],
        ]]) ?>
    <?php endif; ?>

    <form method="post" action="<?= e($action) ?>" novalidate>
        <?= csrf_field() ?>
        <?php if ($medication !== null): ?>
            <input type="hidden" name="version" value="<?= e($medication->version()) ?>">
        <?php endif; ?>
        <?php if ($isUsed): ?>
            <p class="field__hint" id="identity-locked"><?= e(MedicationRules::LOCKED) ?></p>
        <?php endif; ?>

        <div class="field">
            <label for="name">Name</label>
            <input type="text" id="name" name="name" value="<?= e($values['name']) ?>" required
                   maxlength="<?= e(MedicationRules::NAME_MAX) ?>" <?= $disabled ?> <?= $describedBy('name', $lockHint) ?>>
            <?= $error('name') ?>
        </div>

        <div class="field">
            <label for="strength">Strength</label>
            <span class="field__hint" id="strength-hint">For example 500 mg or 10 mg/2 ml</span>
            <input type="text" id="strength" name="strength" value="<?= e($values['strength']) ?>" required
                   maxlength="<?= e(MedicationRules::STRENGTH_MAX) ?>" <?= $disabled ?>
                   <?= $describedBy('strength', trim('strength-hint ' . ($lockHint ?? ''))) ?>>
            <?= $error('strength') ?>
        </div>

        <div class="field">
            <label for="form">Form</label>
            <select id="form" name="form" required <?= $disabled ?> <?= $describedBy('form', $lockHint) ?>>
                <option value="">Choose a form</option>
                <?php foreach (MedicationForm::cases() as $form): ?>
                    <option value="<?= e($form->value) ?>" <?= $values['form'] === $form->value ? 'selected' : '' ?>>
                        <?= e($form->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?= $error('form') ?>
        </div>

        <div class="field">
            <label for="min_stock">Minimum level</label>
            <span class="field__hint" id="min_stock-hint">Stock below this level shows as Low</span>
            <input type="number" id="min_stock" name="min_stock" value="<?= e($values['min_stock']) ?>" required
                   min="0" max="<?= e(MedicationRules::MIN_STOCK_MAX) ?>" step="1" inputmode="numeric"
                   <?= $describedBy('min_stock', 'min_stock-hint') ?>>
            <?= $error('min_stock') ?>
        </div>

        <?php if ($medication !== null): ?>
            <div class="field field--checkbox">
                <input type="checkbox" id="is_active" name="is_active" value="1" <?= $values['is_active'] ? 'checked' : '' ?>
                       aria-describedby="is_active-hint">
                <label for="is_active">Active</label>
                <span class="field__hint" id="is_active-hint">Inactive medications can't be ordered but stay visible in existing orders</span>
            </div>
            <p class="muted">
                Stock is changed only on the stock page:
                <a href="<?= e(with_query('/admin/stock.php', ['medication_id' => $medication->id, 'list' => $list])) ?>">record a delivery or correction</a>.
            </p>
        <?php endif; ?>

        <div class="form-actions">
            <button type="submit" class="button">Save</button>
            <a class="link-standalone" href="<?= e(url($back)) ?>">Back to the catalog</a>
        </div>
    </form>
</section>
