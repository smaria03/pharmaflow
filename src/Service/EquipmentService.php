<?php

declare(strict_types=1);

namespace PharmaFlow\Service;

use LogicException;
use PDO;
use PharmaFlow\Database;
use PharmaFlow\Integration\MedAssetClient;
use PharmaFlow\Integration\MedAssetUnavailableException;
use PharmaFlow\Model\EquipmentType;
use PharmaFlow\Model\User;
use PharmaFlow\Model\WardPumps;
use PharmaFlow\Repository\WardRepository;

/**
 * F1/F3: the infusion pumps of the nurse's ward, from MedAsset (E1, ADR-019). Read only; never blocks ordering.
 * One call per page render, never from the 4-second polls.
 */
final class EquipmentService
{
    private readonly WardRepository $wards;
    private readonly MedAssetClient $medAsset;

    public function __construct(?PDO $pdo = null, ?MedAssetClient $medAsset = null)
    {
        $this->wards = new WardRepository($pdo ?? Database::get());
        $this->medAsset = $medAsset ?? MedAssetClient::fromConfig();
    }

    public function wardPumps(User $nurse): WardPumps
    {
        $ward = $nurse->wardId === null ? null : $this->wards->findById($nurse->wardId);
        if ($ward === null) {
            throw new LogicException('Only nurses have a ward.');
        }
        try {
            $pumps = $this->medAsset->equipment($ward->unitCode, EquipmentType::InfusionPump);
        } catch (MedAssetUnavailableException) {
            return WardPumps::unknown($ward->name);   // already logged by the client
        }
        return $pumps === null ? WardPumps::notRegistered($ward->name) : WardPumps::fromEquipment($ward->name, $pumps);
    }
}
