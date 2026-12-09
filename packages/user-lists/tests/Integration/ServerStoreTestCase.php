<?php

declare(strict_types=1);

namespace Phil\UserLists\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Tools\DsnParser;
use Phil\UserLists\Dbal\DbalUserListsStore;
use Phil\UserLists\Exception\ListLimitReached;
use Phil\UserLists\Tests\Unit\Dbal\DbalStoreTestCase;

/**
 * Two requests at once on a server: the second waits for the first, and finds the bound reached once the first is done.
 * The second connection waits a second at most, so that its wait shows as an error rather than as a hung test.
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
        $this->store()->add($this->list('L1', 'ada'), 1);

        $this->assertWaits(fn () => $this->otherStore()->add($this->list('L2', 'ada'), 1));

        $this->connection()->commit();
        $this->expectExceptionObject(ListLimitReached::lists('ada', 1));

        $this->otherStore()->add($this->list('L2', 'ada'), 1);
    }

    public function testListsMadeAtOnceWaitForEachOther(): void
    {
        $this->store()->add($this->list('L1', 'ada'), 2);
        $this->connection()->beginTransaction();
        $this->store()->add($this->list('L2', 'ada'), 2);

        $this->assertWaits(fn () => $this->otherStore()->add($this->list('L3', 'ada'), 2));

        $this->connection()->commit();
        $this->expectExceptionObject(ListLimitReached::lists('ada', 2));

        $this->otherStore()->add($this->list('L3', 'ada'), 2);
    }

    public function testMembersPutOnAListAtOnceWaitForEachOther(): void
    {
        $this->store()->add($this->list('L1', 'ada'), 100);
        $this->store()->addMembers('L1', ['bob'], 2);
        $this->connection()->beginTransaction();
        $this->store()->addMembers('L1', ['carol'], 2);

        $this->assertWaits(fn (): array => $this->otherStore()->addMembers('L1', ['dave'], 2));

        $this->connection()->commit();
        $this->expectExceptionObject(ListLimitReached::members('L1', 2));

        $this->otherStore()->addMembers('L1', ['dave'], 2);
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

    private function otherStore(): DbalUserListsStore
    {
        if (!$this->other instanceof Connection) {
            $other = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql'])->parse((string) $this->url()));
            $this->waitOneSecondAtMost($other);
            $this->other = $other;
        }

        return new DbalUserListsStore($this->other);
    }
}
