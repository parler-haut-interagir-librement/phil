<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\ReputationBundle\Infrastructure\Doctrine\ReputationTables;
use Phil\ReputationBundle\Tests\Unit\Fixture\StoreContract;
use Phil\ReputationBundle\Tests\Unit\Fixture\World;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The ledger on a real server read from the environment: the contract SQLite keeps, a migration that leaves nothing to
 * do, and several processes that recognize members at the same instant.
 */
abstract class ServerTestCase extends StoreContract
{
    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function connect(): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server (phil-dev services up).', $this->variable()));
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }

    public function testAMigrationLeavesNothingToDo(): void
    {
        $manager = $this->connection->createSchemaManager();
        $wanted = ReputationTables::configure(Schema::editor()->create(), self::PREFIX, $this->connection->getDatabasePlatform())->getTable(ReputationTables::entries(self::PREFIX));
        $found = $manager->introspectTableByUnquotedName(ReputationTables::entries(self::PREFIX));

        self::assertTrue($manager->createComparator()->compareTables($found, $wanted)->isEmpty());
    }

    /**
     * Four peers recognize one member: none is lost.
     */
    public function testRecognitionsOfSeveralPeersAtOnceAllCount(): void
    {
        foreach (['locked', 'unlocked'] as $locks) {
            $this->connection->executeStatement('DELETE FROM '.ReputationTables::entries(self::PREFIX));
            $this->race($locks, static fn (int $racer): array => ['peer-'.$racer, 'ada', 'answer:1']);
            self::assertSame(41, new World($this->store)->reputation->pointsOf('ada'), $locks);
        }
    }

    /**
     * One peer sends the same recognition four times, as a double click does: it counts once, with or without the lock.
     */
    public function testTheSameRecognitionSentSeveralTimesAtOnceCountsOnce(): void
    {
        foreach (['locked', 'unlocked'] as $locks) {
            $this->connection->executeStatement('DELETE FROM '.ReputationTables::entries(self::PREFIX));
            $outcomes = $this->race($locks, static fn (): array => ['bob', 'ada', 'answer:1']);
            self::assertCount(1, $this->store->entriesOf('ada'), $locks);
            self::assertSame(11, new World($this->store)->reputation->pointsOf('ada'), $locks);

            if ('locked' === $locks) {
                self::assertSame(['0 0', '0 0', '0 0', '10 0'], $outcomes);
            }
        }
    }

    /**
     * Two away from the threshold of five, four at once: annulled together, and said once.
     */
    public function testSerialVotingIsFoundOnceAmongRecognitionsMadeAtOnce(): void
    {
        $world = new World($this->store);

        foreach (['answer:a', 'answer:b', 'answer:c'] as $subject) {
            $world->reputation->recognize('helpful', 'bob', 'ada', $subject);
        }

        $outcomes = $this->race('locked', static fn (int $racer): array => ['bob', 'ada', 'answer:'.$racer]);
        self::assertSame(1, $world->reputation->pointsOf('ada'));
        self::assertSame(7, $this->store->latest()[0]->recognitions ?? null);
        self::assertSame(1, array_sum(array_map(static fn (string $outcome): int => (int) substr($outcome, -1), $outcomes)));
    }

    /**
     * The first rows of a table: on MySQL, a gap locked by an `UPDATE` that finds nothing would make them deadlock.
     */
    public function testTheFirstRecognitionsOfDifferentMembersDoNotBlockEachOther(): void
    {
        $this->race('locked', static fn (int $racer): array => ['peer', 'member-'.$racer, 'answer:'.$racer]);

        self::assertSame(['member-1', 'member-2', 'member-3', 'member-4'], $this->store->membersRecognizedBy('peer'));
    }

    /**
     * One process for each, set off together.
     *
     * @param callable(int): list<string> $recognition the peer, the member and the subject of each racer
     *
     * @return list<string> the points each moved and the serial votes it found, sorted
     */
    private function race(string $locks, callable $recognition): array
    {
        $php = new PhpExecutableFinder()->find(false);
        self::assertIsString($php);
        $barrier = sys_get_temp_dir().'/phil-reputation-race-'.bin2hex(random_bytes(8));
        $processes = [];

        foreach (range(1, 4) as $racer) {
            $process = new Process([$php, __DIR__.'/race.php', (string) getenv($this->variable()), $barrier, $locks, ...$recognition($racer)]);
            $process->start();
            $processes[] = $process;
        }

        // Every racer has had the time to connect; the file sets them off together.
        usleep(1_000_000);
        touch($barrier);
        $outcomes = [];

        foreach ($processes as $process) {
            $process->wait();
            self::assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
            $outcomes[] = trim($process->getOutput());
        }

        unlink($barrier);
        sort($outcomes);

        return $outcomes;
    }
}
