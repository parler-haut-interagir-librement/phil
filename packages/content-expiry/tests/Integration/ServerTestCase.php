<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Dbal\DbalExpiryStore;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use Phil\ContentExpiry\Tests\Unit\Store\ExpiryStoreTestCase;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The contract of the store on a real server, and what only one shows: collations, races, and transactions that a failed
 * statement leaves unusable.
 */
abstract class ServerTestCase extends ExpiryStoreTestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function store(): ExpiryStore
    {
        $connection = $this->connection();
        $store = new DbalExpiryStore($connection);
        $connection->executeStatement('DROP TABLE IF EXISTS '.DbalExpiryStore::TABLE);
        $connection->createSchemaManager()->createSchemaObjects($store->configureSchema(Schema::editor()->create()));

        return $store;
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->executeStatement('DROP TABLE IF EXISTS '.DbalExpiryStore::TABLE);
        $this->connection?->close();
        $this->connection = null;
    }

    /**
     * What a migration compares: without it, every one would alter the table again.
     */
    public function testTheTableIsReadBackWithoutADifference(): void
    {
        $this->store();
        $manager = $this->connection()->createSchemaManager();
        $expected = new DbalExpiryStore($this->connection())->configureSchema(Schema::editor()->create())->getTable(DbalExpiryStore::TABLE);

        self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName(DbalExpiryStore::TABLE), $expected)->isEmpty());
    }

    /**
     * Two requests open the record of one content, and two revise it: one of each is refused, whatever the server.
     */
    public function testTwoRequestsNeverOverwriteEachOther(): void
    {
        $this->store();

        self::assertSame([...array_fill(0, 7, 'changed'), 'saved'], $this->race(0));
        self::assertSame([...array_fill(0, 7, 'changed'), 'saved'], $this->race(1));
        self::assertSame(2, new DbalExpiryStore($this->connection())->find(World::page())?->revision);
    }

    private function connection(): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server (phil-dev services up).', $this->variable()));
        }

        return $this->connection ??= DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }

    /**
     * Eight processes save the same record at the same revision, set off together.
     *
     * @return list<string> what each got, sorted
     */
    private function race(int $revision): array
    {
        $php = new PhpExecutableFinder()->find(false);
        self::assertIsString($php);
        $barrier = sys_get_temp_dir().'/phil-expiry-race-'.bin2hex(random_bytes(8));
        $processes = [];

        foreach (range(1, 8) as $racer) {
            $process = new Process([$php, __DIR__.'/race.php', (string) getenv($this->variable()), (string) $revision, 'racer-'.$racer, $barrier]);
            $process->start();
            $processes[] = $process;
        }

        // Every racer has had the time to connect; the file sets them off together.
        usleep(1_200_000);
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
