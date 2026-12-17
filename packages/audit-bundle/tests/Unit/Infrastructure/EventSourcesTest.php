<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit\Infrastructure;

use LogicException;
use Override;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Application\Contract\ActorResolver;
use Phil\AuditBundle\Application\Contract\ImpersonatorResolver;
use Phil\AuditBundle\Application\Contract\TransactionScope;
use Phil\AuditBundle\Application\Message\AuditRecorded;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Chain\Facts;
use Phil\AuditBundle\Domain\Chain\Subject;
use Phil\AuditBundle\Infrastructure\Console\ConsoleAuditListener;
use Phil\AuditBundle\Infrastructure\Messenger\MessengerAuditListener;
use Phil\AuditBundle\Infrastructure\Security\SecurityAuditListener;
use Phil\AuditBundle\Infrastructure\Transaction\TransactionIds;
use Phil\AuditBundle\Infrastructure\Transaction\TransactionStamp;
use Phil\AuditBundle\Tests\Unit\Fixture\ActorUser;
use Phil\AuditBundle\Tests\Unit\Fixture\InMemoryAuditRows;
use Phil\AuditBundle\Tests\Unit\Fixture\JsonSerializer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\SendMessageToTransportsEvent;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;
use Symfony\Component\Security\Http\Event\SwitchUserEvent;

#[CoversClass(SecurityAuditListener::class)]
#[CoversClass(ConsoleAuditListener::class)]
#[CoversClass(MessengerAuditListener::class)]
#[CoversClass(TransactionIds::class)]
#[CoversClass(TransactionStamp::class)]
#[CoversClass(AuditTrail::class)]
final class EventSourcesTest extends TestCase
{
    private InMemoryAuditRows $rows;

    private AuditTrail $trail;

    #[Override]
    protected function setUp(): void
    {
        $this->rows = new InMemoryAuditRows();
        $this->trail = new AuditTrail($this->rows, new JsonSerializer(), new MockClock());
    }

    public function testLoginsAndLogoutsNameTheAccountByItsIdentifierOnly(): void
    {
        $listener = new SecurityAuditListener($this->trail, 'security');
        $authenticator = $this->authenticator();
        $passport = new SelfValidatingPassport(new UserBadge('ada@example.org'));
        $request = new Request();

        $listener->onLoginSuccess(new LoginSuccessEvent($authenticator, $passport, $this->token(new ActorUser('acct-1')), $request, null, 'main'));
        $listener->onLoginSuccess(new LoginSuccessEvent($authenticator, $passport, $this->token(new InMemoryUser('ada@example.org', null)), $request, null, 'main'));
        $listener->onLoginFailure(new LoginFailureEvent(new BadCredentialsException('ada@example.org is wrong'), $authenticator, $request, null, 'admin', $passport));
        $listener->onLogout(new LogoutEvent($request, $this->token(new ActorUser('acct-1'))));
        $listener->onLogout(new LogoutEvent($request, null));

        $rows = $this->rows('security');
        self::assertSame(['security.login', 'security.login', 'security.login_failure', 'security.logout', 'security.logout'], array_map(static fn (AuditRow $row): ?string => $row->facts->action, $rows));
        self::assertSame(['acct-1', null, null, 'acct-1', null], array_map(static fn (AuditRow $row): ?string => $row->facts->actor, $rows));
        self::assertSame(['authenticator' => $authenticator::class, 'firewall' => 'main'], $this->payload($rows[0]));
        self::assertSame(['authenticator' => $authenticator::class, 'firewall' => 'admin', 'reason' => 'Invalid credentials.'], $this->payload($rows[2]));
        self::assertSame([], $this->payload($rows[3]));

        foreach ($rows as $row) {
            self::assertStringNotContainsString('ada@example.org', $row->payload);
        }
    }

    public function testASwitchNamesTheImpersonatorAndTheAccountTaken(): void
    {
        $listener = new SecurityAuditListener($this->trail, 'security');
        $original = $this->token(new ActorUser('acct-admin'));
        $switched = new SwitchUserToken(new ActorUser('acct-7'), 'main', [], $original);

        $listener->onSwitchUser(new SwitchUserEvent(new Request(), new ActorUser('acct-7'), $switched));
        $listener->onSwitchUser(new SwitchUserEvent(new Request(), new ActorUser('acct-admin'), $original));
        $listener->onSwitchUser(new SwitchUserEvent(new Request(), new InMemoryUser('bob@example.org', null)));

        $rows = $this->rows('security');
        self::assertSame(['security.switch_user', 'security.switch_user_exit', 'security.switch_user_exit'], array_map(static fn (AuditRow $row): ?string => $row->facts->action, $rows));
        self::assertSame(['acct-admin', 'acct-admin', null], array_map(static fn (AuditRow $row): ?string => $row->facts->actor, $rows));
        self::assertSame([SecurityAuditListener::ACCOUNT, 'acct-7'], [$rows[0]->facts->subject?->type, $rows[0]->facts->subject?->id]);
        self::assertSame('acct-admin', $rows[1]->facts->subject?->id);
        self::assertNull($rows[2]->facts->subject);
        self::assertSame('account', SecurityAuditListener::ACCOUNT);
    }

    public function testTheEndOfACommandIsRecordedWithItsExitCode(): void
    {
        $listener = new ConsoleAuditListener($this->trail, 'console', ['app:heartbeat'], $this->actor());
        $input = new ArrayInput([]);
        $output = new NullOutput();

        $listener(new ConsoleTerminateEvent(new Command('app:import'), $input, $output, 3));
        $listener(new ConsoleTerminateEvent(new Command('app:import'), $input, $output, 130, 2));
        $listener(new ConsoleTerminateEvent(new Command('app:heartbeat'), $input, $output, 0));
        $listener(new ConsoleTerminateEvent(new Command(), $input, $output, 0));

        $rows = $this->rows('console');
        self::assertCount(2, $rows);
        self::assertSame(['console.command', 'robot'], [$rows[0]->facts->action, $rows[0]->facts->actor]);
        self::assertSame(['command' => 'app:import', 'exit_code' => 3, 'signal' => null], $this->payload($rows[0]));
        self::assertSame(['command' => 'app:import', 'exit_code' => 130, 'signal' => 2], $this->payload($rows[1]));

        new ConsoleAuditListener($this->trail, 'bare')(new ConsoleTerminateEvent(new Command('app:import'), $input, $output, 0));
        self::assertNull($this->rows('bare')[0]->facts->actor);
    }

    public function testMessagesAreRecordedByTheirClassNeverTheirContent(): void
    {
        $listener = new MessengerAuditListener($this->trail, 'messages', [RuntimeException::class], $this->actor());
        $message = new stdClass();
        $message->email = 'ada@example.org';

        $envelope = new Envelope($message);

        $listener->onSent(new SendMessageToTransportsEvent($envelope, ['async' => new InMemoryTransport(), 'audit' => new InMemoryTransport()]));
        $listener->onHandled(new WorkerMessageHandledEvent($envelope, 'async'));

        $failed = new WorkerMessageFailedEvent($envelope, 'async', new HandlerFailedException($envelope, [new LogicException('ada@example.org'), new RuntimeException()]));
        $failed->setForRetry();

        $listener->onFailed($failed);
        $listener->onFailed(new WorkerMessageFailedEvent($envelope, 'async', new RuntimeException('down')));
        $listener->onHandled(new WorkerMessageHandledEvent(new Envelope(new AuditRecorded('orders', 1)), 'async'));
        $listener->onHandled(new WorkerMessageHandledEvent(new Envelope(new RuntimeException()), 'async'));

        $rows = $this->rows('messages');
        self::assertSame(['messenger.sent', 'messenger.handled', 'messenger.failed', 'messenger.failed'], array_map(static fn (AuditRow $row): ?string => $row->facts->action, $rows));
        self::assertSame('robot', $rows[0]->facts->actor);
        self::assertSame(['message' => stdClass::class, 'transports' => 'async,audit'], $this->payload($rows[0]));
        self::assertSame(['message' => stdClass::class, 'receiver' => 'async'], $this->payload($rows[1]));
        self::assertSame(['error' => LogicException::class, 'message' => stdClass::class, 'receiver' => 'async', 'will_retry' => true], $this->payload($rows[2]));
        self::assertSame(['error' => RuntimeException::class, 'message' => stdClass::class, 'receiver' => 'async', 'will_retry' => false], $this->payload($rows[3]));

        foreach ($rows as $row) {
            self::assertStringNotContainsString('ada@example.org', $row->payload);
        }

        new MessengerAuditListener($this->trail, 'bare')->onHandled(new WorkerMessageHandledEvent($envelope, 'async'));
        self::assertNull($this->rows('bare')[0]->facts->actor);
    }

    public function testUnitsOfWorkNestAndEnd(): void
    {
        $ids = new TransactionIds();
        self::assertNull($ids->current());

        $kernel = self::createStub(HttpKernelInterface::class);
        $ids->onRequest(new RequestEvent($kernel, new Request(), HttpKernelInterface::MAIN_REQUEST));
        $request = $ids->current();
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', (string) $request);

        $ids->onRequest(new RequestEvent($kernel, new Request(), HttpKernelInterface::SUB_REQUEST));
        self::assertSame($request, $ids->current(), 'A sub-request belongs to the main one.');

        $ids->begin();
        $inner = $ids->current();
        self::assertNotSame($request, $inner);
        $ids->end();
        self::assertSame($request, $ids->current());

        $ids->begin();
        $ids->reset();
        self::assertNull($ids->current());
    }

    public function testEachEventCarriesItsUnitOfWork(): void
    {
        $scope = new class implements TransactionScope {
            public ?string $id = 'tx-1';

            #[Override]
            public function current(): ?string
            {
                return $this->id;
            }
        };
        $trail = new AuditTrail($this->rows, new JsonSerializer(), new MockClock(), transactions: $scope);

        $trail->record('orders', ['total' => 5]);
        $trail->record('orders', [AuditTrail::TRANSACTION_FIELD => 'own']);

        $scope->id = null;
        $trail->record('orders', ['total' => 6]);
        $trail->recordDiscontinuity('orders', 'restore');

        $rows = $this->rows('orders');
        self::assertSame(['total' => 5, 'transaction_id' => 'tx-1'], $this->payload($rows[0]));
        self::assertSame(['transaction_id' => 'own'], $this->payload($rows[1]));
        self::assertSame(['total' => 6], $this->payload($rows[2]));
        self::assertSame(['discontinuity' => 'restore'], $this->payload($rows[3]));
        self::assertSame('transaction_id', AuditTrail::TRANSACTION_FIELD);
    }

    public function testAMessageCarriesTheUnitOfWorkThatSentItToItsWorker(): void
    {
        $ids = new TransactionIds();
        $message = new stdClass();
        $sending = new SendMessageToTransportsEvent(new Envelope($message), []);

        $ids->onSend($sending);
        self::assertNull($sending->getEnvelope()->last(TransactionStamp::class), 'Outside a unit of work, nothing to carry.');

        $ids->begin();
        $request = (string) $ids->current();
        $ids->onSend($sending);
        self::assertSame($request, $sending->getEnvelope()->last(TransactionStamp::class)?->transactionId);
        self::assertSame($message, $sending->getEnvelope()->getMessage());

        $retried = new SendMessageToTransportsEvent(new Envelope($message, [new TransactionStamp('first')]), []);
        $ids->onSend($retried);
        self::assertSame(['first'], array_map(static fn (TransactionStamp $stamp): string => $stamp->transactionId, $retried->getEnvelope()->all(TransactionStamp::class)), 'A message stamped already keeps its own.');
        $ids->reset();

        $ids->onReceived(new WorkerMessageReceivedEvent($sending->getEnvelope(), 'async'));
        self::assertSame($request, $ids->current(), 'The worker opens the unit of work of the request.');
        $ids->begin();
        $ids->onSend($inner = new SendMessageToTransportsEvent(new Envelope($message), []));
        self::assertNotSame($request, $inner->getEnvelope()->last(TransactionStamp::class)?->transactionId);
        $ids->end();
        $ids->end();
        self::assertNull($ids->current());

        foreach ([new Envelope($message), new Envelope($message, [new TransactionStamp("x\n")]), new Envelope($message, [new TransactionStamp(str_repeat('a', 65))])] as $envelope) {
            $ids->onReceived(new WorkerMessageReceivedEvent($envelope, 'async'));
            self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', (string) $ids->current(), 'No stamp, or one that is not an identifier: a unit of its own.');
            $ids->end();
        }

        $ids->onReceived(new WorkerMessageReceivedEvent(new Envelope($message, [new TransactionStamp('older'), new TransactionStamp(str_repeat('b', 64))]), 'async'));
        self::assertSame(str_repeat('b', 64), $ids->current(), 'The last stamp counts.');
    }

    public function testAnEventUnderAnAccountTakenNamesTheImpersonator(): void
    {
        $impersonators = new class implements ImpersonatorResolver {
            public ?string $id = 'acct-admin';

            #[Override]
            public function current(): ?string
            {
                return $this->id;
            }
        };
        $trail = new AuditTrail($this->rows, new JsonSerializer(), new MockClock(), impersonators: $impersonators);

        $trail->record('orders', ['total' => 5], Facts::of('order.paid', 'acct-7'));
        $trail->record('orders', [AuditTrail::IMPERSONATOR_FIELD => 'own']);
        $trail->recordRead('orders', 'order.invoice', Subject::of('order', '42'), 'acct-7');

        $impersonators->id = null;
        $trail->record('orders', ['total' => 6]);
        $trail->recordDiscontinuity('orders', 'restore');

        $rows = $this->rows('orders');
        self::assertSame(['impersonator_identifier' => 'acct-admin', 'total' => 5], $this->payload($rows[0]));
        self::assertSame('acct-7', $rows[0]->facts->actor, 'The actor is the account taken.');
        self::assertSame(['impersonator_identifier' => 'own'], $this->payload($rows[1]));
        self::assertSame(['impersonator_identifier' => 'acct-admin'], $this->payload($rows[2]));
        self::assertSame(['total' => 6], $this->payload($rows[3]));
        self::assertSame(['discontinuity' => 'restore'], $this->payload($rows[4]));
        self::assertSame('impersonator_identifier', AuditTrail::IMPERSONATOR_FIELD);
    }

    private function actor(): ActorResolver
    {
        return new class implements ActorResolver {
            #[Override]
            public function current(): string
            {
                return 'robot';
            }
        };
    }

    private function token(UserInterface $user): TokenInterface
    {
        return new UsernamePasswordToken($user, 'main');
    }

    private function authenticator(): AuthenticatorInterface
    {
        return new class implements AuthenticatorInterface {
            #[Override]
            public function supports(Request $request): bool
            {
                return true;
            }

            #[Override]
            public function authenticate(Request $request): Passport
            {
                throw new BadCredentialsException();
            }

            #[Override]
            public function createToken(Passport $passport, string $firewallName): TokenInterface
            {
                throw new BadCredentialsException();
            }

            #[Override]
            public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
            {
                return null;
            }

            #[Override]
            public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
            {
                return null;
            }
        };
    }

    /**
     * @return list<AuditRow>
     */
    private function rows(string $segment): array
    {
        return iterator_to_array($this->rows->rows($segment), false);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(AuditRow $row): array
    {
        /** @var array<string, mixed> */
        return json_decode($row->payload, true, flags: \JSON_THROW_ON_ERROR);
    }
}
