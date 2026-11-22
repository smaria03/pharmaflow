<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** S5: search and filters of the user list, and their URL (GET) parameters. */
final class UserFilter
{
    public const PATH = '/admin/users.php';

    public readonly string $search;

    public function __construct(
        string $search = '',
        public readonly ?Role $role = null,
        public readonly ?int $wardId = null,
        public readonly ActiveFilter $status = ActiveFilter::All,
    ) {
        $this->search = SearchText::clean($search);
    }

    /** @param array<array-key, mixed> $query e.g. $_GET; unknown or malformed values count as All */
    public static function fromQuery(array $query): self
    {
        $role = $query['role'] ?? null;
        $ward = $query['ward'] ?? null;
        return new self(
            SearchText::clean($query['q'] ?? ''),
            is_string($role) ? Role::tryFrom($role) : null,
            is_string($ward) && preg_match('/^[1-9]\d{0,8}$/', $ward) === 1 ? (int) $ward : null,
            ActiveFilter::fromQuery($query['status'] ?? null),
        );
    }

    /** The same filter, with a ward that doesn't exist counted as All. @param list<int> $wardIds */
    public function withKnownWard(array $wardIds): self
    {
        return in_array($this->wardId, $wardIds, true) ? $this : new self($this->search, $this->role, null, $this->status);
    }

    /** Only nurses have a ward, so a ward filter lists nurses only. */
    public function matches(User $user): bool
    {
        return SearchText::matches($user->username, $this->search)
            && ($this->role === null || $user->role === $this->role)
            && ($this->wardId === null || $user->wardId === $this->wardId)
            && $this->status->matches($user);
    }

    public function isFiltered(): bool
    {
        return $this->params() !== [];
    }

    /** @return array<string, string> URL parameters; defaults (empty, All, page 1) are left out */
    public function params(int $page = 1): array
    {
        return array_filter([
            'q'      => $this->search,
            'role'   => $this->role?->value ?? '',
            'ward'   => $this->wardId === null ? '' : (string) $this->wardId,
            'status' => $this->status === ActiveFilter::All ? '' : $this->status->value,
            'page'   => $page > 1 ? (string) $page : '',
        ], static fn (string $value): bool => $value !== '');
    }

    public function listPath(int $page = 1): string
    {
        $query = http_build_query($this->params($page));
        return self::PATH . ($query === '' ? '' : "?$query");
    }

    /** The user list as the admin left it, from an untrusted ?list= value; always this list page (SPEC section 10). */
    public static function listPathFrom(mixed $list): string
    {
        parse_str(is_string($list) ? $list : '', $query);
        return self::fromQuery($query)->listPath(Page::parse($query['page'] ?? null));
    }
}
