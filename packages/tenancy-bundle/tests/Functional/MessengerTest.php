<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional;

use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Messenger\TenantMiddleware;
use Phil\TenancyBundle\Infrastructure\Messenger\TenantStamp;
use Phil\TenancyBundle\Tests\Functional\App\CountInvoices;
use Phil\TenancyBundle\Tests\Functional\App\CountInvoicesHandler;
use Phil\TenancyBundle\Tests\Functional\App\RemindCustomers;
use Phil\TenancyBundle\Tests\Functional\App\TallyInvoicesHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * A message dispatched in a tenant, sent to a transport, then received by a worker that acts in no tenant: it
 * is handled in the tenant it was dispatched in, and the worker returns to none. The messages its handler dispatches
 * keep that tenant, those held back until it is handled included.
 */
#[CoversClass(TenantMiddleware::class)]
#[CoversClass(TenantStamp::class)]
final class MessengerTest extends FunctionalTestCase
{
    public function testAMessageIsHandledInTheTenantItWasDispatchedIn(): void
    {
        $context = $this->service(TenantContext::class, TenantContext::class);
        $context->within(TenantId::fromString('retail'), fn (): Envelope => $this->bus()->dispatch(new CountInvoices()));
        $this->bus()->dispatch(new CountInvoices());

        self::assertQueuedMessageCount(2, 'async', CountInvoices::class);
        [$inRetail, $inNone] = self::getQueuedMessages('async');
        self::assertSame('retail', $inRetail->last(TenantStamp::class)?->tenant);
        self::assertNull($inNone->last(TenantStamp::class));

        self::assertSame(2, self::consumeQueuedMessages('async'));

        self::assertSame([['retail', 2], [null, 0]], $this->service(CountInvoicesHandler::class, CountInvoicesHandler::class)->handled);
        self::assertNull($context->current());
    }

    public function testTheMessagesAHandlerDispatchesKeepItsTenant(): void
    {
        $context = $this->service(TenantContext::class, TenantContext::class);
        $context->within(TenantId::fromString('retail'), fn (): Envelope => $this->bus()->dispatch(new RemindCustomers()));

        self::assertSame(1, self::consumeQueuedMessages('async', 1));

        // Held back by DispatchAfterCurrentBusStamp, then handled in the worker once the message that dispatched it is.
        self::assertSame([['retail', 2]], $this->service(TallyInvoicesHandler::class, TallyInvoicesHandler::class)->handled);
        self::assertNull($context->current());

        $sent = self::getQueuedMessages('async');
        self::assertCount(2, $sent);
        self::assertSame(['retail', 'wholesale'], array_map(static fn (Envelope $envelope): ?string => $envelope->last(TenantStamp::class)?->tenant, $sent));

        self::assertSame(2, self::consumeQueuedMessages('async'));
        self::assertSame([['retail', 2], ['wholesale', 1]], $this->service(CountInvoicesHandler::class, CountInvoicesHandler::class)->handled);
        self::assertNull($context->current());
    }

    private function bus(): MessageBusInterface
    {
        return $this->service('messenger.bus.default', MessageBusInterface::class);
    }
}
