<?php

declare(strict_types=1);

namespace PharmaFlow\Integration;

use Closure;

/**
 * HTTP transport to MedAsset's REST API (ADR-019, ADR-020), shared by the E1 and E2 clients. https only (plain http
 * just for the local stub, so the key never travels unencrypted), TLS verified, no redirects, 1 MB cap, timeout
 * clamped to 0.5–5 s. Every transport failure is logged in one line, never with the key, and thrown as
 * MedAssetUnavailableException. Config: 'medasset' => ['base_url' => ..., 'api_key' => ..., 'timeout_ms' => 3000].
 */
final class MedAssetHttp
{
    private const MAX_RESPONSE_BYTES = 1_000_000;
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

    /**
     * @param string $path path and query after the base URL, e.g. '/equipment?department=ICU'
     * @param list<string> $headers extra request headers (X-API-Key and Accept are always sent)
     * @param string $label how the request appears in the log, e.g. 'GET /equipment?department=ICU'; never secrets
     * @throws MedAssetUnavailableException not configured, timeout or network error (already logged)
     */
    public function send(string $method, string $path, string $label, array $headers = [], ?string $body = null): MedAssetResponse
    {
        $this->requireConfigured($label);
        $curl = curl_init(rtrim($this->baseUrl, '/') . $path);
        if ($curl === false) {
            $this->fail($label, 'curl could not start');
        }
        $received = [];
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER    => true,
            CURLOPT_CUSTOMREQUEST     => $method,
            CURLOPT_HTTPHEADER        => array_merge(['Accept: application/json', 'X-API-Key: ' . $this->apiKey], $headers),
            CURLOPT_TIMEOUT_MS        => $this->timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => min(2000, $this->timeoutMs),
            CURLOPT_FOLLOWLOCATION    => false,
            CURLOPT_MAXFILESIZE       => self::MAX_RESPONSE_BYTES,
            CURLOPT_SSL_VERIFYPEER    => true,
            CURLOPT_SSL_VERIFYHOST    => 2,
            CURLOPT_HEADERFUNCTION    => static function ($handle, string $line) use (&$received): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $received[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        $answer = curl_exec($curl);
        if ($answer === false || !is_string($answer)) {
            $this->fail($label, curl_errno($curl) === CURLE_OPERATION_TIMEDOUT ? 'timed out' : 'network error: ' . curl_error($curl));
        }
        return new MedAssetResponse((int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $received, $answer);
    }

    /**
     * A configuration problem, not a transport one: callers check it before a retry loop, so it is logged once.
     * @throws MedAssetUnavailableException (logged)
     */
    public function requireConfigured(string $label): void
    {
        $scheme = strtolower((string) parse_url($this->baseUrl, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($this->baseUrl, PHP_URL_HOST));
        $secure = $scheme === 'https' || ($scheme === 'http' && in_array($host, self::LOCAL_HOSTS, true));
        if ($this->apiKey === '' || !$secure) {
            $this->fail($label, 'MedAsset is not configured (medasset.base_url must be https, medasset.api_key set)');
        }
        if (!function_exists('curl_init')) {
            $this->fail($label, 'the PHP curl extension is missing');   // never a 500 on a nurse's page
        }
    }

    /** Logs one line: what was asked and why it failed. Callers never pass the key, the Idempotency-Key or free text. */
    public function log(string $label, string $reason): void
    {
        ($this->log)("MedAsset $label failed: $reason");
    }

    /** Logs one line (never the key) and throws. */
    public function fail(string $label, string $reason): never
    {
        $this->log($label, $reason);
        throw new MedAssetUnavailableException($reason);
    }
}
