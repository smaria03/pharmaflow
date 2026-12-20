<?php

declare(strict_types=1);

namespace PharmaFlow\Service;

use LogicException;
use PDO;
use PharmaFlow\Database;
use PharmaFlow\Integration\IdempotencyKey;
use PharmaFlow\Integration\MedAssetClient;
use PharmaFlow\Integration\MedAssetFaultReports;
use PharmaFlow\Integration\MedAssetRejectedException;
use PharmaFlow\Integration\MedAssetUnconfirmedException;
use PharmaFlow\Integration\MedAssetUnavailableException;
use PharmaFlow\Model\Equipment;
use PharmaFlow\Model\FaultReport;
use PharmaFlow\Model\FaultReportReceipt;
use PharmaFlow\Model\PumpState;
use PharmaFlow\Model\Role;
use PharmaFlow\Model\User;
use PharmaFlow\Repository\WardRepository;
use PharmaFlow\ValidationException;

/**
 * F4: a nurse reports a fault on an available pump of her own ward to MedAsset (E2, ADR-020). Our rule is checked
 * first against E1; MedAsset's 403/409 are a second line of defence. Every outcome the nurse sees is a
 * ValidationException: 'description' for the field, 'form' for the rest. Nothing is stored in PharmaFlow.
 */
final class FaultReportService
{
    private readonly WardRepository $wards;
    private readonly EquipmentService $equipment;
    private readonly MedAssetFaultReports $faults;

    public function __construct(?PDO $pdo = null, ?MedAssetClient $medAsset = null, ?MedAssetFaultReports $faults = null)
    {
        $pdo ??= Database::get();
        $this->wards = new WardRepository($pdo);
        $this->equipment = new EquipmentService($pdo, $medAsset);
        $this->faults = $faults ?? MedAssetFaultReports::fromConfig();
    }

    /**
     * The device the nurse may report: in her ward, according to MedAsset now, and available.
     * @throws ValidationException 'form': not reportable, or MedAsset unavailable
     */
    public function device(User $nurse, string $code): Equipment
    {
        self::requireNurse($nurse);
        if (!FaultReportRules::isEquipmentCode($code)) {
            throw new ValidationException(['form' => FaultReportRules::NOT_REPORTABLE]);
        }
        $pumps = $this->equipment->wardPumps($nurse);
        if ($pumps->state === PumpState::Unknown) {
            throw new ValidationException(['form' => FaultReportRules::UNAVAILABLE]);
        }
        foreach ($pumps->pumps as $pump) {
            if ($pump->code === $code && $pump->available) {
                return $pump;
            }
        }
        throw new ValidationException(['form' => FaultReportRules::NOT_REPORTABLE]);
    }

    /** @throws ValidationException with the message to show; the typed description is the page's to keep */
    public function report(User $nurse, string $code, string $description): FaultReportReceipt
    {
        self::requireNurse($nurse);
        $clean = FaultReportRules::clean($description);
        $error = FaultReportRules::descriptionError($clean);
        if ($error !== null) {
            throw new ValidationException(['description' => $error]);
        }
        $device = $this->device($nurse, $code);
        $ward = $this->wards->findById((int) $nurse->wardId);
        if ($ward === null) {
            throw new LogicException('A nurse always has a ward.');
        }

        $report = new FaultReport($device->code, $clean, $nurse->username, Role::Nurse->value, $ward->unitCode);
        try {
            return $this->faults->send($report, IdempotencyKey::generate());   // a new key for every submit
        } catch (MedAssetUnconfirmedException) {
            throw new ValidationException(['form' => FaultReportRules::UNCONFIRMED]);   // logged by the client
        } catch (MedAssetUnavailableException) {
            throw new ValidationException(['form' => FaultReportRules::UNAVAILABLE]);   // logged by the client
        } catch (MedAssetRejectedException $e) {
            throw new ValidationException(self::message($e));
        }
    }

    /** @return array<string, string> */
    private static function message(MedAssetRejectedException $e): array
    {
        return match (true) {
            $e->status === 409 && $e->errorCode === 'equipment_unavailable' => ['form' => FaultReportRules::OPEN_REPAIR],
            $e->status === 404                                              => ['form' => FaultReportRules::UNKNOWN_DEVICE],
            $e->status === 403                                              => ['form' => FaultReportRules::FORBIDDEN],
            $e->status === 422 && $e->hasField('description')               => ['description' => FaultReportRules::MEDASSET_DESCRIPTION],
            // 400, 401, 409 idempotency_key_reused, 413, 415, other 422 fields: ours or configuration, not the nurse's
            default                                                         => ['form' => FaultReportRules::UNAVAILABLE],
        };
    }

    private static function requireNurse(User $user): void
    {
        if ($user->role !== Role::Nurse || $user->wardId === null) {
            throw new LogicException('Only nurses report equipment faults.');
        }
    }
}
