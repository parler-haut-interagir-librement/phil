<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Unit\Fixture;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;
use Doctrine\DBAL\ServerVersionProvider;
use Override;
use SensitiveParameter;

/**
 * Keeps every statement a connection sends, in order, on a SQLite platform that shows its row locks as a comment.
 */
final class StatementLog implements Middleware
{
    /** @var list<string> */
    public array $statements = [];

    #[Override]
    public function wrap(Driver $driver): Driver
    {
        return new class($driver, $this) extends AbstractDriverMiddleware {
            public function __construct(Driver $driver, private readonly StatementLog $log)
            {
                parent::__construct($driver);
            }

            #[Override]
            public function connect(#[SensitiveParameter] array $params): DriverConnection
            {
                return new class(parent::connect($params), $this->log) extends AbstractConnectionMiddleware {
                    public function __construct(DriverConnection $connection, private readonly StatementLog $log)
                    {
                        parent::__construct($connection);
                    }

                    #[Override]
                    public function prepare(string $sql): Statement
                    {
                        $this->log->statements[] = $sql;

                        return parent::prepare($sql);
                    }

                    #[Override]
                    public function query(string $sql): Result
                    {
                        $this->log->statements[] = $sql;

                        return parent::query($sql);
                    }

                    #[Override]
                    public function exec(string $sql): int|string
                    {
                        $this->log->statements[] = $sql;

                        return parent::exec($sql);
                    }
                };
            }

            #[Override]
            public function getDatabasePlatform(ServerVersionProvider $versionProvider): LockShowingPlatform
            {
                return new LockShowingPlatform();
            }
        };
    }

    /**
     * The statements sent since the last call, which forgets them.
     *
     * @return list<string>
     */
    public function take(): array
    {
        [$statements, $this->statements] = [$this->statements, []];

        return $statements;
    }
}
