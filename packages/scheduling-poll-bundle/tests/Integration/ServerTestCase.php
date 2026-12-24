<?php

declare(strict_types=1);

namespace Phil\SchedulingPollBundle\Tests\Integration;

use Composer\Autoload\ClassLoader;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\SchedulingPollBundle\Tests\Unit\Fixture\Fixtures;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Process\Process;

/**
 * The places of a poll on a real server, read from the variable a subclass names: people who join at the same instant,
 * each in a process and on a connection of their own — `joiner.php` —, never take more places than the poll has.
 */
abstract class ServerTestCase extends TestCase
{
    private const int JOINERS = 12;

    private const int PLACES = 5;

    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function setUp(): void
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $this->connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $this->drop($this->connection);
    }

    #[Override]
    protected function tearDown(): void
    {
        $connection = $this->connection;

        if ($connection instanceof Connection) {
            $this->drop($connection);
            $connection->close();
        }
    }

    public function testPeopleJoiningAtOnceNeverTakeMorePlacesThanThePollHas(): void
    {
        self::assertInstanceOf(Connection::class, $this->connection);
        $test = Fixtures::doctrine(Fixtures::entityManagerOn($this->connection));
        $poll = $test->poll()->id;
        $autoload = \dirname((string) new ReflectionClass(ClassLoader::class)->getFileName(), 2).'/autoload.php';
        $start = (string) ((int) (hrtime(true) / 1000) + 1_500_000);
        $processes = [];

        for ($joiner = 0; $joiner < self::JOINERS; ++$joiner) {
            $process = new Process([\PHP_BINARY, __DIR__.'/joiner.php', $autoload, (string) getenv($this->variable()), $poll, (string) self::PLACES, $start]);
            $process->start();
            $processes[] = $process;
        }

        $codes = [];

        foreach ($processes as $process) {
            $code = $process->wait();
            self::assertNotSame(1, $code, $process->getErrorOutput());
            $codes[] = $code;
        }

        self::assertCount(self::PLACES, array_keys($codes, 0, true), implode(',', $codes));
        self::assertCount(self::JOINERS - self::PLACES, array_keys($codes, 3, true), implode(',', $codes));
        self::assertSame(self::PLACES, $test->respondentStore->count($poll));
    }

    private function drop(Connection $connection): void
    {
        $schema = $connection->createSchemaManager();

        foreach (['phil_scheduling_poll_respondent', 'phil_scheduling_poll_slot', 'phil_scheduling_poll', 'phil_access_link', 'phil_access_link_invitation'] as $table) {
            if ($schema->tableExists($table)) {
                $schema->dropTable($table);
            }
        }
    }
}
