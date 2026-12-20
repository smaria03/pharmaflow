<?php

declare(strict_types=1);

namespace PharmaFlow\Integration;

/** One HTTP answer from MedAsset: status, headers (names in lower case) and body. */
final class MedAssetResponse
{
    /** @param array<string, string> $headers */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
    ) {
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /** The `error.code` of the shared error shape (INTEGRATION_SPEC 4.3), or null. */
    public function errorCode(): ?string
    {
        $json = json_decode($this->body, true);
        $code = is_array($json) && is_array($json['error'] ?? null) ? ($json['error']['code'] ?? null) : null;
        return is_string($code) ? $code : null;
    }
}
