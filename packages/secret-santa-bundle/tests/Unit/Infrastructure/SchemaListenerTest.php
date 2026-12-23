<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\SecretSantaBundle\Infrastructure\Doctrine\SchemaListener;
use Phil\SecretSantaBundle\Infrastructure\Doctrine\SecretSantaTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaListener::class)]
#[CoversClass(SecretSantaTables::class)]
final class SchemaListenerTest extends TestCase
{
    public function testTheTablesAreAddedToTheSchemaOfTheirConnection(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($manager, Schema::editor()->create());

        new SchemaListener($connection)->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable(SecretSantaTables::EXCHANGE));
        self::assertTrue($event->getSchema()->hasTable(SecretSantaTables::PARTICIPANT));
        self::assertTrue($event->getSchema()->hasTable(SecretSantaTables::QUESTION));
    }

    public function testAnotherConnectionIsLeftAlone(): void
    {
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        $event = new GenerateSchemaEventArgs($manager, Schema::editor()->create());

        new SchemaListener(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]))->postGenerateSchema($event);

        self::assertFalse($event->getSchema()->hasTable(SecretSantaTables::EXCHANGE));
    }

    public function testTheColumnsAreRequiredButForWhatComesLater(): void
    {
        $columns = [];

        foreach (SecretSantaTables::configure(Schema::editor()->create())->getTables() as $table) {
            foreach ($table->getColumns() as $column) {
                $columns[$table->getObjectName()->toString().'.'.$column->getObjectName()->toString()] = [$column->getNotnull(), $column->getLength()];
            }
        }

        self::assertSame([
            'phil_secret_santa_exchange.id' => [true, 255],
            'phil_secret_santa_exchange.organizer' => [true, 255],
            'phil_secret_santa_exchange.delivery' => [true, 16],
            'phil_secret_santa_exchange.addresses_from' => [false, null],
            'phil_secret_santa_exchange.draw' => [false, null],
            'phil_secret_santa_participant.exchange' => [true, 255],
            'phil_secret_santa_participant.participant' => [true, 255],
            'phil_secret_santa_participant.address' => [false, null],
            'phil_secret_santa_question.exchange' => [true, 255],
            'phil_secret_santa_question.id' => [true, 32],
            'phil_secret_santa_question.giver' => [true, 255],
            'phil_secret_santa_question.seq' => [true, null],
            'phil_secret_santa_question.question' => [true, null],
            'phil_secret_santa_question.answer' => [false, null],
            'phil_secret_santa_question.asked_at' => [true, null],
        ], $columns);
    }

    public function testATableAlreadyThereIsLeftAsItIs(): void
    {
        $schema = SecretSantaTables::configure(Schema::editor()->create());
        $exchange = $schema->getTable(SecretSantaTables::EXCHANGE);

        self::assertSame($exchange, SecretSantaTables::configure($schema)->getTable(SecretSantaTables::EXCHANGE));
        self::assertCount(3, SecretSantaTables::configure($schema)->getTables());
    }

    /**
     * MySQL and MariaDB compare without case nor accents unless the column says otherwise.
     */
    public function testIdentifiersCompareByteByByteOnMysql(): void
    {
        $connection = self::createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($manager, Schema::editor()->create());

        new SchemaListener($connection)->postGenerateSchema($event);

        $binary = [];

        foreach ($event->getSchema()->getTables() as $table) {
            foreach ($table->getColumns() as $column) {
                if ('utf8mb4_bin' === $column->getCollation() && 'utf8mb4' === $column->getCharset()) {
                    $binary[] = $table->getObjectName()->toString().'.'.$column->getObjectName()->toString();
                }
            }
        }

        self::assertSame([
            'phil_secret_santa_exchange.id',
            'phil_secret_santa_exchange.organizer',
            'phil_secret_santa_participant.exchange',
            'phil_secret_santa_participant.participant',
            'phil_secret_santa_question.exchange',
            'phil_secret_santa_question.giver',
        ], $binary);
        self::assertStringContainsString('utf8mb4_bin', implode("\n", $event->getSchema()->toSql(new MySQLPlatform())));
        self::assertStringNotContainsString('utf8mb4', implode("\n", SecretSantaTables::configure(Schema::editor()->create(), new PostgreSQLPlatform())->toSql(new PostgreSQLPlatform())));
    }

    public function testTheExchangesOfAPersonAreIndexed(): void
    {
        $indexes = [];

        foreach (SecretSantaTables::configure(Schema::editor()->create())->getTables() as $table) {
            foreach ($table->getIndexes() as $index) {
                $indexes[$index->getObjectName()->toString()] = [$index->getType(), array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $index->getIndexedColumns())];
            }
        }

        self::assertSame([IndexType::REGULAR, ['organizer']], $indexes['phil_secret_santa_exchange_organizer'] ?? null);
        self::assertSame([IndexType::REGULAR, ['participant']], $indexes['phil_secret_santa_participant_person'] ?? null);
        self::assertSame([IndexType::UNIQUE, ['exchange', 'giver', 'seq']], $indexes['phil_secret_santa_question_number'] ?? null);
    }
}
