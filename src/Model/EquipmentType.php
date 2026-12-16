<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/**
 * Equipment a medication needs (medications.requires_equipment, INTEGRATION_SPEC 3.2/3.3).
 * The value is the `type` code shared with MedAsset in every API call.
 */
enum EquipmentType: string
{
    case InfusionPump = 'infusion_pump';
}
