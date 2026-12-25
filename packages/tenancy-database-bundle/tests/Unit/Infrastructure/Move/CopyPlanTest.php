<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Unit\Infrastructure\Move;

use Phil\TenancyDatabaseBundle\Domain\Exception\TenantNotCopyable;
use Phil\TenancyDatabaseBundle\Infrastructure\Move\CopyPlan;
use Phil\TenancyDatabaseBundle\Infrastructure\Move\CopyTable;
use Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\Dependencies\Gamma;
use Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\Sqlite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CopyPlan::class)]
#[CoversClass(CopyTable::class)]
#[CoversClass(TenantNotCopyable::class)]
final class CopyPlanTest extends TestCase
{
    public function testTheTablesOfATenantInTheOrderTheirRowsCanBeInserted(): void
    {
        $plan = CopyPlan::of(Sqlite::entityManager(\dirname(__DIR__, 2).'/Fixture/Plan'));

        self::assertSame([
            ['shop', 'tenant_ref = ?', ['id'], 'shop', 'id'],
            ['tag', 'tenant_ref = ?', ['code'], null, null],
            ['b_order', 'tenant_ref = ?', ['id'], 'b_order', 'id'],
            ['a_payment', 'tenant_ref = ?', ['id'], 'a_payment', 'id'],
            ['kiosk', 'id IN (SELECT id FROM shop WHERE tenant_ref = ?)', ['id'], null, null],
            ['a_pop_up', 'id IN (SELECT id FROM shop WHERE tenant_ref = ?)', ['id'], null, null],
            ['b_order_tag', 'order_id IN (SELECT id FROM b_order WHERE tenant_ref = ?)', ['order_id', 'tag_id'], null, null],
            ['kiosk_tag', 'kiosk_id IN (SELECT id FROM shop WHERE tenant_ref = ?)', ['kiosk_id', 'tag_id'], null, null],
        ], array_map(static fn (CopyTable $table): array => [$table->table, $table->where, $table->orderBy, $table->keyTable, $table->key], $plan));
    }

    public function testAMappedSuperclassAndAnEmbeddableHaveNoTableOfTheirOwn(): void
    {
        $plan = CopyPlan::of(Sqlite::entityManager(\dirname(__DIR__, 2).'/Fixture/Inherited'));

        self::assertSame([['memo', 'tenant_ref = ?', ['id'], 'memo', 'id']], array_map(static fn (CopyTable $table): array => [$table->table, $table->where, $table->orderBy, $table->keyTable, $table->key], $plan));
    }

    public function testTheTablesOfTheSubclassesOfALevelAreInTheOrderOfTheirNames(): void
    {
        $plan = CopyPlan::of(Sqlite::entityManager(\dirname(__DIR__, 2).'/Fixture/Siblings'));

        self::assertSame(['vehicle', 'bike', 'truck'], array_map(static fn (CopyTable $table): string => $table->table, $plan));
    }

    public function testATableWaitsForEveryTableItReferences(): void
    {
        $plan = CopyPlan::of(Sqlite::entityManager(\dirname(__DIR__, 2).'/Fixture/Dependencies'));

        self::assertSame(['gamma', 'zeta', 'beta', 'a_line'], array_map(static fn (CopyTable $table): string => $table->table, $plan));
    }

    public function testTheStatementsOfATable(): void
    {
        $table = new CopyTable('kiosk', 'id IN (SELECT id FROM shop WHERE tenant_ref = ?)', ['id', 'position']);

        self::assertSame('SELECT * FROM kiosk WHERE id IN (SELECT id FROM shop WHERE tenant_ref = ?) ORDER BY id, position', $table->select());
        self::assertSame('SELECT * FROM kiosk WHERE id IN (SELECT id FROM shop WHERE tenant_ref = ?) ORDER BY id, position FOR UPDATE', $table->selectForUpdate());
        self::assertSame('SELECT id, position FROM kiosk WHERE id IN (SELECT id FROM shop WHERE tenant_ref = ?)', $table->selectKeys());
        self::assertSame('SELECT COUNT(*) FROM kiosk WHERE id IN (SELECT id FROM shop WHERE tenant_ref = ?)', $table->count());
        self::assertSame('DELETE FROM kiosk WHERE id IN (SELECT id FROM shop WHERE tenant_ref = ?)', $table->delete());
    }

    public function testTheTablesOutsideTheTenantWhoseRowsReferenceItsOwn(): void
    {
        $entityManager = Sqlite::entityManager(\dirname(__DIR__, 2).'/Fixture/Unreached');
        $plan = CopyPlan::of($entityManager);

        self::assertSame(['order', 'Online_Sale'], array_map(static fn (CopyTable $table): string => $table->name, $plan));
        self::assertSame(['campaign_sale', 'parcel', 'Receipt', 'signed_receipt'], CopyPlan::unreached($entityManager, $plan, $entityManager->getConnection()), 'Without a table in the database, those of the mapping.');
    }

    public function testATableOutsideTheMappingWithAForeignKeyToTheTenant(): void
    {
        $entityManager = Sqlite::entityManager(\dirname(__DIR__, 2).'/Fixture/Unreached');
        $connection = $entityManager->getConnection();
        $connection->executeStatement('CREATE TABLE "region" (code VARCHAR(255) PRIMARY KEY)');
        $connection->executeStatement('CREATE TABLE "order" (id INTEGER PRIMARY KEY, region_id VARCHAR(255) REFERENCES region (code))');
        $connection->executeStatement('CREATE TABLE "ONLINE_SALE" (id INTEGER PRIMARY KEY REFERENCES "order" (id))');
        $connection->executeStatement('CREATE TABLE legacy_note (id INTEGER PRIMARY KEY, sale_id INTEGER REFERENCES "ORDER" (id) ON DELETE CASCADE)');
        $connection->executeStatement('CREATE TABLE legacy_region (id INTEGER PRIMARY KEY, region_id VARCHAR(255) REFERENCES region (code))');

        self::assertSame(['campaign_sale', 'legacy_note', 'parcel', 'Receipt', 'signed_receipt'], CopyPlan::unreached($entityManager, CopyPlan::of($entityManager), $connection));
    }

    public function testNoTableIsOutsideAPlanThatHoldsEveryReferenceToTheTenant(): void
    {
        $entityManager = Sqlite::entityManager(\dirname(__DIR__, 2).'/Fixture/Plan');

        self::assertSame([], CopyPlan::unreached($entityManager, CopyPlan::of($entityManager), $entityManager->getConnection()));
    }

    public function testTheNameOfATableAfterItsSchema(): void
    {
        $entityManager = Sqlite::entityManager(\dirname(__DIR__, 2).'/Fixture/Dependencies');
        $entityManager->getMetadataFactory()->getMetadataFor(Gamma::class)->setPrimaryTable(['name' => 'gamma', 'schema' => 'sales']);

        self::assertContains('sales.gamma', array_map(static fn (CopyTable $table): string => $table->name, CopyPlan::of($entityManager)));
    }

    public function testTablesThatReferenceEachOtherCannotBeOrdered(): void
    {
        $this->expectException(TenantNotCopyable::class);
        $this->expectExceptionMessageIsOrContains('The tenant-scoped tables egg, hen reference each other: a move cannot order their rows.');

        CopyPlan::of(Sqlite::entityManager(\dirname(__DIR__, 2).'/Fixture/Cycle'));
    }

    public function testATableReachedThroughAKeyOfSeveralColumnsIsRefused(): void
    {
        $this->expectException(TenantNotCopyable::class);
        $this->expectExceptionMessageIsOrContains('The table line_link reaches its tenant through a key of several columns: a move copies a table reached through one column only.');

        CopyPlan::of(Sqlite::entityManager(\dirname(__DIR__, 2).'/Fixture/Composite'));
    }

    public function testAJoinTableOfOneColumnOnAKeyOfSeveralIsRefused(): void
    {
        $this->expectException(TenantNotCopyable::class);
        $this->expectExceptionMessageIsOrContains('The table pair_mark reaches its tenant through a key of several columns');

        CopyPlan::of(Sqlite::entityManager(\dirname(__DIR__, 2).'/Fixture/Partial'));
    }
}
