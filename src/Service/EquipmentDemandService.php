<?php

declare(strict_types=1);

namespace PharmaFlow\Service;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PharmaFlow\Database;
use PharmaFlow\Model\EquipmentDemand;
use PharmaFlow\Model\EquipmentType;
use PharmaFlow\Repository\EquipmentDemandRepository;
use PharmaFlow\Repository\WardRepository;
use PharmaFlow\UnknownDepartmentException;
use PharmaFlow\ValidationException;

/**
 * E3 (INTEGRATION_SPEC section 5, provider PharmaFlow): how many open medication orders need an equipment
 * type, per department, for MedAsset's manager dashboard. Read only. The caller is authenticated by the
 * API entry point (public/api/v1/index.php) before this runs.
 */
final class EquipmentDemandService
{
    private const MAX_PARAMETER_LENGTH = 100;

    private readonly EquipmentDemandRepository $demand;
    private readonly WardRepository $wards;

    public function __construct(?PDO $pdo = null)
    {
        $pdo ??= Database::get();
        $this->demand = new EquipmentDemandRepository($pdo);
        $this->wards = new WardRepository($pdo);
    }

    /**
     * @param mixed $type       query parameter `type` as received (required)
     * @param mixed $department query parameter `department` as received (optional: null = all departments)
     * @throws ValidationException        field => message, for 400 invalid_parameter
     * @throws UnknownDepartmentException for 404 unknown_department
     */
    public function demand(mixed $type, mixed $department, ?DateTimeImmutable $now = null): EquipmentDemand
    {
        $errors = [];
        if (!self::isParameter($type)) {
            $errors['type'] = 'type is required: a text value such as infusion_pump.';
        }
        if ($department !== null && !self::isParameter($department)) {
            $errors['department'] = 'department must be a department code such as ICU, or left out.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        /** @var string $type */

        $wardId = null;
        if ($department !== null) {
            $ward = $this->wards->findByUnitCode((string) $department);
            if ($ward === null) {
                throw new UnknownDepartmentException('Unknown department code.');
            }
            $wardId = $ward->id;
        }

        $equipment = EquipmentType::tryFrom($type);
        $departments = $equipment === null
            ? []   // unknown type: 200 with no departments
            : $this->demand->byDepartment($equipment, EquipmentDemand::countedStatuses(), $wardId);

        $now = ($now ?? new DateTimeImmutable())->setTimezone(new DateTimeZone(APP_TIMEZONE));
        return new EquipmentDemand($type, $departments, $now);
    }

    private static function isParameter(mixed $value): bool
    {
        return is_string($value) && $value !== '' && strlen($value) <= self::MAX_PARAMETER_LENGTH
            && mb_check_encoding($value, 'UTF-8');   // echoed back in the JSON body
    }
}
