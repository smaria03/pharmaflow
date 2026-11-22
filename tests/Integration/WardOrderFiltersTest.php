<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use PharmaFlow\Model\OrderSummary;
use PharmaFlow\Model\User;
use PharmaFlow\Model\WardOrderFilter;
use PharmaFlow\Repository\UserRepository;
use PharmaFlow\Service\OrderService;

/**
 * S6: filters on My ward's orders, within the M5 scope (own ward; open, or finished in the last 7 days).
 * Seed: ward 1 (nurse.im01) has 1006 (submitted, urgent) and 1001 (sent); ward 2 (nurse.sur02) has 1004
 * (submitted) and 1007 (closed a day ago).
 */
final class WardOrderFiltersTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        static::reloadDatabase();   // tests add and age orders
    }

    /** @param array<string, string> $query */
    private function ids(int $userId, array $query): array
    {
        $nurse = (new UserRepository(self::$pdo))->findById($userId) ?? self::fail("user $userId missing");
        $orders = (new OrderService())->wardOrders($nurse, WardOrderFilter::fromQuery($query));
        return array_map(static fn (OrderSummary $o): int => $o->id, $orders);
    }

    public function testStatusGroupsAndUrgentOnly(): void
    {
        $this->assertSame([1006, 1001], $this->ids(4, []));
        $this->assertSame([1006], $this->ids(4, ['status' => 'open']));
        $this->assertSame([1001], $this->ids(4, ['status' => 'sent']));
        $this->assertSame([], $this->ids(4, ['status' => 'closed']));
        $this->assertSame([1006], $this->ids(4, ['urgent' => '1']));
        $this->assertSame([], $this->ids(4, ['status' => 'sent', 'urgent' => '1']));
        $this->assertSame([1007], $this->ids(5, ['status' => 'closed']), 'own ward only: nurse.sur02 sees 1007');
    }

    public function testFinishedOrdersOlderThanSevenDaysStayOutOfScope(): void
    {
        self::$pdo->exec("UPDATE orders SET updated_at = now() - interval '10 days' WHERE id = 1007");
        $this->assertSame([], $this->ids(5, ['status' => 'closed']));
    }

    /** The list is capped at 50 rows: filtering after the cap would lose older matching orders. */
    public function testTheRowLimitAppliesAfterFiltering(): void
    {
        self::$pdo->exec("INSERT INTO orders (ward_id, created_by, status, created_at, updated_at)
                          SELECT 1, 4, 'submitted', now() - interval '1 minute', now() FROM generate_series(1, 60)");
        $this->assertNotContains(1001, $this->ids(4, []), 'unfiltered, the 50 newest crowd 1001 out');
        $this->assertSame([1001], $this->ids(4, ['status' => 'sent']));
    }
}
