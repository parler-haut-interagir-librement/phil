<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Dbal\DbalExpiryStore;
use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use Phil\ContentExpiry\Tests\Unit\Store\ExpiryStoreTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use UnexpectedValueException;

#[CoversClass(DbalExpiryStore::class)]
#[CoversClass(ExpiryRecord::class)]
final class SqliteExpiryStoreTest extends ExpiryStoreTestCase
{
    private ?Connection $connection = null;

    #[Override]
    protected function store(): ExpiryStore
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $store = new DbalExpiryStore($this->connection);
        $this->connection->createSchemaManager()->createSchemaObjects($store->configureSchema(Schema::editor()->create()));

        return $store;
    }

    public function testATableAlreadyThereIsLeftAlone(): void
    {
        $this->store();
        self::assertInstanceOf(Connection::class, $this->connection);
        $store = new DbalExpiryStore($this->connection);
        $schema = $store->configureSchema(Schema::editor()->create());

        self::assertTrue($schema->hasTable('phil_content_expiry'));
        self::assertSame($schema, $store->configureSchema($schema));
    }

    #[TestWith(['a'])]
    #[TestWith(['_a1'])]
    #[TestWith(['aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'])]
    public function testATableIsNamedByTheApplication(string $table): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $store = new DbalExpiryStore($connection, $table);
        $connection->createSchemaManager()->createSchemaObjects($store->configureSchema(Schema::editor()->create()));
        $store->save(new ExpiryRecord(World::page(), reviewer: 'ada'));
        $store->forget('ada');

        self::assertSame(2, $connection->fetchOne('SELECT revision FROM '.$table));
    }

    #[TestWith([''])]
    #[TestWith(['1a'])]
    #[TestWith(['A'])]
    #[TestWith(["a\n"])]
    #[TestWith(['a b'])]
    #[TestWith(['-a'])]
    #[TestWith(['aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'])]
    public function testATableNameNeverReachesAStatementUnchecked(string $table): void
    {
        $this->expectExceptionObject(InvalidExpiry::because('A table name is up to 50 lowercase letters, digits or "_", not starting with a digit.'));

        new DbalExpiryStore(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $table);
    }

    /**
     * PostgreSQL refuses a null byte, and MySQL would find the person without the last space.
     */
    #[TestWith(["ada\0"])]
    #[TestWith(['ada '])]
    public function testAnIdentifierThatCannotBeKeptIsNotLookedUp(string $actor): void
    {
        $withoutATable = new DbalExpiryStore(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        $withoutATable->forget($actor);

        self::assertSame([], $withoutATable->ofPerson($actor));
    }

    /**
     * Some drivers give a number as a text.
     */
    public function testANumberReadAsATextIsANumber(): void
    {
        $store = $this->store();
        self::assertNotNull($this->connection);
        $store->save(new ExpiryRecord(World::page()));
        $this->connection->executeStatement('ALTER TABLE phil_content_expiry DROP COLUMN verified_version');
        $this->connection->executeStatement("ALTER TABLE phil_content_expiry ADD COLUMN verified_version BLOB DEFAULT '7'");

        self::assertSame(7, $store->find(World::page())?->verifiedVersion);
    }

    /**
     * What a migration writes.
     */
    public function testTheTableHoldsTheLongestValuesAccepted(): void
    {
        $table = new DbalExpiryStore(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), 'expiry')->configureSchema(Schema::editor()->create())->getTable('expiry');
        $columns = [];

        foreach ($table->getColumns() as $column) {
            $columns[$column->getObjectName()->toString()] = [$column->getLength(), $column->getNotnull()];
        }

        self::assertSame([
            'kind' => [64, true],
            'content_id' => [64, true],
            'locale' => [6, true],
            'revision' => [null, true],
            'tracked_at' => [null, false],
            'reviewer' => [128, false],
            'review_every_days' => [null, false],
            'verified_at' => [null, false],
            'verified_by' => [128, false],
            'verified_version' => [null, false],
            'remind_at' => [null, false],
            'next_review_at' => [null, false],
            'reminded' => [null, true],
            'visible_from' => [null, false],
            'expires_at' => [null, false],
            'expiry_action' => [64, false],
            'expiry_target' => [191, false],
            'expired_at' => [null, false],
            'closed_at' => [null, false],
            'closure' => [32, false],
            'blocked_reason' => [500, false],
            'reminder_failures' => [null, true],
            'reminder_given_up_at' => [null, false],
            'removed_expires_at' => [null, false],
        ], $columns);
        self::assertSame(['expiry_to_remind', 'expiry_to_review', 'expiry_reviewer', 'expiry_verifier', 'primary'], array_values(array_map(static fn (Index $index): string => $index->getObjectName()->toString(), $table->getIndexes())));
    }

    /**
     * Neither statement of an erasure stands without the other.
     */
    public function testAPersonIsForgottenWholeOrNotAtAll(): void
    {
        $store = $this->store();
        self::assertNotNull($this->connection);
        $store->save(new ExpiryRecord(World::page(), reviewer: 'ada', verifiedAt: World::at('2027-01-01'), verifiedBy: 'ada'));
        $this->connection->executeStatement("CREATE TRIGGER refuses BEFORE UPDATE OF verified_by ON phil_content_expiry BEGIN SELECT RAISE(ABORT, 'refused'); END");

        try {
            $store->forget('ada');
            self::fail('The trigger refuses.');
        } catch (Exception) {
            self::assertSame('ada', $store->find(World::page())?->reviewer);
        }
    }

    #[TestWith(['closure', 1])]
    #[TestWith(['revision', 'x'])]
    public function testARowThatIsNotOneOfItsOwnIsRefused(string $column, int|string $value): void
    {
        $store = $this->store();
        self::assertNotNull($this->connection);
        $store->save(new ExpiryRecord(World::page()));
        $this->connection->executeStatement('ALTER TABLE phil_content_expiry DROP COLUMN '.$column);
        $this->connection->executeStatement('ALTER TABLE phil_content_expiry ADD COLUMN '.$column.' BLOB');
        $this->connection->update('phil_content_expiry', [$column => $value], ['kind' => 'page'], [$column => \is_int($value) ? 'integer' : 'string']);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIs('closure' === $column ? 'A text column of a stored expiry record is not text.' : 'A number of a stored expiry record is not one.');
        $store->find(World::page());
    }
}
