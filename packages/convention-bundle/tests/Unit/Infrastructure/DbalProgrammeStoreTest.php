<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Override;
use Phil\ConventionBundle\Domain\Contract\ProgrammeStore;
use Phil\ConventionBundle\Domain\ValueObject\Room;
use Phil\ConventionBundle\Infrastructure\Doctrine\DbalProgrammeStore;
use Phil\ConventionBundle\Infrastructure\Doctrine\ProgrammeTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use UnexpectedValueException;

#[CoversClass(DbalProgrammeStore::class)]
#[CoversClass(ProgrammeTables::class)]
final class DbalProgrammeStoreTest extends ProgrammeStoreContract
{
    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (ProgrammeTables::configure(Schema::editor()->create(), $this->connection->getDatabasePlatform())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    public function testSavingTheSameRoomTwiceKeepsOneRow(): void
    {
        $store = $this->store();
        $store->saveRoom(new Room('r1', 'Hall', 1));
        $store->saveRoom(new Room('r1', 'Hall', 1));

        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM '.ProgrammeTables::ROOMS));
    }

    public function testTheTablesAreWrittenAsDocumented(): void
    {
        $store = $this->store();
        $store->saveRoom(new Room('r1', 'Hall', 3, 'v1'));

        self::assertEquals(['id' => 'r1', 'name' => 'Hall', 'table_count' => 3, 'venue' => 'v1'], $this->connection->fetchAssociative('SELECT * FROM '.ProgrammeTables::ROOMS));
    }

    #[TestWith(["UPDATE phil_convention_rooms SET table_count = '3x'", 'The column "table_count" holds no whole number.'])]
    #[TestWith(['UPDATE phil_convention_rooms SET table_count = NULL', 'The column "table_count" holds no whole number.'])]
    #[TestWith(['UPDATE phil_convention_rooms SET name = 7', 'The column "name" holds no text.'])]
    #[TestWith(["UPDATE phil_convention_rooms SET table_count = 'x12'", 'The column "table_count" holds no whole number.'])]
    #[TestWith(["UPDATE phil_convention_rooms SET table_count = '12' || char(10)", 'The column "table_count" holds no whole number.'])]
    public function testAnUnreadableRowIsReported(string $sql, string $message): void
    {
        $this->connection->executeStatement('CREATE TABLE loose (id TEXT, name, table_count, venue)');
        $this->connection->executeStatement('DROP TABLE '.ProgrammeTables::ROOMS);
        $this->connection->executeStatement('ALTER TABLE loose RENAME TO '.ProgrammeTables::ROOMS);
        $this->connection->insert(ProgrammeTables::ROOMS, ['id' => 'r1', 'name' => 'Hall', 'table_count' => 1, 'venue' => null]);
        $this->connection->executeStatement($sql);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->store()->room('r1');
    }

    public function testATableCountWrittenAsTextIsRead(): void
    {
        $this->connection->executeStatement('CREATE TABLE loose (id TEXT, name, table_count, venue)');
        $this->connection->executeStatement('DROP TABLE '.ProgrammeTables::ROOMS);
        $this->connection->executeStatement('ALTER TABLE loose RENAME TO '.ProgrammeTables::ROOMS);
        $this->connection->insert(ProgrammeTables::ROOMS, ['id' => 'r1', 'name' => 'Hall', 'table_count' => '12', 'venue' => null]);

        self::assertSame(12, $this->store()->room('r1')?->tables);
    }

    public function testAnUnknownRoleIsReported(): void
    {
        $this->connection->insert(ProgrammeTables::SIGN_UPS, ['id' => 'u1', 'session_id' => 'g1', 'person' => 'ana', 'role' => 'judge', 'table_number' => 1, 'asked_table' => null, 'signed_at' => 0]);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('The table "phil_convention_sign_ups" holds a sign-up of an unknown role.');

        $this->store()->signUp('u1');
    }

    public function testTheSchemaIsConfiguredOnce(): void
    {
        $schema = ProgrammeTables::configure(Schema::editor()->create());

        self::assertSame(ProgrammeTables::ALL, array_map(static fn (Table $table): string => $table->getObjectName()->toString(), $schema->getTables()));
        self::assertEquals($schema, ProgrammeTables::configure($schema));
        self::assertTrue($schema->getTable(ProgrammeTables::SESSIONS)->hasIndex('phil_convention_sessions_room_id'));
        self::assertTrue($schema->getTable(ProgrammeTables::SIGN_UPS)->hasIndex('phil_convention_sign_ups_person'));
        self::assertTrue($schema->getTable(ProgrammeTables::SIGN_UPS)->getColumn('signed_at')->getNotnull());
        self::assertNull($schema->getTable(ProgrammeTables::SIGN_UPS)->getColumn('person')->getCollation());
        self::assertFalse($schema->getTable(ProgrammeTables::SIGN_UPS)->getColumn('table_number')->getNotnull());
    }

    public function testMySqlComparesBytes(): void
    {
        $tables = ProgrammeTables::configure(Schema::editor()->create(), new MySQLPlatform());
        $signUps = $tables->getTable(ProgrammeTables::SIGN_UPS);

        self::assertSame('utf8mb4_bin', $signUps->getColumn('person')->getCollation());
        self::assertSame('utf8mb4', $signUps->getColumn('id')->getCharset());
        self::assertNull($tables->getTable(ProgrammeTables::ROOMS)->getColumn('name')->getCollation());
    }

    #[Override]
    protected function store(): ProgrammeStore
    {
        return new DbalProgrammeStore($this->connection);
    }
}
