<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Messenger;

use Closure;
use Phil\TenancyBundle\Application\Contract\TenantScope;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Messenger\TenantMiddleware;
use Phil\TenancyBundle\Infrastructure\Messenger\TenantStamp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use stdClass;
use Symfony\Component\Messenger\Attribute\AsMessageMiddleware;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Middleware\StackMiddleware;
use Symfony\Component\Messenger\Stamp\ConsumedByWorkerStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

#[CoversClass(TenantMiddleware::class)]
#[CoversClass(TenantStamp::class)]
final class TenantMiddlewareTest extends TestCase
{
    /** @var list<?string> the tenant active when the next middleware ran */
    private array $seen = [];

    public function testItGoesOnEveryBusBeforeTheDoctrineMiddleware(): void
    {
        $attributes = new ReflectionClass(TenantMiddleware::class)->getAttributes(AsMessageMiddleware::class);
        self::assertCount(1, $attributes);
        $attribute = $attributes[0]->newInstance();

        self::assertSame('*', $attribute->bus);
        self::assertSame([
            'doctrine_ping_connection',
            'doctrine_close_connection',
            'doctrine_open_transaction_logger',
            'doctrine_transaction',
            'doctrine_dbal_ping_connection',
            'doctrine_dbal_close_connection',
            'doctrine_dbal_open_transaction_logger',
            'doctrine_dbal_transaction',
        ], $attribute->before);
        self::assertNull($attribute->after);
    }

    public function testAMessageDispatchedInATenantIsPassedOnInThatTenant(): void
    {
        $context = $this->context('retail');

        $envelope = new TenantMiddleware($context)->handle(new Envelope(new stdClass()), $this->stack($context));

        // TenantStampMiddleware stamps it, earlier on the bus.
        self::assertNull($envelope->last(TenantStamp::class));
        self::assertSame(['retail'], $this->seen);
    }

    public function testAStampAlreadyThereIsKept(): void
    {
        $context = $this->context('retail');

        $envelope = new TenantMiddleware($context)->handle(new Envelope(new stdClass(), [new TenantStamp('wholesale')]), $this->stack($context));

        self::assertSame(['wholesale'], array_map(static fn (TenantStamp $stamp): string => $stamp->tenant, $envelope->all(TenantStamp::class)));
        // Dispatching is not handling: the message is passed on in the dispatcher's tenant.
        self::assertSame(['retail'], $this->seen);
    }

    public function testAMessageDispatchedInNoTenantIsNotStamped(): void
    {
        $context = new TenantContext();

        $envelope = new TenantMiddleware($context)->handle(new Envelope(new stdClass()), $this->stack($context));

        self::assertNull($envelope->last(TenantStamp::class));
        self::assertSame([null], $this->seen);
    }

    public function testAStampedMessageDispatchedInNoTenantIsHandledInTheTenantOfItsStampThenReturnsToNone(): void
    {
        $context = new TenantContext();

        new TenantMiddleware($context)->handle(new Envelope(new stdClass(), [new TenantStamp('retail')]), $this->stack($context));

        self::assertSame(['retail'], $this->seen);
        self::assertNull($context->current());
    }

    public function testAReceivedMessageIsHandledInTheTenantOfItsStamp(): void
    {
        $context = $this->context('outlet');

        new TenantMiddleware($context)->handle(new Envelope(new stdClass(), [new TenantStamp('retail'), new ReceivedStamp('async')]), $this->stack($context));

        self::assertSame(['retail'], $this->seen);
        self::assertSame('outlet', $context->current()?->value);
    }

    public function testAReceivedMessageWithoutAStampIsHandledInTheWorkersTenant(): void
    {
        $context = new TenantContext();

        $envelope = new TenantMiddleware($context)->handle(new Envelope(new stdClass(), [new ReceivedStamp('async')]), $this->stack($context));

        self::assertSame([null], $this->seen);
        self::assertNull($envelope->last(TenantStamp::class));
    }

    public function testAMessageAWorkerConsumedIsHandledInTheTenantOfItsStampThenEndsInNone(): void
    {
        $context = $this->context('outlet');

        new TenantMiddleware($context)->handle($this->consumed(new TenantStamp('retail')), $this->stack($context));

        self::assertSame(['retail'], $this->seen);
        // A unit of work of its own: the next message of the process starts in no tenant, not in the worker's.
        self::assertNull($context->current());
    }

    public function testAMessageAWorkerConsumedIsHandledInTheScopeOfItsTenant(): void
    {
        $context = new TenantContext();
        $scope = new class($context) implements TenantScope {
            /** @var list<array{string, ?string}> the tenant of each work, and the one active when it starts */
            public array $ran = [];

            public function __construct(
                private readonly TenantContext $context,
            ) {
            }

            public function run(TenantId $tenant, callable $work): mixed
            {
                $this->ran[] = [$tenant->value, $this->context->current()?->value];

                return $work();
            }
        };
        $middleware = new TenantMiddleware($context, $scope);

        $middleware->handle($this->consumed(new TenantStamp('retail')), $this->stack($context));
        $middleware->handle($this->consumed(), $this->stack($context));

        self::assertSame([['retail', 'retail']], $scope->ran, 'A message without a stamp has no scope.');
        self::assertSame(['retail', null], $this->seen);
    }

    public function testAMessageAWorkerConsumedEndsInNoTenantWhateverItsHandlersEntered(): void
    {
        $context = new TenantContext();
        $enter = static fn () => $context->enter(TenantId::fromString('wholesale'));

        new TenantMiddleware($context)->handle($this->consumed(new TenantStamp('retail')), $this->stack($context, $enter));
        self::assertNull($context->current(), 'A stamped message.');

        new TenantMiddleware($context)->handle($this->consumed(), $this->stack($context, $enter));
        self::assertNull($context->current(), 'A message without a stamp.');
        self::assertSame(['retail', null], $this->seen);
    }

    public function testAMessageAWorkerConsumedEndsInNoTenantWhenItsHandlersFail(): void
    {
        $context = new TenantContext();
        $failure = new RuntimeException('The handler failed.');

        try {
            new TenantMiddleware($context)->handle($this->consumed(new TenantStamp('retail')), $this->stack($context, static fn (): never => throw $failure));
            self::fail('The failure of the handler goes through.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($failure, $runtimeException);
        }

        self::assertSame(['retail'], $this->seen);
        self::assertNull($context->current());
    }

    public function testAMessageAWorkerConsumedWithoutAStampIsHandledInTheWorkersTenantThenEndsInNone(): void
    {
        $context = $this->context('outlet');

        $envelope = new TenantMiddleware($context)->handle($this->consumed(), $this->stack($context));

        self::assertSame(['outlet'], $this->seen);
        self::assertNull($envelope->last(TenantStamp::class));
        self::assertNull($context->current());
    }

    public function testAMessageOfTheSyncTransportReturnsToTheTenantOfTheRequest(): void
    {
        $context = $this->context('outlet');
        $enter = static fn () => $context->enter(TenantId::fromString('wholesale'));

        new TenantMiddleware($context)->handle(new Envelope(new stdClass(), [new TenantStamp('retail'), new ReceivedStamp('sync')]), $this->stack($context, $enter));

        self::assertSame(['retail'], $this->seen);
        self::assertSame('outlet', $context->current()?->value);
    }

    /**
     * An envelope as a worker hands it to the bus, in its own process or in a child of its pool.
     */
    private function consumed(TenantStamp ...$stamps): Envelope
    {
        return new Envelope(new stdClass(), [...$stamps, new ReceivedStamp('async'), new ConsumedByWorkerStamp()]);
    }

    private function context(string $tenant): TenantContext
    {
        $context = new TenantContext();
        $context->enter(TenantId::fromString($tenant));

        return $context;
    }

    /**
     * A stack whose next middleware records the tenant it runs in, then does what the handlers do.
     *
     * @param ?Closure(): mixed $handlers
     */
    private function stack(TenantContext $context, ?Closure $handlers = null): StackInterface
    {
        $record = function () use ($context, $handlers): void {
            $this->seen[] = $context->current()?->value;

            if ($handlers instanceof Closure) {
                $handlers();
            }
        };

        $recorder = new readonly class($record) implements MiddlewareInterface {
            public function __construct(
                private Closure $record,
            ) {
            }

            public function handle(Envelope $envelope, StackInterface $stack): Envelope
            {
                ($this->record)();

                return $envelope;
            }
        };

        // A bus hands the first middleware a stack that stands on it: `next()` is the second.
        return new StackMiddleware([new TenantMiddleware($context), $recorder]);
    }
}
