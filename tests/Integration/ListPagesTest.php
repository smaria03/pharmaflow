<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use PharmaFlow\Model\CatalogFilter;
use PharmaFlow\Model\Medication;
use PharmaFlow\Model\Page;
use PharmaFlow\Model\StockFilter;
use PharmaFlow\Model\User;
use PharmaFlow\Model\UserFilter;
use PharmaFlow\Repository\UserRepository;
use PharmaFlow\Service\MedicationService;
use PharmaFlow\Service\UserService;

/**
 * S4 (catalog) and S5 (user accounts): search, filters and pages on the seed data.
 * Seed catalog: 14 medications; Out: Ceftriaxone; Low: Amoxicillin, Furosemide; Ranitidine inactive.
 * Seed users: 9; nurse.ort05 inactive; nurse.sur02 is the only Surgery nurse.
 */
final class ListPagesTest extends DatabaseTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = (new UserRepository(self::$pdo))->findById(1) ?? self::fail('admin.01 missing');
    }

    /** @return list<string> */
    private static function names(Page $page): array
    {
        return array_map(static fn (Medication $m): string => $m->name, $page->items);
    }

    /** @return list<string> */
    private static function usernames(Page $page): array
    {
        return array_map(static fn (User $u): string => $u->username, $page->items);
    }

    public function testCatalogPagesContinueTheS3OrderAndTheCountIgnoresFilters(): void
    {
        $service = new MedicationService();
        $all = array_map(static fn (Medication $m): string => $m->name, $service->catalog($this->admin));

        $first = $service->catalogPage($this->admin, new CatalogFilter(), 1);
        $second = $service->catalogPage($this->admin, new CatalogFilter(), 2);
        $this->assertSame(16, $first->page->total);   // A3: + Heparin, Insulin
        $this->assertCount(10, $first->page->items);
        $this->assertSame($all, [...self::names($first->page), ...self::names($second->page)]);
        $this->assertSame('Ranitidine', self::names($second->page)[5], 'inactive last, on the last page');

        foreach ([new CatalogFilter('zzz'), new CatalogFilter('', StockFilter::Inactive)] as $filter) {
            $this->assertSame(3, $service->catalogPage($this->admin, $filter, 1)->warningCount, 'whole catalog');
        }
        $this->assertSame(3, $second->warningCount);
    }

    public function testCatalogSearchAndStockFilters(): void
    {
        $service = new MedicationService();
        $names = fn (CatalogFilter $f): array => self::names($service->catalogPage($this->admin, $f, 1)->page);

        $this->assertSame(['Amoxicillin', 'Amoxicillin + clavulanic acid'], $names(new CatalogFilter('AMOX')));
        $this->assertSame(['Amoxicillin', 'Furosemide'], $names(new CatalogFilter('', StockFilter::Low)));
        $this->assertSame(['Ceftriaxone'], $names(new CatalogFilter('', StockFilter::OutOfStock)));
        $inStock = $service->catalogPage($this->admin, new CatalogFilter('', StockFilter::InStock), 1)->page;   // #30
        $this->assertSame(12, $inStock->total, 'the 12 active medications at or above their minimum');
        $this->assertNotContains('Ranitidine', self::names($inStock));
        $this->assertSame(['Ranitidine'], $names(new CatalogFilter('', StockFilter::Inactive)));
        $this->assertSame(['Amoxicillin'], $names(new CatalogFilter('amox', StockFilter::Low)));
        $this->assertSame([], $names(new CatalogFilter('zzz')));
    }

    public function testUserPagesKeepTheOrderAcrossPages(): void
    {
        $service = new UserService();
        foreach (['pharm.z01', 'pharm.z02', 'pharm.z03', 'pharm.z04'] as $username) {   // 9 seed + 4 = 13
            $service->create($this->admin, $username, 'pharmacist', null);
        }
        $all = array_map(static fn (User $u): string => $u->username, $service->accounts($this->admin));

        $first = $service->accountsPage($this->admin, new UserFilter(), 1);
        $second = $service->accountsPage($this->admin, new UserFilter(), 2);
        $this->assertSame(13, $first->page->total);
        $this->assertSame($all, [...self::usernames($first->page), ...self::usernames($second->page)]);
        $this->assertSame('nurse.ort05', self::usernames($second->page)[2], 'inactive last');
        $this->assertNotEmpty($first->wards, 'the ward filter options come with the page');
        self::reloadDatabase();   // the other tests here expect the seed's 9 accounts
    }

    public function testUserSearchAndFilters(): void
    {
        $service = new UserService();
        $names = fn (array $query): array => self::usernames(
            $service->accountsPage($this->admin, UserFilter::fromQuery($query), 1)->page,
        );

        $this->assertSame(['nurse.icu03'], $names(['q' => 'ICU']));
        $this->assertSame(['pharm.01', 'pharm.04'], $names(['role' => 'pharmacist']));
        $this->assertSame(['nurse.sur02'], $names(['ward' => '2']));
        $this->assertSame(['nurse.ort05'], $names(['status' => 'inactive']));
        $this->assertSame([], $names(['role' => 'pharmacist', 'ward' => '2']), 'a ward lists nurses only');
        $this->assertCount(9, $service->accountsPage($this->admin, UserFilter::fromQuery(['ward' => '999']), 1)->page->items,
            'an unknown ward counts as All');
    }
}
