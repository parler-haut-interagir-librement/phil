<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\DBAL\Connection;
use Override;
use Phil\ReputationBundle\Application\Contract\LedgerTransactionInterface;

/**
 * A transaction of the ledger's connection, a savepoint when the application's is open.
 */
final readonly class DbalLedgerTransaction implements LedgerTransactionInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function run(Closure $work): mixed
    {
        return $this->connection->transactional(static fn (): mixed => $work());
    }
}
