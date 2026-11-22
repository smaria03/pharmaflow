<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use PharmaFlow\Model\Page;
use PHPUnit\Framework\TestCase;

/** S4, S5: one page of a list; an invalid or out-of-range page becomes the nearest valid one. */
final class PageTest extends TestCase
{
    /** @return list<int> */
    private static function items(int $count): array
    {
        return range(1, $count);
    }

    public function testPageSizeIsOneConstant(): void
    {
        $this->assertSame(10, Page::SIZE);
    }

    public function testParseReadsOnlyPlainPositiveNumbers(): void
    {
        $this->assertSame(1, Page::parse(null));
        $this->assertSame(1, Page::parse(''));
        $this->assertSame(1, Page::parse('abc'));
        $this->assertSame(1, Page::parse('-3'));
        $this->assertSame(1, Page::parse('1.5'));
        $this->assertSame(1, Page::parse(['2']));
        $this->assertSame(0, Page::parse('0'));          // clamped by of()
        $this->assertSame(99, Page::parse('99'));
        $this->assertSame(1, Page::parse('99999999999999999999'));   // beyond int: not a number we can use
    }

    public function testSlicesTenPerPageAndSnapsToTheNearestValidPage(): void
    {
        $all = self::items(14);
        $this->assertSame(range(1, 10), Page::of($all, 1)->items);
        $last = Page::of($all, 2);
        $this->assertSame([11, 12, 13, 14], $last->items);
        $this->assertSame(2, $last->number);
        $this->assertSame(2, Page::of($all, 99)->number, 'beyond the last page: the last page');
        $this->assertSame(1, Page::of($all, 0)->number, 'below 1: the first page');
        $this->assertSame(2, $last->lastPage());
    }

    public function testShowingTextAndPreviousNext(): void
    {
        $first = Page::of(self::items(14), 1);
        $this->assertSame('Showing 1–10 of 14', $first->summary());
        $this->assertFalse($first->hasPrevious());
        $this->assertTrue($first->hasNext());

        $last = Page::of(self::items(14), 2);
        $this->assertSame('Showing 11–14 of 14', $last->summary());
        $this->assertTrue($last->hasPrevious());
        $this->assertFalse($last->hasNext());

        $one = Page::of(self::items(10), 1);
        $this->assertFalse($one->hasPrevious());
        $this->assertFalse($one->hasNext());
        $this->assertSame('Showing 1–10 of 10', $one->summary());
    }

    public function testEmptyListIsPageOneWithNothingToShow(): void
    {
        $empty = Page::of([], 5);
        $this->assertSame(1, $empty->number);
        $this->assertSame([], $empty->items);
        $this->assertSame(0, $empty->total);
        $this->assertSame(1, $empty->lastPage());
        $this->assertFalse($empty->hasNext());
        $this->assertSame('', $empty->summary());
    }
}
