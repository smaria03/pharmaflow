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

    public function testIdleTimeoutPerRole(): void
    {
        $this->assertSame(600, Role::Nurse->idleTimeoutSeconds());
        $this->assertSame(1800, Role::Pharmacist->idleTimeoutSeconds());
        $this->assertSame(1800, Role::Admin->idleTimeoutSeconds());
    }

    public function testNavigationShowsOnlyTheRolesScreens(): void
    {
        $paths = fn (Role $r) => array_column($r->navigation(), 'path');

        $this->assertSame(['/ward/orders.php', '/ward/new-order.php'], $paths(Role::Nurse));
        $this->assertSame(['/pharmacy/queue.php'], $paths(Role::Pharmacist));
        $this->assertSame(['/admin/medications.php', '/admin/users.php'], $paths(Role::Admin));

        foreach (Role::cases() as $role) {
            $this->assertContains($role->homePath(), $paths($role), 'home is in the navigation');
            foreach ($paths($role) as $path) {
                $this->assertStringStartsWith($role->areaPrefix(), $path);
            }
        }
    }

    /** UX review #14: sub-pages mark their section in the navigation as current. */
    public function testCurrentNavigationIncludesSubPages(): void
    {
        $this->assertSame('/ward/orders.php', Role::Nurse->currentNavigationPath('/ward/order.php'));
        $this->assertSame('/ward/new-order.php', Role::Nurse->currentNavigationPath('/ward/new-order.php'));
        $this->assertSame('/pharmacy/queue.php', Role::Pharmacist->currentNavigationPath('/pharmacy/order.php'));
        $this->assertSame('/admin/medications.php', Role::Admin->currentNavigationPath('/admin/stock.php'));
        $this->assertSame('/admin/medications.php', Role::Admin->currentNavigationPath('/admin/medication-edit.php'));
        $this->assertSame('/admin/users.php', Role::Admin->currentNavigationPath('/~user/pharmaflow/public/admin/user-edit.php'));
        $this->assertNull(Role::Nurse->currentNavigationPath('/change-password.php'));
        $this->assertNull(Role::Nurse->currentNavigationPath('/pharmacy/order.php'));
    }
}
