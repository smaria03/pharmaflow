<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** A catalog medication (table medications). current_stock is the shelf stock (SPEC section 5). */
final class Medication
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $strength,
        public readonly string $form,
        public readonly int $minStock,
        public readonly int $currentStock,
        public readonly bool $isActive,
        public readonly ?EquipmentType $requiresEquipment = null,   // A3: e.g. an infusion pump (seed only)
    ) {
    }

    /** "Amoxicillin 500 mg capsule" */
    public function displayName(): string
    {
        return "{$this->name} {$this->strength} {$this->form}";
    }

    /**
     * Version of the values the edit form changes (M7, ADR-014): name, strength, form, minimum and active.
     * Stock is left out, so a shipment or delivery doesn't make an open edit form stale.
     */
    public function version(): string
    {
        return hash('sha256', json_encode(
            [$this->name, $this->strength, $this->form, $this->minStock, $this->isActive],
            JSON_THROW_ON_ERROR
        ));
    }

    public function stockStatus(): StockStatus
    {
        return StockStatus::for($this->currentStock, $this->minStock);
    }
}
