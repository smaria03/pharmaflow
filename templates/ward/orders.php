<?php
/**
 * Screen 4: My ward's orders (M5, S6). The list refreshes itself every 4 s (poll.js, NF1) from the page's
 * own URL, so it keeps the filter; the "New order" link and the filter form are outside the polled area.
 * @var string $listHtml already-escaped HTML from partials/ward-order-list.php
 * @var string $version  fragment_version($listHtml)
 * @var \PharmaFlow\Model\WardOrderFilter $filter
 * @var \PharmaFlow\Model\WardPumps $pumps F3: the ward's infusion pumps from MedAsset, outside the polled area
 */
use PharmaFlow\Model\WardOrderFilter;
use PharmaFlow\Model\WardStatusFilter;
?>
<h1>My ward's orders</h1>

<p><a class="button" href="<?= e(url('/ward/new-order.php')) ?>">New order</a></p>

<form class="list-controls card" method="get" action="<?= e(url(WardOrderFilter::PATH)) ?>"
      aria-label="Filter my ward's orders">
    <div class="field">
        <label for="status">Status</label>
        <select id="status" name="status">
            <?php foreach (WardStatusFilter::cases() as $status): ?>
                <option value="<?= e($status->value) ?>" <?= $status === $filter->status ? 'selected' : '' ?>><?= e($status->label()) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field field--checkbox">
        <input type="checkbox" id="urgent" name="urgent" value="1" <?= $filter->urgentOnly ? 'checked' : '' ?>>
        <label for="urgent">Urgent only</label>
    </div>
    <div class="list-controls__actions">
        <button type="submit" class="button">Filter</button>
        <?php if ($filter->isFiltered()): ?>
            <a class="link-standalone" href="<?= e(url(WardOrderFilter::PATH)) ?>">Clear</a>
        <?php endif; ?>
    </div>
</form>

<section class="card">
    <div id="ward-orders" data-poll data-version="<?= e($version) ?>"
         data-poll-login="<?= e(url('/login.php')) ?>"><?= $listHtml ?></div>
</section>

<?= partial('ward-equipment', ['pumps' => $pumps]) ?>

<script src="<?= e(url('/assets/js/poll.js')) ?>" defer></script>
