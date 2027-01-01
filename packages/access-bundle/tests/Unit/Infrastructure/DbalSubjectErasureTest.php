<?php

declare(strict_types=1);

namespace Phil\AccessBundle\Tests\Unit\Infrastructure;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Phil\AccessBundle\Domain\Exception\InvalidAccess;
use Phil\AccessBundle\Infrastructure\Dbal\DbalSubjectErasure;
use Phil\AccessBundle\Infrastructure\Dbal\DbalTuplePartitions;
use Phil\Resource\ResourceReference;
use Phil\ResourcePermissions\Dbal\DbalTupleStore;
use Phil\ResourcePermissions\FixedPartition;
use Phil\ResourcePermissions\RelationTuple;
use Phil\ResourcePermissions\Subject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(DbalSubjectErasure::class)]
final class DbalSubjectErasureTest extends TestCase
{
    public function testTheSubjectLosesTheKindsInEveryPartitionAndNothingElseGoes(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $clock = new MockClock('2026-12-25 12:00:00 UTC');

        foreach (new DbalTupleStore($connection, $clock, 'tuples')->schemaUpdate() as $sql) {
            $connection->executeStatement($sql);
        }

        $bob = ResourceReference::of('member', 'bob');
        $tuples = [
            new RelationTuple(ResourceReference::of('organization', 'o1'), 'admin', Subject::of($bob)),
            new RelationTuple(ResourceReference::of('team', 't1'), 'member', Subject::of($bob)),
            new RelationTuple(ResourceReference::of('page', 'p1'), 'view', Subject::of($bob)),
            new RelationTuple(ResourceReference::of('organization', 'o1'), 'admin', Subject::of(ResourceReference::of('member', 'ann'))),
            new RelationTuple(ResourceReference::of('organization', 'o1'), 'admin', Subject::of(ResourceReference::of('robot', 'bob'))),
        ];

        foreach (['', 'acme', 'globex'] as $partition) {
            new DbalTupleStore($connection, $clock, 'tuples', new FixedPartition($partition))->update([], $tuples);
        }

        $erasure = new DbalSubjectErasure($connection, 'tuples', new DbalTuplePartitions($connection, 'tuples'));

        self::assertSame(6, $erasure->forget($bob, ['organization', 'team']));
        self::assertSame(0, $erasure->forget($bob, ['organization', 'team']));

        foreach (['', 'acme', 'globex'] as $partition) {
            self::assertSame(
                ['organization:member:ann', 'organization:robot:bob', 'page:member:bob'],
                $connection->fetchFirstColumn("SELECT object_kind || ':' || subject_kind || ':' || subject_id FROM tuples WHERE scope = ? ORDER BY 1", [$partition]),
            );
        }
    }

    public function testAFailureInOnePartitionLeavesThemAllAsTheyWere(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $clock = new MockClock('2026-12-25 12:00:00 UTC');

        foreach (new DbalTupleStore($connection, $clock, 'tuples')->schemaUpdate() as $sql) {
            $connection->executeStatement($sql);
        }

        $bob = ResourceReference::of('member', 'bob');

        foreach (['', 'acme', 'globex'] as $partition) {
            new DbalTupleStore($connection, $clock, 'tuples', new FixedPartition($partition))->update([], [new RelationTuple(ResourceReference::of('team', 't1'), 'member', Subject::of($bob))]);
        }

        $connection->executeStatement("CREATE TRIGGER refuse BEFORE DELETE ON tuples WHEN OLD.scope = 'globex' BEGIN SELECT RAISE(ABORT, 'refused'); END");
        $erasure = new DbalSubjectErasure($connection, 'tuples', new DbalTuplePartitions($connection, 'tuples'));

        try {
            $erasure->forget($bob, ['team']);
            self::fail('The failure of a partition was lost.');
        } catch (DriverException $driverException) {
            self::assertStringContainsString('refused', $driverException->getMessage());
        }

        self::assertSame(['', 'acme', 'globex'], $connection->fetchFirstColumn('SELECT scope FROM tuples ORDER BY scope'));

        $connection->executeStatement('DROP TRIGGER refuse');
        self::assertSame(3, $erasure->forget($bob, ['team']));
    }

    public function testACountTheDriverGivesAsTextIsANumber(): void
    {
        $connection = self::createStub(Connection::class);
        $connection->method('executeStatement')->willReturn('2');
        $connection->method('fetchFirstColumn')->willReturn(['acme']);
        $connection->method('transactional')->willReturnCallback(static fn (Closure $work): mixed => $work($connection));

        self::assertSame(4, new DbalSubjectErasure($connection, 'tuples', new DbalTuplePartitions($connection, 'tuples'))->forget(ResourceReference::of('member', 'bob'), ['team']));
    }

    #[DataProviderExternal(DbalTuplePartitionsTest::class, 'badTableNames')]
    public function testATableNameFollowsTheRuleOfTheStore(string $table): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        $this->expectException(InvalidAccess::class);
        $this->expectExceptionMessageIs(\sprintf('"%s" is not a table name: up to 63 lowercase letters, digits or "_", not starting with a digit.', $table));

        new DbalSubjectErasure($connection, $table, new DbalTuplePartitions($connection, 'tuples'));
    }

    public function testTheLongestNameIsKept(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        self::assertInstanceOf(DbalSubjectErasure::class, new DbalSubjectErasure($connection, '_'.str_repeat('t', 61).'9', new DbalTuplePartitions($connection, 'tuples')));
    }
}
