<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Infrastructure\Messenger;

use Override;
use Phil\TenancyBundle\Infrastructure\Messenger\TenantMiddleware;
use Phil\TenancyBundle\Infrastructure\Messenger\TenantStamp;
use Phil\TenancyDatabaseBundle\Infrastructure\Doctrine\RollBackOpenTransactions;
use Symfony\Component\Messenger\Attribute\AsMessageMiddleware;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\ConsumedByWorkerStamp;
use Symfony\Component\Messenger\Stamp\StampInterface;

/**
 * Ends a message a worker consumed on clean connections: once it is handled or has failed, a transaction its handlers
 * left open is rolled back by {@see RollBackOpenTransactions}, while the message's tenant is still active, then the
 * tenant middleware of `phil/tenancy-bundle` leaves the tenant.
 *
 * It runs in the process that handles the message: the worker itself, or a child of the pool of
 * `messenger:consume --concurrency`, where the worker events that end a message are not dispatched and the services
 * are reset every N messages with `--no-reset=N`, or never with `--no-reset`. The next message of that process, of
 * whichever tenant, never runs inside the transaction, or behind the locks, of the previous one.
 *
 * A message dispatched, or received from the `sync://` transport inside a request or a command, is passed on untouched:
 * the transaction it runs in belongs to that request or command, which ends it.
 *
 * On every bus, after the tenant middleware, and in front of the Doctrine middleware, so that `doctrine_transaction`
 * commits or rolls back its own transaction first: an application whose bus configuration lists it keeps it where the
 * configuration puts it.
 */
#[AsMessageMiddleware(bus: '*', before: TenantMiddleware::BEFORE, after: TenantMiddleware::class)]
final readonly class RollBackOpenTransactionsMiddleware implements MiddlewareInterface
{
    public function __construct(
        private RollBackOpenTransactions $rollback,
    ) {
    }

    #[Override]
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        if (!$envelope->last(ConsumedByWorkerStamp::class) instanceof StampInterface) {
            return $stack->next()->handle($envelope, $stack);
        }

        try {
            return $stack->next()->handle($envelope, $stack);
        } finally {
            $this->rollback->rollBack($envelope->last(TenantStamp::class)?->tenant);
        }
    }
}
