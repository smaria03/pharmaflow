<?php

declare(strict_types=1);

namespace PharmaFlow\Integration;

use Closure;
use JsonException;
use PharmaFlow\Model\Equipment;
use PharmaFlow\Model\EquipmentType;

/**
 * HTTP client for MedAsset's REST API (docs/INTEGRATION_SPEC.md, ADR-019). Data access like a repository, but over
 * HTTPS: no business rules, returns Model objects. Every failure becomes MedAssetUnavailableException and one log
 * line without the key. Config: 'medasset' => ['base_url' => ..., 'api_key' => ..., 'timeout_ms' => 3000].
 */
final class MedAssetClient
{
    private const MAX_RESPONSE_BYTES = 1_000_000;
    /** Devices kept from one answer: a ward has a handful; more is a broken or hostile answer (security review A3). */
    private const MAX_DEVICES = 100;
    /** Plain http only to the local stub; the key never travels unencrypted to another host. */
    private const LOCAL_HOSTS = ['127.0.0.1', 'localhost'];

    private readonly Closure $log;
    private readonly int $timeoutMs;

    public function __construct(
        private readonly string $baseUrl,
        #[\SensitiveParameter] private readonly string $apiKey,
        int $timeoutMs = 3000,
        ?Closure $log = null,
    ) {
        $this->timeoutMs = max(500, min(5000, $timeoutMs));   // 0 would mean "no timeout" to curl
        $this->log = $log ?? static function (string $line): void {
            error_log($line);
        };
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
        $request = 'GET /equipment?' . http_build_query(['department' => $department, 'type' => $type->value]);
        [$status, $body] = $this->get($request);

        if ($status === 404 && self::errorCode($body) === 'unknown_department') {
            return null;
        }
        if ($status !== 200) {
            $this->fail($request, "HTTP $status");
        }
        try {
            return self::parseEquipment(json_decode($body, true, 32, JSON_THROW_ON_ERROR), $type, $department);
        } catch (JsonException | MedAssetUnavailableException) {
            $this->fail($request, 'unexpected response');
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

    /** @return array{int, string} HTTP status and body */
    private function get(string $request): array
    {
        $scheme = strtolower((string) parse_url($this->baseUrl, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($this->baseUrl, PHP_URL_HOST));
        $secure = $scheme === 'https' || ($scheme === 'http' && in_array($host, self::LOCAL_HOSTS, true));
        if ($this->apiKey === '' || !$secure) {
            $this->fail($request, 'MedAsset is not configured (medasset.base_url must be https, medasset.api_key set)');
        }
        if (!function_exists('curl_init')) {
            $this->fail($request, 'the PHP curl extension is missing');   // never a 500 on New order
        }

        $curl = curl_init(rtrim($this->baseUrl, '/') . substr($request, strlen('GET ')));
        if ($curl === false) {
            $this->fail($request, 'curl could not start');
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER    => true,
            CURLOPT_HTTPHEADER        => ['Accept: application/json', 'X-API-Key: ' . $this->apiKey],
            CURLOPT_TIMEOUT_MS        => $this->timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => min(2000, $this->timeoutMs),
            CURLOPT_FOLLOWLOCATION    => false,
            CURLOPT_MAXFILESIZE       => self::MAX_RESPONSE_BYTES,
            CURLOPT_SSL_VERIFYPEER    => true,
            CURLOPT_SSL_VERIFYHOST    => 2,
        ]);
        $body = curl_exec($curl);
        if ($body === false || !is_string($body)) {
            $this->fail($request, curl_errno($curl) === CURLE_OPERATION_TIMEDOUT ? 'timed out' : 'network error: ' . curl_error($curl));
        }
        return [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $body];
    }

    private static function errorCode(string $body): ?string
    {
        $json = json_decode($body, true);
        $code = is_array($json) && is_array($json['error'] ?? null) ? ($json['error']['code'] ?? null) : null;
        return is_string($code) ? $code : null;
    }

    /** Logs one line (never the key) and throws. */
    private function fail(string $request, string $reason): never
    {
        ($this->log)("MedAsset $request failed: $reason");
        throw new MedAssetUnavailableException($reason);
    }
}
