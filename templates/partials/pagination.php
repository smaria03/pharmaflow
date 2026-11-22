<?php
/**
 * S4, S5: Previous / "Page 2 of 3" / Next under a paged list. The links keep the search and filters.
 * At the first and last page the link is shown but disabled (a span, not a link). Nothing for an empty list.
 * @var \PharmaFlow\Model\Page $page
 * @var \PharmaFlow\Model\CatalogFilter|\PharmaFlow\Model\UserFilter $filter
 */
?>
<?php if ($page->total > 0): ?>
    <nav class="pagination" aria-label="Pages">
        <?php if ($page->hasPrevious()): ?>
            <a class="pagination__link link-standalone" rel="prev"
               href="<?= e(url($filter->listPath($page->number - 1))) ?>">← Previous</a>
        <?php else: ?>
            <span class="pagination__link" aria-disabled="true">← Previous</span>
        <?php endif; ?>
        <span class="pagination__position">Page <?= e($page->number) ?> of <?= e($page->lastPage()) ?></span>
        <?php if ($page->hasNext()): ?>
            <a class="pagination__link link-standalone" rel="next"
               href="<?= e(url($filter->listPath($page->number + 1))) ?>">Next →</a>
        <?php else: ?>
            <span class="pagination__link" aria-disabled="true">Next →</span>
        <?php endif; ?>
    </nav>
<?php endif; ?>
