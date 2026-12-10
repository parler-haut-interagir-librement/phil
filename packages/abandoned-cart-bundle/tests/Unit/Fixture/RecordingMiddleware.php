<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Fixture;

use Closure;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Statement;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\ServerVersionProvider;
use Override;

/**
 * Records the statements the store prepares, and may make SQLite say it is another platform, one without an upsert, to
 * run the store's other path; `beforeInsert` runs once, just before the next insert, as a process that wins the race to
 * the same row.
 */
final class RecordingMiddleware implements Middleware
{
    /** @var list<string> */
    public array $statements = [];

    /** @var (Closure(Connection): void)|null */
    public ?Closure $beforeInsert = null;

    public function __construct(
        public readonly ?AbstractPlatform $platform = null,
    ) {
    }

    #[Override]
    public function wrap(Driver $driver): Driver
    {
        $middleware = $this;

        return new class($driver, $middleware) extends AbstractDriverMiddleware {
            public function __construct(Driver $driver, private readonly RecordingMiddleware $middleware)
            {
                parent::__construct($driver);
            }

            #[Override]
            public function connect(array $params): Connection
            {
                $middleware = $this->middleware;

                return new class(parent::connect($params), $middleware) extends AbstractConnectionMiddleware {
                    public function __construct(Connection $connection, private readonly RecordingMiddleware $middleware)
                    {
                        parent::__construct($connection);
                    }

                    #[Override]
                    public function prepare(string $sql): Statement
                    {
                        $this->middleware->statements[] = $sql;
                        $beforeInsert = $this->middleware->beforeInsert;

                        if ($beforeInsert instanceof Closure && str_starts_with($sql, 'INSERT')) {
                            $this->middleware->beforeInsert = null;
                            $beforeInsert($this);
                        }

                        return parent::prepare($sql);
                    }
                };
            }

            #[Override]
            public function getDatabasePlatform(ServerVersionProvider $versionProvider): AbstractPlatform
            {
                return $this->middleware->platform ?? parent::getDatabasePlatform($versionProvider);
            }
        };
    }
}
