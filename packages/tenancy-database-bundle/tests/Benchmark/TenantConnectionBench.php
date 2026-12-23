<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Benchmark;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Generator;
use LogicException;
use Phil\Bench\Attribute\BeforeMethods;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\ParamProviders;
use Phil\Bench\Attribute\Revs;
use Phil\Bench\Attribute\WorkerMode;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\Placement\Placement;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyDatabaseBundle\Infrastructure\Doctrine\PinnedConnection;
use Phil\TenancyDatabaseBundle\Infrastructure\Doctrine\TenantConnectionSwitch;
use Phil\TenancyDatabaseBundle\Infrastructure\Doctrine\TenantDatabaseMiddleware;
use Phil\TenancyDatabaseBundle\Infrastructure\Doctrine\TenantDatabaseRouter;
use Phil\TenancyDatabaseBundle\Infrastructure\Placement\ConfiguredPlacements;
use Phil\TenancyDatabaseBundle\Tests\Benchmark\Fixture\SqliteFileMiddleware;

/**
 * One worker serving two tenants in turn, each with a database of its own: the connection the bundle closes and opens
 * again at each change, against one connection kept open per tenant, which the bundle does not offer. Each request asks
 * the server which database it is in, and stops the benchmark in the database of the other tenant.
 *
 * SQLite files, a connection to which costs next to nothing, are always measured; MySQL and PostgreSQL when
 * `PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL` give their URL. There, the second tenant gets a database every
 * server has, and nothing is written.
 */
#[BeforeMethods('setUp')]
#[Revs(50)]
#[WorkerMode(tenants: ['retail', 'wholesale'])]
#[ParamProviders('servers')]
#[Groups('tenancy', 'doctrine')]
final class TenantConnectionBench
{
    private const array SERVERS = [
        'MySQL' => ['PHIL_TEST_MYSQL_URL', 'information_schema', 'SELECT DATABASE()'],
        'PostgreSQL' => ['PHIL_TEST_POSTGRESQL_URL', 'postgres', 'SELECT current_database()'],
    ];

    /**
     * @var array<string, string>
     */
    private array $databases = [];

    private string $question = '';

    private ?Connection $connection = null;

    private ?TenantContext $tenants = null;

    /**
     * @var array<string, Connection>
     */
    private array $kept = [];

    /**
     * @param array{server: 'MySQL'|'PostgreSQL'|'SQLite'} $params
     */
    public function setUp(array $params): void
    {
        $middlewares = [];

        if ('SQLite' === $params['server']) {
            $directory = $this->directory();
            $parameters = ['driver' => 'pdo_sqlite', 'dbname' => 'retail'];
            $other = 'wholesale';
            $this->question = \sprintf("SELECT replace(replace(file, '%s/', ''), '.sqlite', '') FROM pragma_database_list", $directory);
            $middlewares[] = new SqliteFileMiddleware($directory);
        } else {
            [$variable, $other, $this->question] = self::SERVERS[$params['server']];
            $parameters = new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql'])->parse((string) getenv($variable));
        }

        $this->databases = ['retail' => $parameters['dbname'] ?? '', 'wholesale' => $other];

        $router = new TenantDatabaseRouter();
        $this->connection = DriverManager::getConnection($parameters, new Configuration()->setMiddlewares([...$middlewares, new TenantDatabaseMiddleware($router)]));
        $this->tenants = new TenantContext([new TenantConnectionSwitch($this->connection, $router, new ConfiguredPlacements($this->databases))]);

        foreach ($this->databases as $tenant => $database) {
            $this->kept[$tenant] = PinnedConnection::open($this->connection, $router, Placement::dedicated($database));
        }
    }

    /**
     * @param array{server: string} $params
     */
    public function benchReconnection(array $params, string $tenant): void
    {
        $tenants = $this->tenants ?? throw new LogicException('setUp() was not called.');
        $connection = $this->connection ?? throw new LogicException('setUp() was not called.');

        $tenants->enter(TenantId::fromString($tenant));
        $this->ask($connection, $tenant);
        $tenants->leave();
    }

    /**
     * @param array{server: string} $params
     */
    public function benchConnectionKeptPerTenant(array $params, string $tenant): void
    {
        $this->ask($this->kept[$tenant], $tenant);
    }

    /**
     * @return Generator<string, array{server: string}>
     */
    public static function servers(): Generator
    {
        yield 'SQLite' => ['server' => 'SQLite'];

        foreach (self::SERVERS as $server => [$variable]) {
            if (!\in_array(getenv($variable), [false, ''], true)) {
                yield $server => ['server' => $server];
            }
        }
    }

    /**
     * The real path, which is the one SQLite answers with.
     */
    private function directory(): string
    {
        $directory = sys_get_temp_dir().'/phil-tenancy-database-bundle-bench';

        if (!is_dir($directory) && !mkdir($directory, 0o700) && !is_dir($directory)) {
            throw new LogicException('The directory of the databases cannot be created.');
        }

        $path = realpath($directory);

        return false === $path ? throw new LogicException('The directory of the databases is not found.') : $path;
    }

    private function ask(Connection $connection, string $tenant): void
    {
        if ($connection->fetchOne($this->question) !== $this->databases[$tenant]) {
            throw new LogicException('The database of the other tenant answered.');
        }
    }
}
