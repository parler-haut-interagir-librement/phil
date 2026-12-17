<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Messenger;

use Override;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Symfony\Component\Messenger\Attribute\AsMessageMiddleware;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Stamp\StampInterface;

/**
 * Stamps a message with the tenant it is dispatched in, the moment it is dispatched.
 *
 * Before `dispatch_after_current_bus`, which holds back a message dispatched with `DispatchAfterCurrentBusStamp` until
 * the message being handled is: by then, a worker has left the tenant of that message, and the one held back would
 * carry no tenant. {@see TenantMiddleware} handles it in the tenant of its stamp.
 *
 * The tenant comes from the context, never from the message being handled: a handler that enters another tenant
 * dispatches in that one, which is why the stamp is not one of Messenger's propagated stamps.
 */
#[AsMessageMiddleware(bus: '*', before: 'dispatch_after_current_bus')]
final readonly class TenantStampMiddleware implements MiddlewareInterface
{
    public function __construct(
        private TenantContext $context,
    ) {
    }

    #[Override]
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $tenant = $this->context->current();

        if ($tenant instanceof TenantId && !$envelope->last(ReceivedStamp::class) instanceof StampInterface && !$envelope->last(TenantStamp::class) instanceof StampInterface) {
            $envelope = $envelope->with(new TenantStamp($tenant->value));
        }

        return $stack->next()->handle($envelope, $stack);
    }
}
