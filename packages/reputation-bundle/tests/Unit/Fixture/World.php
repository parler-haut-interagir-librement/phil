<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Phil\Reputation\Contract\ReputationStoreInterface;
use Phil\Reputation\InMemoryReputationStore;
use Phil\Reputation\Reputation;
use Phil\Reputation\ReputationRules;
use Phil\ReputationBundle\Application\Contract\LedgerTransactionInterface;
use Phil\ReputationBundle\Application\Contract\MemberLocksInterface;
use Phil\ReputationBundle\Application\HeldEvents;
use Phil\ReputationBundle\Application\NoMemberLocks;
use Phil\ReputationBundle\Application\NoTransaction;
use Phil\ReputationBundle\Application\Recognitions;
use Phil\ReputationBundle\Application\Standings;
use Phil\ReputationBundle\Infrastructure\Doctrine\ReputationTables;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

/**
 * The services of the bundle around one ledger, one clock and one cache.
 */
final readonly class World
{
    public const string NOW = '2026-12-26 12:00:00 UTC';

    public MockClock $clock;

    public ArrayAdapter $cache;

    public Dispatcher $dispatcher;

    public Log $log;

    public Reputation $reputation;

    public Standings $standings;

    public Recognitions $recognitions;

    public function __construct(
        public ReputationStoreInterface $store = new InMemoryReputationStore(),
        ?ReputationRules $rules = null,
        MemberLocksInterface $locks = new NoMemberLocks(),
        LedgerTransactionInterface $transaction = new NoTransaction(),
    ) {
        $rules ??= ReputationRules::default();
        $this->clock = new MockClock(self::NOW);
        $this->cache = new ArrayAdapter(clock: $this->clock);
        $this->dispatcher = new Dispatcher();
        $this->log = new Log();
        $this->reputation = new Reputation($rules, $store, $this->clock);
        $this->standings = new Standings($this->reputation, $this->clock, $this->cache);
        $this->recognitions = new Recognitions($rules, $store, $this->clock, $locks, $transaction, $this->standings, new HeldEvents($this->dispatcher, $this->log));
    }

    public static function database(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        self::createTable($connection);

        return $connection;
    }

    public static function createTable(Connection $connection, string $prefix = ReputationTables::DEFAULT_PREFIX): void
    {
        $platform = $connection->getDatabasePlatform();

        foreach (ReputationTables::configure(Schema::editor()->create(), $prefix, $platform)->toSql($platform) as $sql) {
            $connection->executeStatement($sql);
        }
    }
}
