<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Tests\Fixture;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Statement;
use Override;
use SensitiveParameter;

/**
 * Two imports of the same item at once: the first read of the identity map finds nothing, and another import writes
 * the row before this one inserts it.
 */
final class WrittenMeanwhile implements Middleware
{
    #[Override]
    public function wrap(Driver $driver): Driver
    {
        return new class($driver) extends AbstractDriverMiddleware {
            #[Override]
            public function connect(#[SensitiveParameter] array $params): Connection
            {
                return new class(parent::connect($params)) extends AbstractConnectionMiddleware {
                    private bool $raced = false;

                    #[Override]
                    public function prepare(string $sql): Statement
                    {
                        if (!$this->raced && str_starts_with($sql, 'SELECT target_id')) {
                            $this->raced = true;
                            parent::exec("INSERT INTO phil_content_transfer_identities (origin, kind, source_id, target_id) VALUES ('site-a.example', 'page', '42', 'r0')");

                            return parent::prepare($sql.' AND 1 = 0');
                        }

                        return parent::prepare($sql);
                    }
                };
            }
        };
    }
}
