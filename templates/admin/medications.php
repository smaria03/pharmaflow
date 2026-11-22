<?php
/**
 * Screen 8: Catalog and stock (M7, S3). Already sorted by MedicationService::catalog().
 * @var list<\PharmaFlow\Model\Medication> $medications
 * @var int $warningCount active medications that are Low or Out of stock
 */
?>
<h1>Catalog and stock</h1>

<p class="catalog-summary<?= $warningCount > 0 ? ' catalog-summary--warning' : '' ?>">
    <?php if ($warningCount > 0): ?><span aria-hidden="true">⚠</span><?php endif; ?>
    <?= e($warningCount) ?> <?= $warningCount === 1 ? 'medication' : 'medications' ?> low or out of stock</p>

<p><a class="button" href="<?= e(url('/admin/medication-edit.php')) ?>">Add medication</a></p>

<section class="card">
    <div class="table-wrap">
        <table class="catalog-table">
            <thead>
            <tr>
                <th scope="col">Medication</th>
                <th scope="col">Stock</th>
                <th scope="col"><span class="visually-hidden">Actions</span></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($medications as $medication): ?>
                <?php $name = $medication->displayName(); ?>
                <tr data-medication-id="<?= e($medication->id) ?>" data-name="<?= e($medication->name) ?>"
                    data-status="<?= e($medication->stockStatus()->value) ?>"
                    data-active="<?= $medication->isActive ? '1' : '0' ?>"
                    <?= $medication->isActive ? '' : 'class="catalog-table__inactive"' ?>>
                    <th scope="row"><?= e($name) ?></th>
                    <td class="catalog-table__stock">
                        <?= partial('stock-badge', ['status' => $medication->stockStatus()]) ?>
                        <?php if (!$medication->isActive): ?>
                            <span class="badge badge--inactive">Inactive</span>
                        <?php endif; ?>
                        <span class="catalog-table__qty"><?= e($medication->currentStock) ?>
                            <span class="muted">· min <?= e($medication->minStock) ?></span></span>
                    </td>
                    <td>
                        <div class="catalog-table__actions">
                            <a class="link-standalone" href="<?= e(url('/admin/stock.php?medication_id=' . $medication->id)) ?>"
                               aria-label="Stock for <?= e($name) ?>">Stock</a>
                            <a class="link-standalone" href="<?= e(url('/admin/medication-edit.php?id=' . $medication->id)) ?>"
                               aria-label="Edit <?= e($name) ?>">Edit</a>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
