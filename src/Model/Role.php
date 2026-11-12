<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** User role (SPEC section 4). Values are the strings stored in users.role. */
enum Role: string
{
    case Nurse = 'nurse';
    case Pharmacist = 'pharmacist';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Nurse      => 'Nurse',
            self::Pharmacist => 'Pharmacist',
            self::Admin      => 'Administrator',
        };
    }

    /** Nurses belong to exactly one ward; other roles have none. */
    public function requiresWard(): bool
    {
        return $this === self::Nurse;
    }

    /** Landing page after sign-in (SPEC section 7). */
    public function homePath(): string
    {
        return match ($this) {
            self::Nurse      => '/ward/orders.php',
            self::Pharmacist => '/pharmacy/queue.php',
            self::Admin      => '/admin/medications.php',
        };
    }
}
