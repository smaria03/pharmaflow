<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Model;

use PharmaFlow\Model\ActiveFilter;
use PharmaFlow\Model\CatalogFilter;
use PharmaFlow\Model\Medication;
use PharmaFlow\Model\Role;
use PharmaFlow\Model\StockFilter;
use PharmaFlow\Model\User;
use PharmaFlow\Model\UserFilter;
use PHPUnit\Framework\TestCase;

/** S4, S5: search and filters, their URL parameters, and the safe way back to the list as it was left. */
final class ListFilterTest extends TestCase
{
    private static function medication(string $name, int $stock, int $min, bool $active = true): Medication
    {
        return new Medication(1, $name, '500 mg', 'tablet', $min, $stock, $active);
    }

    private static function user(string $username, Role $role, ?int $wardId, bool $active = true): User
    {
        return new User(1, $username, 'hash', $role, $wardId, $wardId === null ? null : "Ward $wardId", $active, false, 1);
    }

    public function testSearchIsTrimmedCaseInsensitiveAndMatchesAnyPartOfTheName(): void
    {
        $filter = CatalogFilter::fromQuery(['q' => "  AMOX \u{00A0}"]);
        $this->assertSame('AMOX', $filter->search);
        $this->assertTrue($filter->matches(self::medication('Amoxicillin', 12, 50)));
        $this->assertTrue($filter->matches(self::medication('Co-amoxiclav', 12, 50)));
        $this->assertFalse($filter->matches(self::medication('Paracetamol', 12, 50)));
        $this->assertSame(100, mb_strlen(CatalogFilter::fromQuery(['q' => str_repeat('é', 150)])->search));
    }

    public function testStockFilterListsActiveLowOrOutAndEveryInactive(): void
    {
        $low = self::medication('A', 12, 50);
        $out = self::medication('B', 0, 20);
        $ok = self::medication('C', 460, 100);
        $inactive = self::medication('D', 0, 0, false);
        $inactiveStocked = self::medication('E', 300, 10, false);
        $pick = static fn (StockFilter $s): array => array_keys(array_filter(
            ['low' => $low, 'out' => $out, 'ok' => $ok, 'inactive' => $inactive, 'inactiveStocked' => $inactiveStocked],
            static fn (Medication $m): bool => (new CatalogFilter('', $s))->matches($m),
        ));
        $this->assertSame(['low', 'out', 'ok', 'inactive', 'inactiveStocked'], $pick(StockFilter::All));
        $this->assertSame(['ok'], $pick(StockFilter::InStock), 'UX review #30: active only, like Low and Out');
        $this->assertSame(['low'], $pick(StockFilter::Low));
        $this->assertSame(['out'], $pick(StockFilter::OutOfStock), 'inactive at 0 is not "Out of stock" (as in S3)');
        $this->assertSame(['inactive', 'inactiveStocked'], $pick(StockFilter::Inactive));
    }

    /** UX review #30: every status shown as a badge can be filtered on, in this order. */
    public function testStockFilterOptionsMatchTheBadges(): void
    {
        $this->assertSame(['All', 'In stock', 'Low', 'Out of stock', 'Inactive'],
            array_map(static fn (StockFilter $s): string => $s->label(), StockFilter::cases()));
    }

    public function testUnknownOrMalformedValuesCountAsAll(): void
    {
        $this->assertSame(StockFilter::All, CatalogFilter::fromQuery(['status' => 'nonsense'])->status);
        $this->assertSame('', CatalogFilter::fromQuery(['q' => ['array']])->search);
        $users = UserFilter::fromQuery(['role' => 'boss', 'ward' => 'x', 'status' => 'maybe']);
        $this->assertNull($users->role);
        $this->assertNull($users->wardId);
        $this->assertSame(ActiveFilter::All, $users->status);
    }

    public function testUserFiltersCombine(): void
    {
        $filter = UserFilter::fromQuery(['q' => 'ICU', 'role' => 'nurse', 'ward' => '3', 'status' => 'active']);
        $this->assertTrue($filter->matches(self::user('nurse.icu03', Role::Nurse, 3)));
        $this->assertFalse($filter->matches(self::user('nurse.icu03', Role::Nurse, 3, false)));
        $this->assertFalse($filter->matches(self::user('nurse.icu04', Role::Nurse, 4)));
        $this->assertFalse($filter->matches(self::user('pharm.icu', Role::Pharmacist, null)));
        $this->assertTrue(UserFilter::fromQuery(['ward' => '2'])->matches(self::user('nurse.sur02', Role::Nurse, 2)));
        $this->assertFalse(UserFilter::fromQuery(['ward' => '2'])->matches(self::user('pharm.01', Role::Pharmacist, null)));
    }

    public function testListPathKeepsOnlyNonDefaultParameters(): void
    {
        $this->assertSame('/admin/medications.php', (new CatalogFilter())->listPath(1));
        $this->assertSame('/admin/medications.php?q=amox&status=low&page=2',
            (new CatalogFilter('amox', StockFilter::Low))->listPath(2));
        $this->assertSame('/admin/users.php?q=a+b&role=nurse&ward=3&status=inactive',
            UserFilter::fromQuery(['q' => 'a b', 'role' => 'nurse', 'ward' => '3', 'status' => 'inactive'])->listPath(1));
    }

    /** Approved default 3: the edit page goes back to the list as it was left, never to a free URL. */
    public function testListPathFromAnUntrustedValueIsAlwaysTheSameListPage(): void
    {
        $this->assertSame('/admin/medications.php?q=amox&page=2', CatalogFilter::listPathFrom('q=amox&page=2'));
        $this->assertSame('/admin/medications.php', CatalogFilter::listPathFrom('https://evil.example/'));
        $this->assertSame('/admin/medications.php', CatalogFilter::listPathFrom('//evil.example'));
        $this->assertSame('/admin/medications.php', CatalogFilter::listPathFrom('next=/admin/users.php&page=abc'));
        $this->assertSame('/admin/users.php?status=inactive', UserFilter::listPathFrom('status=inactive&evil=1'));
        $this->assertSame('/admin/users.php', UserFilter::listPathFrom(''));
    }
}
