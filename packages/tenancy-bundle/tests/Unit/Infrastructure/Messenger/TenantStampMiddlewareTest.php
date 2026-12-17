<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Messenger;

use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Messenger\TenantStamp;
use Phil\TenancyBundle\Infrastructure\Messenger\TenantStampMiddleware;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;
use Symfony\Component\Messenger\Attribute\AsMessageMiddleware;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\StackMiddleware;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

#[CoversClass(TenantStampMiddleware::class)]
final class TenantStampMiddlewareTest extends TestCase
{
    public function testItGoesOnEveryBusBeforeTheMessagesAreHeldBack(): void
    {
        $attributes = new ReflectionClass(TenantStampMiddleware::class)->getAttributes(AsMessageMiddleware::class);
        self::assertCount(1, $attributes);
        $attribute = $attributes[0]->newInstance();

        self::assertSame('*', $attribute->bus);
        self::assertSame('dispatch_after_current_bus', $attribute->before);
        self::assertNull($attribute->after);
    }

    public function testAMessageDispatchedInATenantIsStamped(): void
    {
        $envelope = $this->dispatch($this->context('retail'), new Envelope(new stdClass()));

        self::assertSame(['retail'], $this->tenants($envelope));
    }

    public function testAStampAlreadyThereIsKept(): void
    {
        $envelope = $this->dispatch($this->context('retail'), new Envelope(new stdClass(), [new TenantStamp('wholesale')]));

        self::assertSame(['wholesale'], $this->tenants($envelope));
    }

    public function testAMessageDispatchedInNoTenantIsNotStamped(): void
    {
        $envelope = $this->dispatch(new TenantContext(), new Envelope(new stdClass()));

        self::assertSame([], $this->tenants($envelope));
    }

    public function testAReceivedMessageIsNotStamped(): void
    {
        // Received without a stamp, it was dispatched in no tenant: the tenant of the worker is not its own.
        $envelope = $this->dispatch($this->context('retail'), new Envelope(new stdClass(), [new ReceivedStamp('async')]));

        self::assertSame([], $this->tenants($envelope));
    }

    private function dispatch(TenantContext $context, Envelope $envelope): Envelope
    {
        // A bus hands the first middleware a stack that stands on it; the end of the stack returns the envelope.
        return new TenantStampMiddleware($context)->handle($envelope, new StackMiddleware([new TenantStampMiddleware($context)]));
    }

    /**
     * @return list<string>
     */
    private function tenants(Envelope $envelope): array
    {
        return array_map(static fn (TenantStamp $stamp): string => $stamp->tenant, $envelope->all(TenantStamp::class));
    }

    private function context(string $tenant): TenantContext
    {
        $context = new TenantContext();
        $context->enter(TenantId::fromString($tenant));

        return $context;
    }
}
