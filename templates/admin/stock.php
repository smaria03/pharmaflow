<?php
/**
 * Screen 10: Record stock change + history (M8). The correction form carries the stock it shows
 * (shown_stock) so a count made against an old level is refused (ADR-010).
 * @var \PharmaFlow\Model\Medication $medication fresh from the database
 * @var list<\PharmaFlow\Model\StockMovement> $history newest first
 * @var string $quantity delivery quantity as typed
 * @var string $counted counted quantity as typed ('' after a stale-stock error)
 * @var string $reason correction reason as typed
 * @var array<string, string> $errors quantity (delivery); counted, reason (correction)
 * @var string $back the catalog as the admin left it (S4)
 * @var string $list its query, carried by this page's form
 */
use PharmaFlow\Service\StockRules;

$action = with_query('/admin/stock.php', ['medication_id' => $medication->id, 'list' => $list]);
$invalid = static fn (string $field): string => isset($errors[$field])
    ? 'aria-invalid="true" aria-describedby="' . e("$field-error") . '"'
    : '';
$error = static fn (string $field): string => isset($errors[$field])
    ? '<span class="field__error" id="' . e("$field-error") . '">' . e($errors[$field]) . '</span>'
    : '';
?>
<?= partial('back-link', ['path' => $back, 'label' => 'Back to the catalog']) ?>
<h1><?= e($medication->displayName()) ?></h1>
<?= partial('error-summary', [
    'errors' => $errors,
    'fields' => [
        'quantity' => ['quantity', 'Quantity received'], 'counted' => ['counted', 'Counted quantity'],
        'reason' => ['reason', 'Reason'],
    ],
    'message' => 'Nothing was saved. Please check the form below.',
]) ?>

<section class="card">
    <dl class="details">
        <dt>Current stock</dt>
        <dd>
            <span class="stock-current"><?= e($medication->currentStock) ?></span>
            <?= partial('stock-badge', ['status' => $medication->stockStatus()]) ?>
        </dd>
        <dt>Minimum level</dt>
        <dd><?= e($medication->minStock) ?></dd>
        <?php if (!$medication->isActive): ?>
            <dt>Ordering</dt>
            <dd><span class="badge badge--inactive">Inactive</span></dd>
        <?php endif; ?>
    </dl>
</section>

<div class="stock-forms">
    <section class="card" aria-labelledby="delivery-heading">
        <h2 id="delivery-heading">Delivery</h2>
        <form method="post" action="<?= e($action) ?>" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delivery">
            <div class="field">
                <label for="quantity">Quantity received</label>
                <input type="number" id="quantity" name="quantity" value="<?= e($quantity) ?>" required
                       min="1" max="<?= e(StockRules::QTY_MAX) ?>" step="1" inputmode="numeric" <?= $invalid('quantity') ?>>
                <?= $error('quantity') ?>
            </div>
            <button type="submit" class="button">Record delivery</button>
        </form>
    </section>

    <section class="card" aria-labelledby="correction-heading">
        <h2 id="correction-heading">Correction</h2>
        <form method="post" action="<?= e($action) ?>" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="correction">
            <input type="hidden" name="shown_stock" value="<?= e($medication->currentStock) ?>">
            <div class="field">
                <label for="counted">Counted quantity</label>
                <span class="field__hint" id="counted-hint">What is on the shelf now. The difference is recorded.</span>
                <input type="number" id="counted" name="counted" value="<?= e($counted) ?>" required
                       min="0" max="<?= e(StockRules::QTY_MAX) ?>" step="1" inputmode="numeric"
                       aria-describedby="counted-hint<?= isset($errors['counted']) ? ' counted-error' : '' ?>"
                       <?= isset($errors['counted']) ? 'aria-invalid="true"' : '' ?>>
                <?= $error('counted') ?>
            </div>
            <div class="field">
                <label for="reason">Reason</label>
                <span class="field__hint" id="reason-hint">5 to 200 characters</span>
                <textarea id="reason" name="reason" rows="2" maxlength="200" required
                          aria-describedby="reason-hint<?= isset($errors['reason']) ? ' reason-error' : '' ?>"
                          <?= isset($errors['reason']) ? 'aria-invalid="true"' : '' ?>><?= e($reason) ?></textarea>
                <?= $error('reason') ?>
            </div>
            <button type="submit" class="button">Record correction</button>
        </form>
    </section>
</div>

<section class="card" aria-labelledby="history-heading">
    <h2 id="history-heading">Movement history</h2>
    <?php if ($history === []): ?>
        <p class="muted">No stock movements yet.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stock-history">
                <thead>
                <tr>
                    <th scope="col">Date and user</th>
                    <th scope="col">Movement</th>
                    <th scope="col">Reason or order</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($history as $movement): ?>
                    <tr>
                        <td class="stock-history__when">
                            <?= e(format_time($movement->createdAt)) ?>
                            <span class="muted"><?= e($movement->username) ?></span>
                        </td>
                        <td class="stock-history__move">
                            <?= e($movement->type->label()) ?>
                            <span class="stock-history__qty"><?= e($movement->signedQuantity()) ?></span>
                        </td>
                        <td class="stock-history__detail"><?= e($movement->detail()) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
