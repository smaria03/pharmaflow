<?php

declare(strict_types=1);

namespace PharmaFlow\Service;

use PharmaFlow\Model\MedicationForm;

/** Pure input rules for a catalog medication (M7). */
final class MedicationRules
{
    public const NAME_MAX = 100;
    public const STRENGTH_MAX = 40;
    public const MIN_STOCK_MAX = 99999;

    /** Unicode whitespace: \s plus the separators (no-break, em, ideographic space…) and U+0085. */
    private const SPACE = '[\\s\\p{Z}\\x{0085}]';

    public const DUPLICATE = 'A medication with this name, strength and form already exists';
    public const LOCKED = 'Used in orders – deactivate and add a new medication to change this';

    public static function nameError(string $name): ?string
    {
        return self::textError($name, self::NAME_MAX) ? 'Enter a name of 1 to ' . self::NAME_MAX . ' characters' : null;
    }

    public static function strengthError(string $strength): ?string
    {
        return self::textError($strength, self::STRENGTH_MAX)
            ? 'Enter a strength of 1 to ' . self::STRENGTH_MAX . ' characters'
            : null;
    }

    /** Exactly one of the MedicationForm values. */
    public static function formError(string $form): ?string
    {
        return MedicationForm::tryFrom($form) === null ? 'Choose a form from the list' : null;
    }

    /** Whole number from 0 to 99999, digits only. */
    public static function minStockError(string $raw): ?string
    {
        return preg_match('/^(0|[1-9][0-9]{0,4})$/D', $raw) === 1
            ? null
            : 'Enter a whole number from 0 to ' . self::MIN_STOCK_MAX;
    }

    /**
     * The value that is checked, compared for duplicates and stored: every run of Unicode whitespace becomes
     * one space and the ends are trimmed, so "500<no-break space>mg" is the same as "500 mg". One linear pass.
     * Invalid UTF-8 is returned unchanged (textError rejects it).
     */
    public static function clean(string $text): string
    {
        $collapsed = preg_replace('/' . self::SPACE . '+/u', ' ', $text);
        return $collapsed === null ? $text : trim($collapsed, ' ');
    }

    /**
     * True when the text is not valid UTF-8, contains control or invisible format characters (zero-width,
     * soft hyphen, bidi overrides: lookalike names and misleading display), or is not
     * 1..$max characters after trimming Unicode whitespace (it would otherwise fail in PostgreSQL as a 500).
     */
    private static function textError(string $text, int $max): bool
    {
        if (!mb_check_encoding($text, 'UTF-8') || preg_match('/[\p{Cc}\p{Cf}]/u', $text) === 1) {
            return true;
        }
        $length = mb_strlen(self::clean($text), 'UTF-8');
        return $length < 1 || $length > $max;
    }
}
