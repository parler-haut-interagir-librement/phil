<?php

declare(strict_types=1);

namespace Phil\Automations\Tests\Unit\Dbal;

use Doctrine\DBAL\ParameterType;
use Override;
use Phil\Automations\Contract\StepCounts;
use Phil\Automations\Dbal\DbalStepCounts;
use Phil\Automations\Definition\AutomationId;
use Phil\Automations\Exception\InvalidDefinition;
use Phil\Automations\Run\StepOutcome;
use Phil\Automations\Tests\Unit\Fixture\RecordingLogger;
use Phil\Automations\Tests\Unit\Run\StepCountsTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DbalStepCounts::class)]
final class DbalStepCountsTest extends StepCountsTestCase
{
    public function testTheTableHasExactlyTheseColumnsAndIsAddedOnce(): void
    {
        $store = new DbalStepCounts(SqliteConnection::memory(), 'counts');
        $schema = $store->configureSchema(SqliteConnection::memory()->createSchemaManager()->introspectSchema());

        self::assertSame($schema, $store->configureSchema($schema));
        self::assertSame([
            'automation_id' => ['string', 64, false, true],
            'version' => ['integer', null, false, true],
            'step_id' => ['string', 64, false, true],
            'passed' => ['bigint', null, false, true],
            'filtered' => ['bigint', null, false, true],
            'failed' => ['bigint', null, false, true],
        ], SchemaDescriber::columns($schema->getTable('counts')));
        self::assertSame(['automation_id', 'version', 'step_id'], SchemaDescriber::primaryKey($schema->getTable('counts')));
    }

    public function testTheFirstRunInsertsTheRowAndTheNextOnesOnlyAdd(): void
    {
        $logger = new RecordingLogger();
        $connection = SpiedConnection::logging($logger);
        $store = new DbalStepCounts($connection);
        SqliteConnection::migrate($connection, $store->configureSchema(...));
        $id = AutomationId::fromString('a');
        $string = ParameterType::STRING;
        $integer = ParameterType::INTEGER;

        $logger->records = [];
        $store->add($id, 1, 'one', StepOutcome::Passed);
        self::assertSame([[$string, $integer, $string], [$string, $integer, $string, $integer, $integer, $integer], [$string, $integer, $string]], $this->types($logger));

        $logger->records = [];
        $store->add($id, 1, 'one', StepOutcome::Passed);
        self::assertSame([[$string, $integer, $string]], $this->types($logger));

        $logger->records = [];
        $store->of($id, 1);
        self::assertSame([[$string, $integer]], $this->types($logger));
    }

    public function testItRefusesABadTableName(): void
    {
        $this->expectException(InvalidDefinition::class);
        new DbalStepCounts(SqliteConnection::memory(), 'Counts');
    }

    #[Override]
    protected function counts(): StepCounts
    {
        $connection = SqliteConnection::memory();
        $store = new DbalStepCounts($connection);
        SqliteConnection::migrate($connection, $store->configureSchema(...));

        return $store;
    }

    /**
     * @return list<list<mixed>> the types bound by each statement
     */
    private function types(RecordingLogger $logger): array
    {
        $types = [];

        foreach ($logger->records as $record) {
            if (\is_array($record['context']['types'] ?? null)) {
                $types[] = array_values($record['context']['types']);
            }
        }

        return $types;
    }
}
