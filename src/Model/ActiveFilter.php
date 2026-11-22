<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** S5: the user list's status filter. */
enum ActiveFilter: string
{
    case All = 'all';
    case Active = 'active';
    case Inactive = 'inactive';

    /** An unknown or missing value counts as All. */
    public static function fromQuery(mixed $raw): self
    {
        return is_string($raw) ? (self::tryFrom($raw) ?? self::All) : self::All;
    }

    public function label(): string
    {
        return match ($this) {
            self::All      => 'All',
            self::Active   => 'Active',
            self::Inactive => 'Inactive',
        };
    }

    public function matches(User $user): bool
    {
        return match ($this) {
            self::All      => true,
            self::Active   => $user->isActive,
            self::Inactive => !$user->isActive,
        };
    }
}
