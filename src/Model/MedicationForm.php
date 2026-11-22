<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** Dosage form of a medication: the fixed list of M7. Values are the strings stored in medications.form. */
enum MedicationForm: string
{
    case Tablet = 'tablet';
    case Capsule = 'capsule';
    case Vial = 'vial';
    case Ampoule = 'ampoule';
    case Bag = 'bag';
    case Syringe = 'syringe';
    case OralSolution = 'oral solution';
    case Inhaler = 'inhaler';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
