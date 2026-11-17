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
    ) {
    }

    /** "Amoxicillin 500 mg capsule" */
    public function displayName(): string
    {
        return "{$this->name} {$this->strength} {$this->form}";
    }

    public function stockStatus(): StockStatus
    {
        return StockStatus::for($this->currentStock, $this->minStock);
    }
}
