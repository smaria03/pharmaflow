<?php

declare(strict_types=1);

namespace PharmaFlow\Integration;

/**
 * E2: the report may or may not have been made. The request may have reached MedAsset, but no 200/201 with a readable
 * receipt came back: timeout, network error or 5xx after the retry, a 202 or other 2xx, or an unreadable receipt
 * (ADR-020). Still "unavailable" for any caller that doesn't need to tell the difference.
 */
final class MedAssetUnconfirmedException extends MedAssetUnavailableException
{
}
