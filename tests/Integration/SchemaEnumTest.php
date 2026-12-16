<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use PharmaFlow\Database;
use PharmaFlow\Model\EquipmentType;
use PharmaFlow\Model\MedicationForm;
use PharmaFlow\Model\MovementType;
use PharmaFlow\Model\OrderEventKind;
use PharmaFlow\Model\OrderStatus;
use PharmaFlow\Model\Role;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Guards against drift between the PHP enums and the CHECK constraints in db/schema.sql,
 * and proves that DatabaseTestCase rebuilt and seeded pharmaflow_test.
 */
final class SchemaEnumTest extends DatabaseTestCase
{
    public static function enumConstraints(): iterable
    {
        yield 'users.role'           => ['users', 'role', Role::class];
        yield 'orders.status'        => ['orders', 'status', OrderStatus::class];
        yield 'order_events.status'  => ['order_events', 'status', OrderStatus::class];
        yield 'order_events.kind'    => ['order_events', 'kind', OrderEventKind::class];
        yield 'stock_movements.type' => ['stock_movements', 'type', MovementType::class];
        yield 'medications.form'     => ['medications', 'form', MedicationForm::class];
        yield 'medications.requires_equipment' => ['medications', 'requires_equipment', EquipmentType::class];
    }

    /** @param class-string<\BackedEnum> $enum */
    #[DataProvider('enumConstraints')]
    public function testEnumValuesMatchCheckConstraint(string $table, string $column, string $enum): void
    {
        $stmt = self::$pdo->prepare(
            'SELECT pg_get_constraintdef(c.oid)
               FROM pg_constraint c
               JOIN pg_class t ON t.oid = c.conrelid
              WHERE t.relname = :table AND c.conname = :name'
        );
        $stmt->execute(['table' => $table, 'name' => "{$table}_{$column}_check"]);
        $definition = $stmt->fetchColumn();
        $this->assertIsString($definition, "CHECK constraint {$table}_{$column}_check not found");

        preg_match_all("/'([^']+)'::text/", $definition, $matches);
        $inSchema = $matches[1];
        $inEnum = array_map(fn (\BackedEnum $case) => $case->value, $enum::cases());
        sort($inSchema);
        sort($inEnum);

        $this->assertSame($inSchema, $inEnum);
    }

    public function testSeedIsLoaded(): void
    {
        $this->assertSame(9, (int) self::$pdo->query('SELECT count(*) FROM wards')->fetchColumn());
        $this->assertGreaterThan(0, (int) self::$pdo->query('SELECT count(*) FROM medications')->fetchColumn());
        $this->assertGreaterThanOrEqual(1001, (int) self::$pdo->query('SELECT min(id) FROM orders')->fetchColumn());
    }

    public function testSharedConnectionPointsAtTestDatabase(): void
    {
        $this->assertSame('pharmaflow_test', Database::get()->query('SELECT current_database()')->fetchColumn());
        $this->assertSame('Europe/Lisbon', Database::get()->query('SHOW TIME ZONE')->fetchColumn());
    }

    /** A3: every ward has its shared department code (INTEGRATION_SPEC 3.1). */
    public function testWardsHaveTheSharedDepartmentCodes(): void
    {
        $rows = self::$pdo->query('SELECT name, unit_code FROM wards ORDER BY unit_code')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $this->assertSame([
            'Cardiology' => 'CARD', 'Emergency' => 'ED', 'ICU' => 'ICU', 'Internal Medicine' => 'IM',
            'Neurology' => 'NEURO', 'Oncology' => 'ONC', 'Orthopedics' => 'ORTH', 'Pediatrics' => 'PED',
            'Surgery' => 'SURG',
        ], $rows);
    }

    /** A3: exactly the five medications of INTEGRATION_SPEC 3.3 need an infusion pump. */
    public function testPumpMedicationsAreFlagged(): void
    {
        $names = self::$pdo->query(
            "SELECT name || ' ' || strength || ' ' || form FROM medications
              WHERE requires_equipment = 'infusion_pump' ORDER BY name"
        )->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertSame([
            'Ceftriaxone 1 g vial', 'Heparin 25,000 IU/5 ml vial', 'Insulin 100 IU/ml vial',
            'Sodium chloride 0.9% 500 ml bag', 'Vancomycin 1 g vial',
        ], $names);
    }

    public function testUnitCodesAreUniqueAndUpperCase(): void
    {
        $this->expectException(\PDOException::class);
        self::$pdo->exec("INSERT INTO wards (name, unit_code) VALUES ('Radiology', 'rad')");
    }

    /** A3: the seeded stock still equals the ledger, including the new Heparin and Insulin. */
    public function testSeedStockMatchesLedger(): void
    {
        $mismatches = self::$pdo->query(
            'SELECT m.id FROM medications m LEFT JOIN stock_movements s ON s.medication_id = m.id
              GROUP BY m.id HAVING m.current_stock <> COALESCE(SUM(s.quantity), 0)'
        )->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertSame([], $mismatches);
    }
}
