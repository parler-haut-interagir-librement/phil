<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Messenger;

use Override;
use Phil\TenancyBundle\Application\Contract\TenantScope;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Symfony\Component\Messenger\Attribute\AsMessageMiddleware;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\ConsumedByWorkerStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Stamp\StampInterface;

/**
 * Carries the active tenant across a transport: a message {@see TenantStampMiddleware} stamped with the tenant it was
 * dispatched in is handled in that tenant once received from a transport. A message received without a stamp is
 * handled in the tenant active then — none in a worker, where the Doctrine filter fails closed. A stamped message
 * dispatched in no tenant, such as one held back by `DispatchAfterCurrentBusStamp` until a worker has left the tenant
 * of the message that dispatched it, is handled in the tenant of its stamp too; dispatched in a tenant, in that tenant.
 *
 * A message a worker consumed is a unit of work of its own: whatever happens in its handlers, the tenant is left once
 * it is handled or has failed, in the process that handled it. With `messenger:consume --concurrency`, that process is
 * a child of the pool, where the worker events that end a message are not dispatched, and the services are reset
 * every N messages with `--no-reset=N`, or never with `--no-reset`: the next message of that child, of any tenant,
 * starts in none. A message received from the `sync://` transport, in a request or a command, returns to the tenant
 * that was active before it.
 *
 * On every bus, in front of the middleware that opens, pings or closes a Doctrine connection, so that the connection is
 * the tenant's: an application whose bus configuration lists it keeps it where the configuration puts it.
 */
#[AsMessageMiddleware(bus: '*', before: self::BEFORE)]
final readonly class TenantMiddleware implements MiddlewareInterface
{
    /**
     * The Doctrine middleware this one runs before, as a bus configuration names them: those of an entity manager, then
     * those of a DBAL connection alone.
     */
    public const array BEFORE = [
        'doctrine_ping_connection',
        'doctrine_close_connection',
        'doctrine_open_transaction_logger',
        'doctrine_transaction',
        'doctrine_dbal_ping_connection',
        'doctrine_dbal_close_connection',
        'doctrine_dbal_open_transaction_logger',
        'doctrine_dbal_transaction',
    ];

    public function __construct(
        private TenantContext $context,
        private ?TenantScope $scope = null,
    ) {
    }

    #[Override]
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $stamp = $envelope->last(TenantStamp::class);

        if (!$envelope->last(ReceivedStamp::class) instanceof StampInterface) {
            if ($stamp instanceof StampInterface && !$this->context->current() instanceof TenantId) {
                return $this->context->within(TenantId::fromString($stamp->tenant), static fn (): Envelope => $stack->next()->handle($envelope, $stack));
            }

            return $stack->next()->handle($envelope, $stack);
        }

        if ($envelope->last(ConsumedByWorkerStamp::class) instanceof StampInterface) {
            return $this->consumed($envelope, $stack, $stamp);
        }

        if (!$stamp instanceof StampInterface) {
            return $stack->next()->handle($envelope, $stack);
        }

        return $this->context->within(TenantId::fromString($stamp->tenant), static fn (): Envelope => $stack->next()->handle($envelope, $stack));
    }

    /**
     * Handles a message a worker consumed in the tenant of its stamp, or in the worker's, then leaves the tenant, even
     * when the handlers entered another one or failed.
     */
    private function consumed(Envelope $envelope, StackInterface $stack, ?TenantStamp $stamp): Envelope
    {
        try {
            $handle = static fn (): Envelope => $stack->next()->handle($envelope, $stack);

            if (!$stamp instanceof TenantStamp) {
                return $handle();
            }

            $tenant = TenantId::fromString($stamp->tenant);
            $this->context->enter($tenant);

            return $this->scope instanceof TenantScope ? $this->scope->run($tenant, $handle) : $handle();
        } finally {
            $this->context->leave();
        }
    }
}
