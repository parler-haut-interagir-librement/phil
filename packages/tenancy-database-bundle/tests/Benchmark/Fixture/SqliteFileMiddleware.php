<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Benchmark\Fixture;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Override;
use SensitiveParameter;

/**
 * Gives each database name a SQLite file of its own, as a server gives it a database.
 */
final readonly class SqliteFileMiddleware implements Middleware
{
    public function __construct(
        private string $directory,
    ) {
    }

    #[Override]
    public function wrap(Driver $driver): Driver
    {
        return new class($driver, $this->directory) extends AbstractDriverMiddleware {
            public function __construct(
                Driver $driver,
                private readonly string $directory,
            ) {
                parent::__construct($driver);
            }

            #[Override]
            public function connect(#[SensitiveParameter] array $params): Connection
            {
                $params['path'] = \sprintf('%s/%s.sqlite', $this->directory, $params['dbname'] ?? 'shared');

                return parent::connect($params);
            }
        };
    }
}
