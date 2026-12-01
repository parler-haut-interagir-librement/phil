<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Unit\Infrastructure\Messenger;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Override;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Messenger\TenantMiddleware;
use Phil\TenancyBundle\Infrastructure\Messenger\TenantStamp;
use Phil\TenancyDatabaseBundle\Infrastructure\Doctrine\RollBackOpenTransactions;
use Phil\TenancyDatabaseBundle\Infrastructure\Messenger\RollBackOpenTransactionsMiddleware;
use Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\RecordingLogger;
use Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\WatchingActivation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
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
use Symfony\Component\Messenger\Stamp\StampInterface;

/**
 * The middleware between the tenant middleware and the handlers, as a bus orders them: the handlers stand in for the
 * rest of the bus.
 */
#[CoversClass(RollBackOpenTransactionsMiddleware::class)]
final class RollBackOpenTransactionsMiddlewareTest extends TestCase
{
    private const string WARNING = 'A transaction was still open at the end of the unit of work of the tenant "{tenant}": it is rolled back.';

    private Connection $connection;

    private WatchingActivation $activation;

    private TenantContext $context;

    private RecordingLogger $logger;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement('CREATE TABLE note (text VARCHAR(255))');

        $this->activation = new WatchingActivation($this->connection);
        $this->context = new TenantContext([$this->activation]);
        $this->logger = new RecordingLogger();
    }

    public function testItGoesOnEveryBusAfterTheTenantMiddlewareAndBeforeTheDoctrineMiddleware(): void
    {
        $attributes = new ReflectionClass(RollBackOpenTransactionsMiddleware::class)->getAttributes(AsMessageMiddleware::class);
        self::assertCount(1, $attributes);
        $attribute = $attributes[0]->newInstance();

        self::assertSame('*', $attribute->bus);
        self::assertSame(TenantMiddleware::BEFORE, $attribute->before);
        self::assertSame(TenantMiddleware::class, $attribute->after);
    }

    public function testATransactionLeftOpenByAConsumedMessageIsRolledBackBeforeTheTenantIsLeft(): void
    {
        $this->dispatch($this->consumed('retail'), $this->leaveOpen(...));

        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame(0, $this->notes());
        self::assertSame([0], $this->activation->left, 'Rolled back while the tenant of the message is still active.');
        self::assertNull($this->context->current());
        self::assertSame([[LogLevel::WARNING, self::WARNING, ['tenant' => 'retail']]], $this->logger->records);
    }

    public function testATransactionLeftOpenByAFailedMessageIsRolledBackAndTheFailureGoesThrough(): void
    {
        $failure = new RuntimeException('The handler failed.');

        try {
            $this->dispatch($this->consumed('retail'), function () use ($failure): never {
                $this->leaveOpen();

                throw $failure;
            });
            self::fail('The failure of the handler goes through.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($failure, $runtimeException);
        }

        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame(0, $this->notes());
        self::assertSame([0], $this->activation->left);
    }

    public function testTheWarningNamesTheTenantOfTheStampWhenTheHandlersLeftTheTenant(): void
    {
        $this->dispatch($this->consumed('wholesale'), function (): void {
            $this->leaveOpen();
            $this->context->leave();
        });

        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame([[LogLevel::WARNING, self::WARNING, ['tenant' => 'wholesale']]], $this->logger->records);
    }

    public function testAConsumedMessageWithoutTenantStampIsRolledBackWithoutAnyTenant(): void
    {
        $envelope = $this->dispatch(new Envelope(new stdClass(), [new ReceivedStamp('async'), new ConsumedByWorkerStamp()]), $this->leaveOpen(...));

        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame([[LogLevel::WARNING, self::WARNING, ['tenant' => null]]], $this->logger->records);
        self::assertInstanceOf(StampInterface::class, $envelope->last(ConsumedByWorkerStamp::class));
    }

    public function testTheNextMessageOfTheProcessNeverRunsInsideTheTransactionOfThePreviousOne(): void
    {
        $this->dispatch($this->consumed('retail'), $this->leaveOpen(...));
        $this->dispatch($this->consumed('wholesale'), function (): void {
            $this->connection->executeStatement("INSERT INTO note (text) VALUES ('wholesale')");
        });

        self::assertSame(['wholesale'], $this->connection->fetchFirstColumn('SELECT text FROM note'));
        self::assertFalse($this->connection->isTransactionActive(), 'Committed as it was written, in no transaction of the previous message.');
    }

    public function testAMessageDispatchedInARequestKeepsItsTransaction(): void
    {
        $this->context->enter(TenantId::fromString('retail'));

        $this->dispatch(new Envelope(new stdClass()), $this->leaveOpen(...));
        $this->dispatch(new Envelope(new stdClass(), [new TenantStamp('retail'), new ReceivedStamp('sync')]), static function (): void {
        });

        self::assertTrue($this->connection->isTransactionActive(), 'The transaction of the request, which the request ends.');
        self::assertSame([], $this->logger->records);
        self::assertSame('retail', $this->context->current()?->value);
    }

    public function testAMessageThatLeftNoTransactionLogsNothing(): void
    {
        $envelope = $this->dispatch($this->consumed('retail'), static function (): void {
        });

        self::assertSame([], $this->logger->records);
        self::assertInstanceOf(StampInterface::class, $envelope->last(ConsumedByWorkerStamp::class));
    }

    private function leaveOpen(): void
    {
        $this->connection->beginTransaction();
        $this->connection->executeStatement("INSERT INTO note (text) VALUES ('left open')");
    }

    private function consumed(string $tenant): Envelope
    {
        return new Envelope(new stdClass(), [new TenantStamp($tenant), new ReceivedStamp('async'), new ConsumedByWorkerStamp()]);
    }

    /**
     * @param Closure(): void $handlers
     */
    private function dispatch(Envelope $envelope, Closure $handlers): Envelope
    {
        $handle = new readonly class($handlers) implements MiddlewareInterface {
            public function __construct(
                private Closure $handlers,
            ) {
            }

            #[Override]
            public function handle(Envelope $envelope, StackInterface $stack): Envelope
            {
                ($this->handlers)();

                return $envelope;
            }
        };

        $tenant = new TenantMiddleware($this->context);
        $stack = new StackMiddleware([$tenant, new RollBackOpenTransactionsMiddleware(new RollBackOpenTransactions([$this->connection], $this->context, $this->logger)), $handle]);

        return $tenant->handle($envelope, $stack);
    }

    private function notes(): int
    {
        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM note');
        self::assertIsNumeric($count);

        return (int) $count;
    }
}
