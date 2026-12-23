<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Fixtures;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\ServerVersionProvider;
use LogicException;
use Override;
use Pdo\Sqlite;

/**
 * An SQLite connection that says it is another server, with the lock functions of PostgreSQL and MySQL, which note
 * their calls.
 */
final class ServerOnSqlite
{
    /** @var list<string> */
    public array $calls = [];

    public readonly Connection $connection;

    public function __construct(AbstractPlatform $platform, int|string|null $lock = 1)
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], new Configuration()->setMiddlewares([
            new readonly class($platform) implements Middleware {
                public function __construct(private AbstractPlatform $platform)
                {
                }

                #[Override]
                public function wrap(Driver $driver): Driver
                {
                    return new class($driver, $this->platform) extends AbstractDriverMiddleware {
                        public function __construct(Driver $driver, private readonly AbstractPlatform $platform)
                        {
                            parent::__construct($driver);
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
}
