<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** S6: the filter on My ward's orders (status group + Urgent only), and its URL (GET) parameters. */
final class WardOrderFilter
{
    public const PATH = '/ward/orders.php';

    public function __construct(
        public readonly WardStatusFilter $status = WardStatusFilter::All,
        public readonly bool $urgentOnly = false,
    ) {
    }

    /** @param array<array-key, mixed> $query e.g. $_GET; unknown or malformed values count as All */
    public static function fromQuery(array $query): self
    {
        return new self(WardStatusFilter::fromQuery($query['status'] ?? null), ($query['urgent'] ?? null) === '1');
    }

    public function isFiltered(): bool
    {
        return $this->params() !== [];
    }

    /** @return array<string, string> URL parameters; defaults are left out */
    public function params(): array
    {
        return array_filter([
            'status' => $this->status === WardStatusFilter::All ? '' : $this->status->value,
            'urgent' => $this->urgentOnly ? '1' : '',
        ], static fn (string $value): bool => $value !== '');
    }

    public function listPath(): string
    {
        $query = http_build_query($this->params());
        return self::PATH . ($query === '' ? '' : "?$query");
    }
}
