<?php

declare(strict_types=1);

namespace PharmaFlow\Integration;

use Closure;
use JsonException;
use PharmaFlow\Model\FaultReport;
use PharmaFlow\Model\FaultReportReceipt;

/**
 * E2 client: POST /fault-reports (INTEGRATION_SPEC section 5 v1.1, ADR-020). No business rules. A timeout, network
 * error or 5xx is retried once with the same Idempotency-Key (MedAsset then replays instead of duplicating); a 4xx
 * is never retried. Logs say which device and what happened, never the key, the Idempotency-Key or the description.
 */
final class MedAssetFaultReports
{
    public const PATH = '/fault-reports';
    private const ATTEMPTS = 2;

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
     * @throws MedAssetUnconfirmedException timeout, network error or 5xx twice, a 202 or other 2xx, unreadable receipt
     * @throws MedAssetUnavailableException not configured: nothing was sent
     * @throws MedAssetRejectedException any other answer (4xx): MedAsset refused the report
     */
    public function send(FaultReport $report, string $idempotencyKey): FaultReportReceipt
    {
        $label = 'POST ' . self::PATH . ' (' . self::safe($report->equipmentCode) . ')';
        $body = self::body($report);
        $this->http->requireConfigured($label);   // a configuration problem is not worth a retry
        for ($attempt = 1; ; $attempt++) {
            $last = $attempt === self::ATTEMPTS;
            try {
                $response = $this->http->send('POST', self::PATH, $label, self::headers($idempotencyKey), $body);
            } catch (MedAssetUnavailableException $e) {
                if ($last) {
                    throw new MedAssetUnconfirmedException($e->getMessage(), 0, $e);   // already logged
                }
                continue;   // already logged by MedAssetHttp
            }
            if ($response->status < 500) {
                break;
            }
            if ($last) {
                $this->unconfirmed($label, "HTTP {$response->status}");
            }
            $this->http->log($label, "HTTP {$response->status}, retrying with the same Idempotency-Key");
        }

        if ($response->status === 200 || $response->status === 201) {
            try {
                $json = json_decode($response->body, true, 32, JSON_THROW_ON_ERROR);
                return self::parseReceipt($json, $response->status === 200);
            } catch (JsonException | MedAssetUnavailableException) {
                $this->unconfirmed($label, "HTTP {$response->status} with an unexpected body");
            }
        }
        if ($response->status >= 200 && $response->status < 300) {
            $this->unconfirmed($label, "HTTP {$response->status} (only 200/201 confirm a report)");   // e.g. 202
        }
        $rejection = self::rejection($response->status, $response->body);
        $this->http->log($label, trim("HTTP {$rejection->status} {$rejection->errorCode} " . implode(',', $rejection->fields)));
        throw $rejection;
    }

    /** The JSON body, text exactly as given. */
    public static function body(FaultReport $report): string
    {
        return json_encode($report->toArray(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** @return list<string> headers besides X-API-Key and Accept (added by MedAssetHttp) */
    public static function headers(string $idempotencyKey): array
    {
        return ['Content-Type: application/json', 'Idempotency-Key: ' . $idempotencyKey];
    }

    /** @throws MedAssetUnavailableException when a documented field is missing or has the wrong type */
    public static function parseReceipt(mixed $json, bool $replayed): FaultReportReceipt
    {
        $equipment = is_array($json) ? ($json['equipment'] ?? null) : null;
        $valid = is_array($json) && is_array($equipment)
            && is_int($json['fault_report_id'] ?? null) && $json['fault_report_id'] > 0
            && is_int($json['work_order_id'] ?? null) && $json['work_order_id'] > 0
            && is_string($json['work_order_state'] ?? null) && is_string($json['created_at'] ?? null)
            && is_string($equipment['code'] ?? null) && is_string($equipment['name'] ?? null)
            && is_string($equipment['department'] ?? null);
        if (!$valid) {
            throw new MedAssetUnavailableException('E2: unexpected receipt.');
        }
        return new FaultReportReceipt(
            $json['fault_report_id'], $json['work_order_id'], $json['work_order_state'], $json['created_at'],
            $equipment['code'], $equipment['name'], $equipment['department'], $replayed,
        );
    }

    /** Reads the shared error shape; anything else (e.g. an HTML 413 from a proxy) keeps only the status. */
    public static function rejection(int $status, string $body): MedAssetRejectedException
    {
        $json = json_decode($body, true);
        $error = is_array($json) && is_array($json['error'] ?? null) ? $json['error'] : [];
        $code = is_string($error['code'] ?? null) ? self::safe($error['code']) : '';
        $fields = $error['fields'] ?? null;
        $fields = is_array($fields) && array_is_list($fields) && $fields === array_filter($fields, 'is_string')
            ? array_values(array_map(self::safe(...), array_slice($fields, 0, 20)))
            : [];
        return new MedAssetRejectedException($status, $code, $fields);
    }

    /** The report may have been made, but MedAsset did not confirm it (ADR-020). Logs one line and throws. */
    private function unconfirmed(string $label, string $reason): never
    {
        $this->http->log($label, $reason);
        throw new MedAssetUnconfirmedException($reason);
    }

    /** A code or field name as it may go into a log line: letters, digits, dot, dash, underscore; at most 64. */
    private static function safe(string $text): string
    {
        return substr((string) preg_replace('/[^A-Za-z0-9._-]/', '', $text), 0, 64);
    }
}
