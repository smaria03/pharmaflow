<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit;

use PharmaFlow\Model\CatalogFilter;
use PharmaFlow\Model\Page;
use PharmaFlow\Model\StockFilter;
use PHPUnit\Framework\TestCase;

/** S4, S5: Previous/Next keep the search and filters, and are disabled (no link) at the ends. */
final class PaginationTemplateTest extends TestCase
{
    private function html(Page $page, ?CatalogFilter $filter = null): string
    {
        return partial('pagination', ['page' => $page, 'filter' => $filter ?? new CatalogFilter()]);
    }

    public function testFirstPageDisablesPreviousAndNextKeepsTheFilters(): void
    {
        $html = $this->html(Page::of(range(1, 14), 1), new CatalogFilter('a&b', StockFilter::Low));
        $this->assertStringContainsString('aria-label="Pages"', $html);
        $this->assertMatchesRegularExpression('#<span class="pagination__link" aria-disabled="true">[^<]*Previous</span>#', $html);
        $next = e(url('/admin/medications.php?q=a%26b&status=low&page=2'));
        $this->assertStringContainsString('href="' . $next . '"', $html);
        $this->assertStringContainsString('Page 1 of 2', $html);
    }

    public function testLastPageDisablesNextAndPreviousGoesBack(): void
    {
        $html = $this->html(Page::of(range(1, 14), 2));
        $this->assertMatchesRegularExpression('#<span class="pagination__link" aria-disabled="true">Next[^<]*</span>#', $html);
        $this->assertStringContainsString('href="' . e(url('/admin/medications.php')) . '"', $html, 'page 1 has no page parameter');
    }

    public function testOnePageDisablesBoth(): void
    {
        $html = $this->html(Page::of(range(1, 3), 1));
        $this->assertSame(2, substr_count($html, 'aria-disabled="true"'));
        $this->assertStringNotContainsString('href=', $html);
    }

    public function testNothingForAnEmptyList(): void
    {
        $this->assertSame('', trim($this->html(Page::of([], 1))));
    }
}
