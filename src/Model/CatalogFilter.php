<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** S4: search and stock filter of the catalog, and their URL (GET) parameters. */
final class CatalogFilter
{
    public const PATH = '/admin/medications.php';

    public readonly string $search;

    public function __construct(string $search = '', public readonly StockFilter $status = StockFilter::All)
    {
        $this->search = SearchText::clean($search);
    }

    /** @param array<array-key, mixed> $query e.g. $_GET; unknown or malformed values count as All */
    public static function fromQuery(array $query): self
    {
        return new self(SearchText::clean($query['q'] ?? ''), StockFilter::fromQuery($query['status'] ?? null));
    }

    public function matches(Medication $medication): bool
    {
        return SearchText::matches($medication->name, $this->search) && $this->status->matches($medication);
    }

    public function isFiltered(): bool
    {
        return $this->search !== '' || $this->status !== StockFilter::All;
    }

    /** @return array<string, string> URL parameters; defaults (empty search, All, page 1) are left out */
    public function params(int $page = 1): array
    {
        return array_filter([
            'q'      => $this->search,
            'status' => $this->status === StockFilter::All ? '' : $this->status->value,
            'page'   => $page > 1 ? (string) $page : '',
        ], static fn (string $value): bool => $value !== '');
    }

    public function listPath(int $page = 1): string
    {
        $query = http_build_query($this->params($page));
        return self::PATH . ($query === '' ? '' : "?$query");
    }

    /**
     * The catalog as the admin left it, from an edit page's untrusted ?list= value (SPEC section 10). Only the
     * catalog's own parameters are read and rebuilt, so the result is always this list page, never another URL.
     */
    public static function listPathFrom(mixed $list): string
    {
        parse_str(is_string($list) ? $list : '', $query);
        return self::fromQuery($query)->listPath(Page::parse($query['page'] ?? null));
    }
}
