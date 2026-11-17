<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** A staff account (table users). The password hash never leaves the server. */
final class User
{
    public function __construct(
        public readonly int $id,
        public readonly string $username,
        public readonly string $passwordHash,
        public readonly Role $role,
        public readonly ?int $wardId,
        public readonly ?string $wardName,
        public readonly bool $isActive,
        public readonly bool $mustChangePassword,
        public readonly int $sessionVersion,
    ) {
    }

    /** Shown in the top bar: the nurse's ward, otherwise the role's area. */
    public function area(): string
    {
        return $this->wardName ?? match ($this->role) {
            Role::Pharmacist => 'Pharmacy',
            Role::Admin      => 'Administration',
            Role::Nurse      => 'Ward',
        };
    }
}
