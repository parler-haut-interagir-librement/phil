<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Contract\CouponStore;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Domain\Terms;
use Phil\CouponsBundle\Infrastructure\Doctrine\CouponTables;
use Phil\CouponsBundle\Infrastructure\Doctrine\DbalCouponStore;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(DbalCouponStore::class)]
#[CoversClass(CouponTables::class)]
final class DbalCouponStoreTest extends CouponStoreContract
{
    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (CouponTables::configure(Schema::editor()->create(), $this->connection->getDatabasePlatform())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    #[Override]
    protected function store(): CouponStore
    {
        return new DbalCouponStore($this->connection);
    }

    public function testTheRowsHoldTheCountsTheLimitsAndTheTermsInJson(): void
    {
        $store = $this->store();
        $store->add(Shop::coupon(terms: new Terms(3, budget: Shop::cad(900), label: 'Été/hiver'), source: 'flyer'));
        $store->claim(Shop::redemption(cents: 250));

        $row = $this->connection->fetchAssociative('SELECT * FROM '.CouponTables::CODES);
        self::assertIsArray($row);
        self::assertSame('SPRING26', $row['code']);
        self::assertSame('spring', $row['offer']);
        self::assertSame('flyer', $row['source']);
        self::assertEquals(3, $row['max_uses']);
        self::assertEquals(900, $row['budget']);
        self::assertEquals(1, $row['uses']);
        self::assertEquals(250, $row['spent']);
        self::assertEquals(0, $row['archived']);
        self::assertSame('2026-12-05T10:00:00Z', $row['created_at']);
        self::assertIsString($row['terms']);
        self::assertStringContainsString('"label":"Été/hiver"', $row['terms']);

        $row = $this->connection->fetchAssociative('SELECT * FROM '.CouponTables::REDEMPTIONS);
        self::assertSame(['code' => 'SPRING26', 'order_ref' => 'order-1', 'customer' => 'member-1', 'discount' => 250, 'currency' => 'CAD', 'redeemed_at' => '2026-12-05T10:00:00Z'], $row);

        $store->add(Shop::coupon('ARCHIVED', archived: true));
        self::assertEquals(1, $this->connection->fetchOne('SELECT archived FROM '.CouponTables::CODES." WHERE code = 'ARCHIVED'"));
        $store->archive(Code::of('SPRING26'));
        self::assertEquals(1, $this->connection->fetchOne('SELECT archived FROM '.CouponTables::CODES." WHERE code = 'SPRING26'"));
        self::assertEquals(2, $this->connection->fetchOne('SELECT COUNT(*) FROM '.CouponTables::CODES));
    }

    public function testAnOfferIsKeptInJson(): void
    {
        $this->store()->addOffer(Offer::unlock('sponsors', ['ticket:sponsor']));

        self::assertSame('{"id":"sponsors","kind":"unlock","percent":0,"amount":null,"currency":null,"scopes":[],"unlocks":["ticket:sponsor"]}', $this->connection->fetchOne('SELECT offer FROM '.CouponTables::OFFERS));
    }

    public function testTwoSourcesCannotBeTheSame(): void
    {
        $this->store()->add(Shop::coupon(source: 'next-order:1'));
        $this->store()->add(Shop::coupon('NOSOURCE'));
        $this->store()->add(Shop::coupon('NOSOURC2'));

        $this->expectExceptionObject(InvalidCoupon::because('A coupon has the code OTHER123 or the source next-order:1 already.'));

        $this->store()->add(Shop::coupon('OTHER123', source: 'next-order:1'));
    }

    public function testTheRefusalOfACodeWithoutSource(): void
    {
        $this->store()->add(Shop::coupon());

        $this->expectExceptionObject(InvalidCoupon::because('A coupon has the code SPRING26 or the source - already.'));

        $this->store()->add(Shop::coupon());
    }

    public function testIntegersGivenAsTextAreRead(): void
    {
        $this->connection->executeStatement('DROP TABLE '.CouponTables::REDEMPTIONS);
        $this->connection->executeStatement('CREATE TABLE '.CouponTables::REDEMPTIONS.' (code TEXT, order_ref TEXT, customer TEXT, discount TEXT, currency TEXT, redeemed_at TEXT)');
        $this->connection->executeStatement('INSERT INTO '.CouponTables::REDEMPTIONS." VALUES ('SPRING26', 'order-1', NULL, '-0', 'CAD', '2026-12-05T10:00:00Z')");

        self::assertEquals(Shop::cad(0), $this->store()->redemption(Code::of('SPRING26'), 'order-1')?->discount);

        $this->connection->executeStatement('UPDATE '.CouponTables::REDEMPTIONS." SET discount = '1234567890123456789'");
        self::assertSame(1_234_567_890_123_456_789, $this->store()->redemption(Code::of('SPRING26'), 'order-1')?->discount->minorUnits);
    }

    #[TestWith(['12a'])]
    #[TestWith(['1.5'])]
    #[TestWith([' 12'])]
    #[TestWith(['12345678901234567890'])]
    #[TestWith(["12\n"])]
    public function testATextThatIsNotAnIntegerIsRefused(string $discount): void
    {
        $this->connection->executeStatement('DROP TABLE '.CouponTables::REDEMPTIONS);
        $this->connection->executeStatement('CREATE TABLE '.CouponTables::REDEMPTIONS.' (code TEXT, order_ref TEXT, customer TEXT, discount TEXT, currency TEXT, redeemed_at TEXT)');
        $this->connection->executeStatement('INSERT INTO '.CouponTables::REDEMPTIONS." VALUES ('SPRING26', 'order-1', NULL, ?, 'CAD', '2026-12-05T10:00:00Z')", [$discount]);

        $this->expectExceptionObject(InvalidCoupon::because('"discount" is not an integer.'));

        $this->store()->redemption(Code::of('SPRING26'), 'order-1');
    }

    public function testANullIntegerIsRefused(): void
    {
        $this->connection->executeStatement('DROP TABLE '.CouponTables::REDEMPTIONS);
        $this->connection->executeStatement('CREATE TABLE '.CouponTables::REDEMPTIONS.' (code TEXT, order_ref TEXT, customer TEXT, discount INTEGER, currency TEXT, redeemed_at TEXT)');
        $this->connection->executeStatement('INSERT INTO '.CouponTables::REDEMPTIONS." VALUES ('SPRING26', 'order-1', NULL, NULL, 'CAD', '2026-12-05T10:00:00Z')");

        $this->expectExceptionObject(InvalidCoupon::because('"discount" is not an integer.'));

        $this->store()->release('order-1');
    }

    #[TestWith(['12', 'the row is not a JSON object.'])]
    #[TestWith(['{"id": 1}', '"id" is not text.'])]
    public function testABrokenOfferIsRefused(string $json, string $reason): void
    {
        $this->connection->insert(CouponTables::OFFERS, ['id' => 'spring', 'offer' => $json]);

        $this->expectExceptionObject(InvalidCoupon::because($reason));

        $this->store()->offer('spring');
    }

    public function testAnOfferThatIsNotTextIsRefused(): void
    {
        $this->connection->executeStatement('DROP TABLE '.CouponTables::OFFERS);
        $this->connection->executeStatement('CREATE TABLE '.CouponTables::OFFERS.' (id TEXT, offer INTEGER)');
        $this->connection->executeStatement('INSERT INTO '.CouponTables::OFFERS." VALUES ('spring', 12)");

        $this->expectExceptionObject(InvalidCoupon::because('the row is not text.'));

        $this->store()->offer('spring');
    }

    public function testABrokenCouponIsRefused(): void
    {
        $this->store()->add(Shop::coupon());
        $this->connection->executeStatement('UPDATE '.CouponTables::CODES." SET created_at = 'yesterday'");

        $this->expectExceptionObject(InvalidCoupon::because('"created_at" is not a date.'));

        $this->store()->find(Code::of('SPRING26'));
    }

    public function testAFailedClaimLeavesNothingCounted(): void
    {
        $this->store()->add(Shop::coupon());
        $this->connection->executeStatement('CREATE TRIGGER refuse BEFORE INSERT ON '.CouponTables::REDEMPTIONS." BEGIN SELECT RAISE(ABORT, 'refused'); END");

        try {
            $this->store()->claim(Shop::redemption());
            self::fail('The failure went unnoticed.');
        } catch (Exception) {
        }

        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame(0, $this->store()->find(Code::of('SPRING26'))?->uses);
    }

    public function testTheSameCustomerClaimingAtTheSameMomentCountsOnce(): void
    {
        $this->store()->add(Shop::coupon(terms: new Terms(oncePerCustomer: true)));
        // The row another order of the same customer took between the reading of the uses and the claim.
        $this->connection->insert(CouponTables::CUSTOMER_USES, ['code' => 'SPRING26', 'customer' => 'member-1', 'order_ref' => 'order-0']);

        self::assertFalse($this->store()->claim(Shop::redemption()));
        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame(0, $this->store()->find(Code::of('SPRING26'))?->uses);
        self::assertNull($this->store()->redemption(Code::of('SPRING26'), 'order-1'));
    }

    public function testTheSameOrderClaimingAtTheSameMomentCountsOnce(): void
    {
        $this->store()->add(Shop::coupon());
        $this->connection->executeStatement('CREATE TRIGGER rival BEFORE INSERT ON '.CouponTables::REDEMPTIONS
            ." WHEN NEW.order_ref = 'order-1' BEGIN INSERT INTO ".CouponTables::REDEMPTIONS
            ." VALUES ('SPRING26', 'order-1', NULL, 0, 'CAD', '2026-12-05T10:00:00Z'); END");

        self::assertFalse($this->store()->claim(Shop::redemption()));
        self::assertSame(0, $this->store()->find(Code::of('SPRING26'))?->uses);
    }

    public function testACustomerOfACodeOncePerCustomerIsKeptWithTheOrder(): void
    {
        $this->store()->add(Shop::coupon(terms: new Terms(oncePerCustomer: true)));
        $this->store()->claim(Shop::redemption(order: 'order-2', customer: 'member-2'));
        $this->store()->claim(Shop::redemption());

        self::assertSame([['code' => 'SPRING26', 'customer' => 'member-1', 'order_ref' => 'order-1'], ['code' => 'SPRING26', 'customer' => 'member-2', 'order_ref' => 'order-2']], $this->connection->fetchAllAssociative('SELECT * FROM '.CouponTables::CUSTOMER_USES.' ORDER BY customer'));
        $terms = $this->connection->fetchOne('SELECT terms FROM '.CouponTables::CODES);
        self::assertIsString($terms);
        self::assertStringContainsString('"once_per_customer":true', $terms);

        $this->store()->release('order-1');

        self::assertSame([['code' => 'SPRING26', 'customer' => 'member-2', 'order_ref' => 'order-2']], $this->connection->fetchAllAssociative('SELECT * FROM '.CouponTables::CUSTOMER_USES));
    }

    public function testAFailedReleaseGivesNothingBack(): void
    {
        $this->store()->add(Shop::coupon());
        $this->store()->claim(Shop::redemption());
        $this->connection->executeStatement('CREATE TRIGGER refuse BEFORE DELETE ON '.CouponTables::REDEMPTIONS." BEGIN SELECT RAISE(ABORT, 'refused'); END");

        try {
            $this->store()->release('order-1');
            self::fail('The failure went unnoticed.');
        } catch (Exception) {
        }

        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame(1, $this->store()->find(Code::of('SPRING26'))?->uses);
    }

    public function testTheTablesAreAddedOnce(): void
    {
        $schema = CouponTables::configure(Schema::editor()->create(), new SQLitePlatform());

        self::assertSame($schema->getTables(), CouponTables::configure($schema)->getTables());

        $codes = $schema->getTable(CouponTables::CODES);
        self::assertSame(['code', 'offer', 'source', 'max_uses', 'budget', 'uses', 'spent', 'archived', 'created_at', 'terms'], $this->names($codes->getColumns()));
        self::assertSame(IndexType::UNIQUE, $codes->getIndex('uniq_phil_coupons_source')->getType());
        self::assertSame(['source'], $this->columns($codes->getIndex('uniq_phil_coupons_source')));
        self::assertSame(['offer'], $this->columns($codes->getIndex('idx_phil_coupons_offer')));
        self::assertSame(32, $codes->getColumn('code')->getLength());
        self::assertSame(64, $codes->getColumn('offer')->getLength());
        self::assertSame(160, $codes->getColumn('source')->getLength());
        self::assertSame(20, $codes->getColumn('created_at')->getLength());
        self::assertFalse($codes->getColumn('source')->getNotnull());
        self::assertFalse($codes->getColumn('max_uses')->getNotnull());
        self::assertFalse($codes->getColumn('budget')->getNotnull());
        self::assertTrue($codes->getColumn('uses')->getNotnull());
        self::assertTrue($codes->getColumn('code')->getNotnull());
        self::assertTrue($codes->getColumn('offer')->getNotnull());
        self::assertTrue($codes->getColumn('created_at')->getNotnull());
        self::assertSame(Types::BIGINT, $codes->getColumn('budget')->getTypeName());
        self::assertSame(Types::BIGINT, $codes->getColumn('spent')->getTypeName());
        self::assertSame(Types::INTEGER, $codes->getColumn('uses')->getTypeName());
        self::assertSame(Types::SMALLINT, $codes->getColumn('archived')->getTypeName());
        self::assertSame(Types::TEXT, $codes->getColumn('terms')->getTypeName());
        self::assertNull($codes->getColumn('code')->getCollation());

        $offers = $schema->getTable(CouponTables::OFFERS);
        self::assertSame(['id', 'offer'], $this->names($offers->getColumns()));
        self::assertSame(64, $offers->getColumn('id')->getLength());

        $redemptions = $schema->getTable(CouponTables::REDEMPTIONS);
        self::assertSame(['code', 'order_ref', 'customer', 'discount', 'currency', 'redeemed_at'], $this->names($redemptions->getColumns()));
        self::assertSame(['order_ref'], $this->columns($redemptions->getIndex('idx_phil_coupons_order')));
        self::assertSame(32, $redemptions->getColumn('code')->getLength());
        self::assertSame(128, $redemptions->getColumn('order_ref')->getLength());
        self::assertTrue($redemptions->getColumn('currency')->getNotnull());
        self::assertSame(128, $redemptions->getColumn('customer')->getLength());
        self::assertSame(3, $redemptions->getColumn('currency')->getLength());
        self::assertSame(Types::BIGINT, $redemptions->getColumn('discount')->getTypeName());
        self::assertSame(20, $redemptions->getColumn('redeemed_at')->getLength());
        self::assertFalse($redemptions->getColumn('customer')->getNotnull());

        $customers = $schema->getTable(CouponTables::CUSTOMER_USES);
        self::assertSame(['code', 'customer', 'order_ref'], $this->names($customers->getColumns()));
        self::assertSame(['code', 'customer'], array_map(static fn (UnqualifiedName $name): string => $name->toString(), $customers->getPrimaryKeyConstraint()?->getColumnNames() ?? []));
        self::assertSame(['order_ref'], $this->columns($customers->getIndex('idx_phil_coupons_customer_order')));
        self::assertSame(32, $customers->getColumn('code')->getLength());
        self::assertSame(128, $customers->getColumn('customer')->getLength());
        self::assertSame(128, $customers->getColumn('order_ref')->getLength());
        self::assertTrue($customers->getColumn('customer')->getNotnull());

        $deliveries = $schema->getTable(CouponTables::DELIVERIES);
        self::assertSame(['code', 'sent_at'], $this->names($deliveries->getColumns()));
        self::assertSame(['code'], array_map(static fn (UnqualifiedName $name): string => $name->toString(), $deliveries->getPrimaryKeyConstraint()?->getColumnNames() ?? []));
        self::assertSame([32, 20], [$deliveries->getColumn('code')->getLength(), $deliveries->getColumn('sent_at')->getLength()]);
    }

    public function testEachMissingTableIsAdded(): void
    {
        $full = CouponTables::configure(Schema::editor()->create());

        foreach ([CouponTables::OFFERS, CouponTables::CODES, CouponTables::REDEMPTIONS, CouponTables::CUSTOMER_USES, CouponTables::DELIVERIES] as $table) {
            $schema = $full->edit()->dropTableByUnquotedName($table)->create();
            self::assertFalse($schema->hasTable($table));
            self::assertTrue(CouponTables::configure($schema)->hasTable($table));
        }
    }

    public function testMySqlComparesTheTextColumnsByteByByte(): void
    {
        $schema = CouponTables::configure(Schema::editor()->create(), new MySQLPlatform());

        foreach ([CouponTables::CODES => 'code', CouponTables::OFFERS => 'id', CouponTables::REDEMPTIONS => 'order_ref', CouponTables::CUSTOMER_USES => 'customer', CouponTables::DELIVERIES => 'code'] as $table => $column) {
            self::assertSame('utf8mb4_bin', $schema->getTable($table)->getColumn($column)->getCollation());
            self::assertSame('utf8mb4', $schema->getTable($table)->getColumn($column)->getCharset());
        }
    }

    /**
     * @param list<Column> $columns
     *
     * @return list<string>
     */
    private function names(array $columns): array
    {
        return array_map(static fn (Column $column): string => $column->getObjectName()->toString(), $columns);
    }

    /**
     * @return list<string>
     */
    private function columns(Index $index): array
    {
        return array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $index->getIndexedColumns());
    }
}
