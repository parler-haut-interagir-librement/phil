<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\RetryableException;
use Override;
use Phil\InvoicingBundle\Application\Port\InvoiceTransactions;
use Phil\InvoicingBundle\Domain\Exception\InvoiceBusy;

/**
 * Runs each change in a transaction of the connection, nested in the caller's when one is open: the number
 * phil/commerce-bundle takes for an invoice is locked and given back on the same connection.
 *
 * A change the database gives up for another one, on a deadlock or a locked SQLite file, is run again from its start:
 * it reads the invoice anew, and its number was given back. Inside a transaction already open, only the owner of that
 * transaction can begin again, and the database's exception reaches them.
 */
final readonly class DbalTransactions implements InvoiceTransactions
{
    /** The times a change is run, the first one included. */
    public const int MAX_ATTEMPTS = 5;

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function run(Closure $change): mixed
    {
        if ($this->connection->isTransactionActive()) {
            return $this->connection->transactional(static fn (): mixed => $change());
        }

        for ($attempt = 1;; ++$attempt) {
            try {
                return $this->connection->transactional(static fn (): mixed => $change());
            } catch (RetryableException $exception) {
                if ($attempt >= self::MAX_ATTEMPTS) {
                    throw InvoiceBusy::after($attempt, $exception);
                }
            }
        }
    }
}
