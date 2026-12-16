<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** E3: one medication still to be sent to a department, summed over its open orders. */
final class DemandLine
{
    public function __construct(
        public readonly string $medication,     // display name, e.g. "Vancomycin 1 g vial"
        public readonly int $quantityPending,   // ordered − already sent, always > 0
    ) {
    }

    /** @return array{name: string, quantity_pending: int} */
    public function toArray(): array
    {
        return ['name' => $this->medication, 'quantity_pending' => $this->quantityPending];
    }
}
