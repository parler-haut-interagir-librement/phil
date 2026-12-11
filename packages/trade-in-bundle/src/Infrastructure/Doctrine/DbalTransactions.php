<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\DBAL\Connection;
use Override;
use Phil\TradeInBundle\Application\Port\TradeInTransactions;

/**
 * Runs each change in a transaction of the connection, nested in the caller's when one is open. On the connection of
 * phil/commerce-stored-value-bundle, the credit of a trade-in and its payment are committed together.
 */
final readonly class DbalTransactions implements TradeInTransactions
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function run(Closure $change): mixed
    {
        return $this->connection->transactional(static fn (): mixed => $change());
    }
}
