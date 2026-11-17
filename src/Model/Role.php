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

    /** Idle time after which the session ends (SPEC section 4: shared ward terminals get less). */
    public function idleTimeoutSeconds(): int
    {
        return match ($this) {
            self::Nurse => 10 * 60,
            self::Pharmacist, self::Admin => 30 * 60,
        };
    }

    /** URL prefix shared by every screen of this role. */
    public function areaPrefix(): string
    {
        return match ($this) {
            self::Nurse      => '/ward/',
            self::Pharmacist => '/pharmacy/',
            self::Admin      => '/admin/',
        };
    }

    /**
     * Main navigation: only this role's screens (M9, SPEC section 7).
     * @return list<array{label: string, path: string}>
     */
    public function navigation(): array
    {
        return match ($this) {
            self::Nurse => [
                ['label' => "My ward's orders", 'path' => '/ward/orders.php'],
                ['label' => 'New order', 'path' => '/ward/new-order.php'],
            ],
            self::Pharmacist => [
                ['label' => 'Queue', 'path' => '/pharmacy/queue.php'],
            ],
            self::Admin => [
                ['label' => 'Catalog', 'path' => '/admin/medications.php'],
                ['label' => 'User accounts', 'path' => '/admin/users.php'],
            ],
        };
    }
}
