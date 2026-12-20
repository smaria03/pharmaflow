<?php

declare(strict_types=1);

namespace PharmaFlow\Service;

/** F4: pure input rules and the messages a nurse sees when reporting a fault to MedAsset (ADR-020). */
final class FaultReportRules
{
    public const DESCRIPTION_MIN = 10;
    public const DESCRIPTION_MAX = 1000;

    public const DESCRIPTION_ERROR = 'Enter a description of 10 to 1000 characters';
    public const MEDASSET_DESCRIPTION = 'MedAsset did not accept this description. Enter 10 to 1000 characters';
    public const NOT_REPORTABLE = 'Only available devices of your ward can be reported. Go back to Ward equipment and choose one';
    /** Nothing was sent, or MedAsset refused it for a reason the nurse can't fix (configuration, contract). */
    public const UNAVAILABLE = 'MedAsset is unavailable right now, your report was not sent';
    /** The report may have been made: timeout / network / 5xx after the retry, 202 or other 2xx, unreadable receipt. */
    public const UNCONFIRMED = 'MedAsset did not confirm your report. Check Ward equipment before reporting again.';
    public const OPEN_REPAIR = 'This device already has an open repair in MedAsset';
    public const UNKNOWN_DEVICE = 'MedAsset does not know this device';
    public const FORBIDDEN = 'MedAsset did not accept a report for this device from your ward';

    /** Unicode whitespace at both ends: \s plus the separators and U+0085. Lines inside are kept. */
    private const EDGES = '/^[\s\p{Z}\x{0085}]+|[\s\p{Z}\x{0085}]+$/u';

    public static function clean(string $text): string
    {
        $trimmed = preg_replace(self::EDGES, '', $text);
        return $trimmed ?? $text;   // null: not UTF-8, descriptionError() refuses it
    }

    /** Characters, not bytes, after clean() (INTEGRATION_SPEC E2: 10–1000). */
    public static function descriptionError(string $clean): ?string
    {
        if (!mb_check_encoding($clean, 'UTF-8')) {
            return self::DESCRIPTION_ERROR;
        }
        $length = mb_strlen($clean);
        return $length < self::DESCRIPTION_MIN || $length > self::DESCRIPTION_MAX ? self::DESCRIPTION_ERROR : null;
    }

    /** A MedAsset device code as it may appear in a URL and a log line (e.g. EQ-0001). */
    public static function isEquipmentCode(string $code): bool
    {
        return preg_match('/^[A-Z0-9][A-Z0-9-]{0,31}\z/', $code) === 1;   // \z: no trailing newline (security review F4)
    }
}
