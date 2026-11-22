<?php
/**
 * Screen 8: Catalog and stock (M7, S3, S4). One page of the catalog in S3 order, after search and filter.
 * Links to Add, Edit and Stock carry the list's state (?list=), so saving returns to the list as it was left.
 * @var \PharmaFlow\Model\CatalogFilter $filter
 * @var \PharmaFlow\Model\Page $page of Medication
 * @var int $warningCount active medications that are Low or Out of stock, in the whole catalog
 */
use PharmaFlow\Model\CatalogFilter;
use PharmaFlow\Model\SearchText;
use PharmaFlow\Model\StockFilter;

$list = http_build_query($filter->params($page->number));
?>
<h1>Catalog and stock</h1>

<p class="catalog-summary<?= $warningCount > 0 ? ' catalog-summary--warning' : '' ?>">
    <?php if ($warningCount > 0): ?><span aria-hidden="true">⚠</span><?php endif; ?>
    <?= e($warningCount) ?> <?= $warningCount === 1 ? 'medication' : 'medications' ?> low or out of stock</p>

<p><a class="button" href="<?= e(with_query('/admin/medication-edit.php', ['list' => $list])) ?>">Add medication</a></p>

<form class="list-controls card" method="get" action="<?= e(url(CatalogFilter::PATH)) ?>" role="search"
      aria-label="Search the catalog">
    <div class="field list-controls__search">
        <label for="q">Search medications</label>
        <input type="search" id="q" name="q" value="<?= e($filter->search) ?>" maxlength="<?= e(SearchText::MAX) ?>">
    </div>
    <div class="field">
        <label for="status">Stock status</label>
        <select id="status" name="status">
            <?php foreach (StockFilter::cases() as $status): ?>
                <option value="<?= e($status->value) ?>" <?= $status === $filter->status ? 'selected' : '' ?>><?= e($status->label()) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="list-controls__actions">
        <button type="submit" class="button">Search</button>
        <?php if ($filter->isFiltered()): ?>
            <a class="link-standalone" href="<?= e(url(CatalogFilter::PATH)) ?>">Clear</a>
        <?php endif; ?>
    </div>
</form>

<?php if ($page->total === 0): ?>
    <p class="list-empty">No medications match.</p><?php /* "Clear" is in the form above */ ?>
<?php else: ?>
<p class="list-summary"><?= e($page->summary()) ?></p>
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
            <?php foreach ($page->items as $medication): ?>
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
                            <a class="link-standalone" href="<?= e(with_query('/admin/stock.php', ['medication_id' => $medication->id, 'list' => $list])) ?>"
                               aria-label="Stock for <?= e($name) ?>">Stock</a>
                            <a class="link-standalone" href="<?= e(with_query('/admin/medication-edit.php', ['id' => $medication->id, 'list' => $list])) ?>"
                               aria-label="Edit <?= e($name) ?>">Edit</a>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?= partial('pagination', ['page' => $page, 'filter' => $filter]) ?>
<?php endif; ?>
