<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Tools\DsnParser;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\Dbal\DbalCuratedListsStore;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\Exception\ListLimitReached;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedLists\Tests\Unit\Dbal\DbalStoreTestCase;

/**
 * Two requests at once on a server: the second waits for the first, and finds the bound reached, or the item on the
 * list, once the first is done. The second connection waits a second at most, so that its wait shows as an error rather
 * than as a hung test.
 */
abstract class ServerStoreTestCase extends DbalStoreTestCase
{
    private ?Connection $other = null;

    /**
     * Has the connection give up a lock after a second.
     */
    abstract protected function waitOneSecondAtMost(Connection $connection): void;

    protected function tearDown(): void
    {
        $this->other?->close();
        parent::tearDown();
    }

    public function testAnOwnersFirstListsMadeAtOnceWaitForEachOther(): void
    {
        $this->connection()->beginTransaction();
        $this->list('L1', 'ada', 1);

        $this->assertWaits(fn () => $this->otherStore()->add($this->newList('L2'), 1));

        $this->connection()->commit();
        $this->expectExceptionObject(ListLimitReached::lists('ada', 1));

        $this->otherStore()->add($this->newList('L2'), 1);
    }

    public function testEntriesAddedAtOnceWaitForEachOther(): void
    {
        $this->list('L1', 'ada');
        $this->entry('E1', 'L1', '1', max: 2);
        $this->connection()->beginTransaction();
        $this->entry('E2', 'L1', '2', max: 2);

        $this->assertWaits(fn () => $this->otherStore()->addEntry($this->newEntry('E3', '3'), 2));

        $this->connection()->commit();
        $this->expectExceptionObject(ListLimitReached::entries('L1', 2));

        $this->otherStore()->addEntry($this->newEntry('E3', '3'), 2);
    }

    public function testTheSameItemAddedAtOnceIsKeptOnce(): void
    {
        $this->list('L1', 'ada');
        $this->connection()->beginTransaction();
        $this->entry('E1', 'L1', '1');

        $this->assertWaits(fn () => $this->otherStore()->addEntry($this->newEntry('E2', '1'), 1000));

        $this->connection()->commit();
        $this->expectExceptionObject(InvalidCuratedList::because('The item is on this list already.'));

        $this->otherStore()->addEntry($this->newEntry('E2', '1'), 1000);
    }

    public function testCollaboratorsAddedAtOnceWaitForEachOther(): void
    {
        $this->list('L1', 'ada');
        $this->connection()->beginTransaction();
        $this->store()->addCollaborator('L1', 'bob', 1, $this->at());

        $this->assertWaits(fn (): bool => $this->otherStore()->addCollaborator('L1', 'cy', 1, $this->at()));

        $this->connection()->commit();
        $this->expectExceptionObject(ListLimitReached::collaborators('L1', 1));

        $this->otherStore()->addCollaborator('L1', 'cy', 1, $this->at());
    }

    private function newList(string $id): CuratedList
    {
        return new CuratedList($id, 'ada', new ListDefinition('List '.$id), [], $this->at(), $this->at());
    }

    private function newEntry(string $id, string $item): Entry
    {
        return new Entry($id, 'L1', new ItemRef('game', $item), '', 'ada', $this->at(), $this->at());
    }

    private function assertWaits(callable $write): void
    {
        try {
            $write();
            self::fail('The second request did not wait for the first.');
        } catch (DriverException $driverException) {
            self::assertMatchesRegularExpression('/lock (wait )?timeout/i', $driverException->getMessage());
        }
    }

    private function otherStore(): DbalCuratedListsStore
    {
        if (!$this->other instanceof Connection) {
            $other = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql'])->parse((string) $this->url()));
            $this->waitOneSecondAtMost($other);
            $this->other = $other;
        }

        return new DbalCuratedListsStore($this->other);
    }
}
