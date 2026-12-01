<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Phil\TenancyBundle\Application\TenantContext;
use Psr\Log\LoggerInterface;

/**
 * Ends the unit of work of a request, a command or a message on clean connections: a transaction still open on the
 * connection that follows the tenant, or on the bundle's own connection to the shared database, is rolled back, then
 * the tenant is left, which returns the connection to the shared database.
 *
 * Listens to `kernel.terminate`, after the application's own listeners, and to `console.terminate`, before the tenant
 * of the command is left. A message a Messenger worker consumed is ended by `RollBackOpenTransactionsMiddleware`, in the
 * process that handled it, a child of the pool included, which calls {@see self::rollBack()} before the tenant
 * middleware leaves the tenant. In a worker, the next request, command or message would otherwise find the transaction,
 * and the locks it holds, of the previous one: the kernel's reset only comes with the next request, and a worker run
 * with `--no-reset` never resets.
 *
 * - **Every level.** A transaction is rolled back as many times as it is nested, savepoints first.
 * - **A connection that cannot roll back is closed.** The server rolls back what a lost or broken connection had open;
 *   the next statement opens a new one.
 * - **Nothing to do, nothing done.** A connection never opened in this process is not created, and one with no
 *   transaction, or closed, is left as it is.
 * - **The tenant only.** The warning names the tenant whose unit of work left the transaction open — the active one,
 *   or the one a message was stamped with — never a statement, a row, a host or an account.
 */
final readonly class RollBackOpenTransactions
{
    /**
     * @param iterable<Connection> $connections the connections that are already open in this process, the others skipped
     */
    public function __construct(
        private iterable $connections,
        private TenantContext $context,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Ends a request or a command: rolls back the transactions still open, then leaves the tenant.
     */
    public function endUnitOfWork(): void
    {
        $this->rollBack();
        $this->context->leave();
    }

    /**
     * Rolls back the transactions still open, and leaves the tenant as it is.
     *
     * @param ?string $tenant the reference of the tenant the unit of work was stamped with, which the warning names when
     *                        no tenant is active
     */
    public function rollBack(?string $tenant = null): void
    {
        $tenant = $this->context->current()->value ?? $tenant;

        foreach ($this->connections as $connection) {
            $this->rollBackConnection($connection, $tenant);
        }
    }

    private function rollBackConnection(Connection $connection, ?string $tenant): void
    {
        $levels = $connection->getTransactionNestingLevel();

        if (0 === $levels) {
            return;
        }

        $this->logger?->warning('A transaction was still open at the end of the unit of work of the tenant "{tenant}": it is rolled back.', ['tenant' => $tenant]);

        try {
            // Bounded by the levels open now: a connection without autocommit begins a new transaction after each one.
            for (; $levels > 0; --$levels) {
                $connection->rollBack();
            }
        } catch (DbalException) {
            $connection->close();
        }
    }
}
