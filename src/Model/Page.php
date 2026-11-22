<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/**
 * S4, S5: one page of a list. A requested page outside 1..last becomes the nearest valid one.
 * @template T
 */
final class Page
{
    /** Rows per page, for every paged list. */
    public const SIZE = 10;

    /** @param list<T> $items */
    private function __construct(
        public readonly array $items,
        public readonly int $number,
        public readonly int $total,
    ) {
    }

    /** ?page= as a number: plain digits only (at most 9); anything else is page 1. */
    public static function parse(mixed $raw): int
    {
        return is_string($raw) && preg_match('/^\d{1,9}$/', $raw) === 1 ? (int) $raw : 1;
    }

    /**
     * @param list<T> $all every matching row, already in list order
     * @return self<T>
     */
    public static function of(array $all, int $requested): self
    {
        $total = count($all);
        $last = max(1, (int) ceil($total / self::SIZE));
        $number = min(max(1, $requested), $last);
        return new self(array_slice($all, ($number - 1) * self::SIZE, self::SIZE), $number, $total);
    }

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->total / self::SIZE));
    }

    public function hasPrevious(): bool
    {
        return $this->number > 1;
    }

    public function hasNext(): bool
    {
        return $this->number < $this->lastPage();
    }

    /** "Showing 11–14 of 14"; empty when there is nothing to show. */
    public function summary(): string
    {
        if ($this->total === 0) {
            return '';
        }
        $from = ($this->number - 1) * self::SIZE + 1;
        $to = $from + count($this->items) - 1;
        return "Showing {$from}–{$to} of {$this->total}";   // braces: PHP would read "$from–" as one name
    }
}
