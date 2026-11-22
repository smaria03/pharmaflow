<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** S4, S5: the search box's text: trimmed (any Unicode space), at most 100 characters, matched case-insensitively. */
final class SearchText
{
    public const MAX = 100;

    public static function clean(mixed $raw): string
    {
        if (!is_string($raw)) {
            return '';
        }
        $trimmed = preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $raw) ?? '';   // null: invalid UTF-8
        return mb_substr($trimmed, 0, self::MAX);
    }

    /** Whether $text contains $search anywhere, ignoring case; an empty search matches everything. */
    public static function matches(string $text, string $search): bool
    {
        return $search === '' || mb_stripos($text, $search) !== false;
    }
}
