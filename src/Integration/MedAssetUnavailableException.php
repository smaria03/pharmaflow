<?php

declare(strict_types=1);

namespace PharmaFlow\Integration;

use RuntimeException;

/** MedAsset could not answer: down, slow, unauthorized, 5xx or an unexpected response (INTEGRATION_SPEC 4.5). Not final: MedAssetUnconfirmedException (E2) is a kind of it. */
class MedAssetUnavailableException extends RuntimeException
{
}
