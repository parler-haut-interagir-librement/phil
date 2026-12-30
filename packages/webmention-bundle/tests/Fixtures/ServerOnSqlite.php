<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Fixtures;

use Closure;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Statement;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\ServerVersionProvider;
use LogicException;
use Override;
use Pdo\Sqlite;

/**
 * An SQLite connection that says it is another server, with the lock functions of PostgreSQL and MySQL, which note
 * their calls; FOR UPDATE, which SQLite does not know, is left out.
 */
final class ServerOnSqlite
{
    /** @var list<string> */
    public array $calls = [];

    /** @var list<string> the statements that lock the rows they read */
    public array $rowLocks = [];

    public readonly Connection $connection;

    public function __construct(AbstractPlatform $platform, int|string|null $lock = 1)
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], new Configuration()->setMiddlewares([
            new readonly class($platform, $this->noteRowLock(...)) implements Middleware {
                /**
                 * @param Closure(string): void $prepared
                 */
                public function __construct(private AbstractPlatform $platform, private Closure $prepared)
                {
                }

                #[Override]
                public function wrap(Driver $driver): Driver
                {
                    return new class($driver, $this->platform, $this->prepared) extends AbstractDriverMiddleware {
                        /**
                         * @param Closure(string): void $prepared
                         */
                        public function __construct(Driver $driver, private readonly AbstractPlatform $platform, private readonly Closure $prepared)
                        {
                            parent::__construct($driver);
                        }

                        #[Override]
                        public function connect(array $params): DriverConnection
                        {
                            return new class(parent::connect($params), $this->prepared) extends AbstractConnectionMiddleware {
                                /**
                                 * @param Closure(string): void $prepared
                                 */
                                public function __construct(DriverConnection $connection, private readonly Closure $prepared)
                                {
                                    parent::__construct($connection);
                                }

                                #[Override]
                                public function prepare(string $sql): Statement
                                {
                                    ($this->prepared)($sql);

                                    return parent::prepare(str_replace(' FOR UPDATE', '', $sql));
                                }
                            };
                        }

                        #[Override]
                        public function getDatabasePlatform(ServerVersionProvider $versionProvider): AbstractPlatform
                        {
                            return $this->platform;
                        }
                    };
                }
            },
        ]));
        $sqlite = $this->connection->getNativeConnection();

        if (!$sqlite instanceof Sqlite) {
            throw new LogicException('The connection is not of SQLite.');
        }

        $sqlite->createFunction('DATABASE', static fn (): string => 'site');
        $sqlite->createFunction('SHA2', static fn (string $text, int $bits): string => hash('sha'.$bits, $text), 2);
        $sqlite->createFunction('CONCAT', static fn (string $a, string $b): string => $a.$b, 2);
        $sqlite->createFunction('pg_advisory_xact_lock', function (int $key): string {
            $this->calls[] = 'lock '.$key.($this->connection->isTransactionActive() ? ' in a transaction' : '');

            return '';
        }, 1);
        $sqlite->createFunction('GET_LOCK', function (string $name, int $wait) use ($lock): int|string|null {
            $this->calls[] = \sprintf('lock %s %d', $name, $wait);

            return $lock;
        }, 2);
        $sqlite->createFunction('RELEASE_LOCK', function (string $name): int {
            $this->calls[] = 'release '.$name;

            return 1;
        }, 1);
    }

    private function noteRowLock(string $sql): void
    {
        if (str_ends_with($sql, ' FOR UPDATE')) {
            $this->rowLocks[] = $sql;
        }
    }
}
