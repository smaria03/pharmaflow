<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use PharmaFlow\Model\Role;
use PHPUnit\Framework\TestCase;

final class RoleTest extends TestCase
{
    public function testValuesMatchDatabase(): void
    {
        $this->assertSame(['nurse', 'pharmacist', 'admin'], array_map(fn (Role $r) => $r->value, Role::cases()));
    }

    public function testLabels(): void
    {
        $this->assertSame('Nurse', Role::Nurse->label());
        $this->assertSame('Pharmacist', Role::Pharmacist->label());
        $this->assertSame('Administrator', Role::Admin->label());
    }

    public function testOnlyNursesHaveAWard(): void
    {
        $this->assertTrue(Role::Nurse->requiresWard());
        $this->assertFalse(Role::Pharmacist->requiresWard());
        $this->assertFalse(Role::Admin->requiresWard());
    }

    public function testHomePathPerRole(): void
    {
        $this->assertSame('/ward/orders.php', Role::Nurse->homePath());
        $this->assertSame('/pharmacy/queue.php', Role::Pharmacist->homePath());
        $this->assertSame('/admin/medications.php', Role::Admin->homePath());
    }
}
