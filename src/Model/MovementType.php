<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** Type of a stock_movements row (SPEC M8, ADR-004). */
enum MovementType: string
{
    case Delivery = 'delivery';
    case Correction = 'correction';
    case Shipment = 'shipment';

    public function label(): string
    {
        return match ($this) {
            self::Delivery   => 'Delivery',
            self::Correction => 'Correction',
            self::Shipment   => 'Shipment',
        };
    }

    /** Corrections must state why the counted quantity differs. */
    public function requiresReason(): bool
    {
        return $this === self::Correction;
    }
}
