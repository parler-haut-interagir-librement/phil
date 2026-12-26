<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Tests\Fixtures;

use Closure;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Statement;
use Override;

/**
 * Runs `$then`, once, just before the connection asks for a lock: what another connection commits while this one would
 * have waited, without a race.
 */
final class BeforeLock implements Middleware
{
    /** @var Closure(): mixed|null */
    public ?Closure $then = null;

    #[Override]
    public function wrap(Driver $driver): Driver
    {
        return new class($driver, $this) extends AbstractDriverMiddleware {
            public function __construct(Driver $driver, private readonly BeforeLock $lock)
            {
                parent::__construct($driver);
            }

            #[Override]
            public function connect(array $params): Connection
            {
                return new class(parent::connect($params), $this->lock) extends AbstractConnectionMiddleware {
                    public function __construct(Connection $connection, private readonly BeforeLock $lock)
                    {
                        parent::__construct($connection);
                    }

                    #[Override]
                    public function prepare(string $sql): Statement
                    {
                        $then = $this->lock->then;

                        if ($then instanceof Closure && str_contains($sql, 'FOR UPDATE')) {
                            $this->lock->then = null;
                            $then();
                        }

                        return parent::prepare($sql);
                    }
                };
            }
        };
    }
}
