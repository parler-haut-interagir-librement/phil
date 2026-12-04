<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Override;
use Phil\MilestonesBundle\Domain\Model\GoalRecord;
use SensitiveParameter;

/**
 * Plays another request that inserts a goal's row between this request's lock, which finds no row, and its insert: the
 * first savepoint, the one the insert opens, is preceded by the same insert, once.
 */
final class InsertFirstMiddleware implements Middleware
{
    public int $inserted = 0;

    #[Override]
    public function wrap(Driver $driver): Driver
    {
        $middleware = $this;

        return new class($driver, $middleware) extends AbstractDriverMiddleware {
            public function __construct(Driver $driver, private readonly InsertFirstMiddleware $middleware)
            {
                parent::__construct($driver);
            }

            #[Override]
            public function connect(#[SensitiveParameter] array $params): DriverConnection
            {
                $middleware = $this->middleware;

                return new class(parent::connect($params), $middleware) extends AbstractConnectionMiddleware {
                    public function __construct(DriverConnection $connection, private readonly InsertFirstMiddleware $middleware)
                    {
                        parent::__construct($connection);
                    }

                    #[Override]
                    public function exec(string $sql): int|string
                    {
                        if (0 === $this->middleware->inserted && str_starts_with($sql, 'SAVEPOINT')) {
                            ++$this->middleware->inserted;
                            parent::exec('INSERT INTO '.GoalRecord::TABLE." (id, counter_value, unlocks, claims, updated_at) VALUES ('members', 0, '{\"unlocked\":{},\"closed\":null}', 0, '2026-12-01 15:00:00')");
                        }

                        return parent::exec($sql);
                    }
                };
            }
        };
    }
}
