<?php

declare(strict_types=1);

namespace PharmaFlow\Integration;

use Closure;
use JsonException;
use PharmaFlow\Model\Equipment;
use PharmaFlow\Model\EquipmentType;

/**
 * E1 client for MedAsset's REST API (docs/INTEGRATION_SPEC.md, ADR-019). Data access like a repository, but over
 * HTTPS (MedAssetHttp): no business rules, returns Model objects. Every failure becomes MedAssetUnavailableException
 * and one log line without the key.
 */
final class MedAssetClient
{
    /** Devices kept from one answer: a ward has a handful; more is a broken or hostile answer (security review A3). */
    private const MAX_DEVICES = 100;

    private readonly MedAssetHttp $http;

    public function __construct(
        string $baseUrl,
        #[\SensitiveParameter] string $apiKey,
        int $timeoutMs = 3000,
        ?Closure $log = null,
    ) {
        $this->http = new MedAssetHttp($baseUrl, $apiKey, $timeoutMs, $log);
    }

    public static function fromConfig(): self
    {
        return new self(
            (string) config('medasset.base_url', ''),
            (string) config('medasset.api_key', ''),
            (int) config('medasset.timeout_ms', 3000),
        );
    }

    /**
     * E1 GET /equipment?department=..&type=..: the department's devices of that type, or null when MedAsset does not
     * know the department (404 unknown_department: "no equipment registered", INTEGRATION_SPEC section 5).
     * @return list<Equipment>|null
     * @throws MedAssetUnavailableException
     */
    public function equipment(string $department, EquipmentType $type): ?array
    {
        $path = '/equipment?' . http_build_query(['department' => $department, 'type' => $type->value]);
        $request = 'GET ' . $path;
        $response = $this->http->send('GET', $path, $request);

        if ($response->status === 404 && $response->errorCode() === 'unknown_department') {
            return null;
        }
        if ($response->status !== 200) {
            $this->http->fail($request, "HTTP {$response->status}");
        }
        try {
            return self::parseEquipment(json_decode($response->body, true, 32, JSON_THROW_ON_ERROR), $type, $department);
        } catch (JsonException | MedAssetUnavailableException) {
            $this->http->fail($request, 'unexpected response');
        }
    }

    /**
     * Reads an E1 body. Unknown extra fields are ignored (4.4); devices of other types or (when given) of another
     * department are left out; at most MAX_DEVICES are kept.
     * @return list<Equipment>
     * @throws MedAssetUnavailableException when a documented field is missing or has the wrong type
     */
    public static function parseEquipment(mixed $json, EquipmentType $type, ?string $department = null): array
    {
        if (!is_array($json) || !isset($json['equipment']) || !is_array($json['equipment']) || !array_is_list($json['equipment'])) {
            throw new MedAssetUnavailableException('E1: no equipment list.');
        }
        $result = [];
        foreach ($json['equipment'] as $item) {
            $valid = is_array($item)
                && is_string($item['code'] ?? null) && is_string($item['name'] ?? null)
                && is_string($item['type'] ?? null) && is_string($item['department'] ?? null)
                && (is_string($item['location'] ?? null) || ($item['location'] ?? null) === null)
                && is_bool($item['available'] ?? null);
            if (!$valid) {
                throw new MedAssetUnavailableException('E1: unexpected equipment item.');
            }
            if ($item['type'] === $type->value && ($department === null || $item['department'] === $department)
                && count($result) < self::MAX_DEVICES) {
                $result[] = new Equipment($item['code'], $item['name'], $item['type'], $item['department'],
                    $item['location'] ?? '', $item['available']);
            }
        }
        return $result;
    }
}
