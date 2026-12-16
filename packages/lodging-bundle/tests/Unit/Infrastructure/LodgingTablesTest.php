<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use InvalidArgumentException;
use Phil\LodgingBundle\Infrastructure\Doctrine\LodgingSchemaListener;
use Phil\LodgingBundle\Infrastructure\Doctrine\LodgingTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LodgingTables::class)]
#[CoversClass(LodgingSchemaListener::class)]
final class LodgingTablesTest extends TestCase
{
    public function testTheTablesUnderAPrefix(): void
    {
        self::assertSame('phil_lodging_event', LodgingTables::events());
        self::assertSame('phil_lodging_stay', LodgingTables::stays());
        self::assertSame('phil_lodging_bed', LodgingTables::beds());
        self::assertSame('club_event', LodgingTables::events('club_'));
        self::assertSame('club_stay', LodgingTables::stays('club_'));
        self::assertSame('club_bed', LodgingTables::beds('club_'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongPrefixes(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Club_'];
        yield 'a leading digit' => ['1club_'];
        yield 'too long' => ['a'.str_repeat('b', 40)];
        yield 'a new line at the end' => ["club_\n"];
    }

    #[DataProvider('wrongPrefixes')]
    public function testAWrongPrefixIsRefused(string $prefix): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_".');

        LodgingTables::stays($prefix);
    }

    public function testTheLongestPrefix(): void
    {
        self::assertSame('a'.str_repeat('b', 39).'bed', LodgingTables::beds('a'.str_repeat('b', 39)));
    }

    public function testTheTablesKeyEachStayAndBedByEventAndGuest(): void
    {
        $schema = LodgingTables::configure(Schema::editor()->create(), 'club_');
        $stays = $schema->getTable('club_stay');
        $beds = $schema->getTable('club_bed');

        self::assertSame(['id'], $this->primaryKey($schema->getTable('club_event')));
        self::assertSame(['event', 'guest'], $this->primaryKey($stays));
        self::assertSame(['event', 'guest'], $this->primaryKey($beds));
        self::assertTrue($stays->hasIndex('club_stay_guest'));
        self::assertTrue($beds->hasIndex('club_bed_guest'));
        self::assertSame(64, $stays->getColumn('guest')->getLength());
        self::assertSame(255, $stays->getColumn('needs')->getLength());
    }

    public function testTheTablesAreAddedOnce(): void
    {
        $schema = LodgingTables::configure(Schema::editor()->create());

        self::assertCount(3, LodgingTables::configure($schema)->getTables());
    }

    public function testIdentifiersCompareByteByByteOnMySql(): void
    {
        $sql = implode("\n", LodgingTables::configure(Schema::editor()->create(), 'club_', new MySQLPlatform())->toSql(new MySQLPlatform()));

        self::assertStringContainsString('guest VARCHAR(64) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_bin`', $sql);
        self::assertStringContainsString('bed VARCHAR(64) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_bin`', $sql);
        self::assertStringNotContainsString('needs VARCHAR(255) CHARACTER SET utf8mb4', $sql);
        self::assertStringNotContainsString('utf8mb4_bin', implode("\n", LodgingTables::configure(Schema::editor()->create(), 'club_', new PostgreSQLPlatform())->toSql(new PostgreSQLPlatform())));
    }

    public function testTheTablesJoinTheSchemaOfTheirConnection(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($connection), $connection->createSchemaManager()->introspectSchema());

        new LodgingSchemaListener($connection, 'club_')->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable('club_event'));
        self::assertTrue($event->getSchema()->hasTable('club_stay'));
        self::assertTrue($event->getSchema()->hasTable('club_bed'));
    }

    public function testTheListenerUsesTheDefaultPrefix(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($connection), $connection->createSchemaManager()->introspectSchema());

        new LodgingSchemaListener($connection)->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable('phil_lodging_stay'));
    }

    public function testTheSchemaOfAnotherConnectionIsLeftAlone(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $event = new GenerateSchemaEventArgs($this->entityManager($other), $other->createSchemaManager()->introspectSchema());

        new LodgingSchemaListener($connection)->postGenerateSchema($event);

        self::assertSame([], $event->getSchema()->getTables());
    }

    /**
     * @return list<string>
     */
    private function primaryKey(Table $table): array
    {
        return array_map(static fn (UnqualifiedName $name): string => $name->toString(), $table->getPrimaryKeyConstraint()?->getColumnNames() ?? []);
    }

    private function entityManager(Connection $connection): EntityManager
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([], true);
        $configuration->enableNativeLazyObjects(true);

        return new EntityManager($connection, $configuration);
    }
}
