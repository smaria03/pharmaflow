<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use PharmaFlow\Model\MedicationForm;
use PHPUnit\Framework\TestCase;

/** M7: form is chosen from a fixed list (same values as the medications.form CHECK). */
final class MedicationFormTest extends TestCase
{
    public function testValuesMatchDatabase(): void
    {
        $this->assertSame(
            ['tablet', 'capsule', 'vial', 'ampoule', 'bag', 'syringe', 'oral solution', 'inhaler'],
            array_map(fn (MedicationForm $f) => $f->value, MedicationForm::cases())
        );
    }

    public function testLabelsAreSentenceCase(): void
    {
        $this->assertSame('Tablet', MedicationForm::Tablet->label());
        $this->assertSame('Oral solution', MedicationForm::OralSolution->label());
    }
}
