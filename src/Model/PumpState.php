<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** F1/F3: what PharmaFlow knows about a ward's infusion pumps. The value is used as a CSS modifier. */
enum PumpState: string
{
    case Available = 'available';            // at least one pump available
    case NoneAvailable = 'none_available';   // pumps registered, none available: the warning
    case NotRegistered = 'not_registered';   // MedAsset has no pumps for the ward, or not the ward at all (404)
    case Unknown = 'unknown';                // MedAsset down, slow, unauthorized or answered something unexpected

    /** Only "none available" warns; the others never alarm the nurse (ordering is never blocked). */
    public function isWarning(): bool
    {
        return $this === self::NoneAvailable;
    }
}
