<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\DBAL\Connection;
use Override;
use Phil\InvoicingBundle\Application\Port\InvoiceTransactions;

/**
 * Runs each change in a transaction of the connection, nested in the caller's when one is open: the number
 * phil/commerce-bundle takes for an invoice is locked and given back on the same connection.
 */
final readonly class DbalTransactions implements InvoiceTransactions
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
