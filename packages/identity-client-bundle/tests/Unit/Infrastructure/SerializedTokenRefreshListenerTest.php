<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Tests\Unit\Infrastructure;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use Override;
use Phil\IdentityClientBundle\Application\Contract\RefreshOutcomes;
use Phil\IdentityClientBundle\Application\Event\LocalSessionEnded;
use Phil\IdentityClientBundle\Application\Event\LocalSessionEndReason;
use Phil\IdentityClientBundle\Application\Event\RefreshTokenRejected;
use Phil\IdentityClientBundle\Application\Event\TokensRefreshed;
use Phil\IdentityClientBundle\Application\Refresh\RefreshOutcome;
use Phil\IdentityClientBundle\Application\Refresh\RefreshStatus;
use Phil\IdentityClientBundle\Infrastructure\Security\DelegationGuard;
use Phil\IdentityClientBundle\Infrastructure\Security\SerializedTokenRefreshListener;
use Phil\IdentityClientBundle\Infrastructure\Security\TokenAttribute;
use Phil\IdentityClientBundle\Infrastructure\Store\EncryptedRefreshOutcomes;
use Phil\IdentityClientBundle\Tests\Functional\App\FakeOidcProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\PersistingStoreInterface;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcIdToken;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcTokenRefresher;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;
use Symfony\Component\Security\Http\Exception\OidcInvalidGrantException;
use Symfony\Component\Security\Http\Oidc\OidcDiscovery;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Throwable;

#[CoversClass(SerializedTokenRefreshListener::class)]
final class SerializedTokenRefreshListenerTest extends TestCase
{
    private const int NOW = 1_800_000_000;

    private MockClock $clock;

    private TokenStorage $storage;

    private RefreshOutcomes $outcomes;

    private SpyDispatcher $dispatcher;

    private InMemoryStore $store;

    private FakeOidcClient $client;

    private RecordingLogger $logger;

    private MockResponse $discovery;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock(new DateTimeImmutable('@'.self::NOW));
        $this->storage = new TokenStorage();
        $this->outcomes = new EncryptedRefreshOutcomes(new ArrayAdapter(), 120);
        $this->dispatcher = new SpyDispatcher();
        $this->store = new InMemoryStore();
        $this->client = new FakeOidcClient();
        $this->logger = new RecordingLogger();
        $this->discovery = new MockResponse('{"issuer": "https://id.example.test"}');
    }

    public function testSupportsDefersToAuthenticate(): void
    {
        self::assertNull($this->listener()->supports(new Request()));
    }

    public function testNoTokenNothingHappens(): void
    {
        $this->listener()->authenticate($this->event());

        self::assertSame([], $this->client->presented);
    }

    public function testATokenWithoutRefreshTokenIsLeftAlone(): void
    {
        $this->storage->setToken(TokenFixture::token([TokenAttribute::ACCESS_TOKEN_EXPIRES_AT => self::NOW]));

        $this->listener()->authenticate($this->event());

        self::assertSame([], $this->client->presented);
    }

    public function testATokenWithoutExpiryIsLeftAlone(): void
    {
        $this->storage->setToken(TokenFixture::token([TokenAttribute::REFRESH_TOKEN => 'rt1']));

        $this->listener()->authenticate($this->event());

        self::assertSame([], $this->client->presented);
    }

    public function testATokenOutsideTheLeewayIsLeftAlone(): void
    {
        $this->storage->setToken($this->expiring(self::NOW + 31));

        $this->listener()->authenticate($this->event());

        self::assertSame([], $this->client->presented);
    }

    public function testATokenAtTheLeewayIsRenewed(): void
    {
        $token = $this->expiring(self::NOW + 30);
        $this->storage->setToken($token);

        $this->listener()->authenticate($this->event());

        self::assertSame(['rt1'], $this->client->presented);
        self::assertSame('at2', $token->getAttribute(TokenAttribute::ACCESS_TOKEN));
        self::assertSame('rt2', $token->getAttribute(TokenAttribute::REFRESH_TOKEN));
        self::assertCount(1, $this->dispatcher->events);
        self::assertInstanceOf(TokensRefreshed::class, $this->dispatcher->events[0]);
        self::assertSame('subject-1', $this->dispatcher->events[0]->subject);
    }

    public function testAStaleRequestAppliesTheRotationAndNeverPresentsTheOldTokenAgain(): void
    {
        $winner = $this->expiring(self::NOW);
        $this->storage->setToken($winner);
        $this->listener()->authenticate($this->event());

        $stale = $this->expiring(self::NOW);
        $this->storage->setToken($stale);
        $this->listener()->authenticate($this->event());

        self::assertSame(['rt1'], $this->client->presented);
        self::assertSame('at2', $stale->getAttribute(TokenAttribute::ACCESS_TOKEN));
        self::assertSame('rt2', $stale->getAttribute(TokenAttribute::REFRESH_TOKEN));
        self::assertSame(self::NOW + 300, $stale->getAttribute(TokenAttribute::ACCESS_TOKEN_EXPIRES_AT));
        self::assertCount(1, $this->dispatcher->events);
    }

    /**
     * A call to the provider that outlasts the lock lets another request take it: the pending outcome published before
     * the call stops that request from presenting the same refresh token again.
     */
    public function testARequestThatTakesAnExpiredLockDuringARefreshDoesNotPresentTheTokenAgain(): void
    {
        $locks = new LockFactory(new ExpiringLockStore($this->clock));
        $first = $this->expiring(self::NOW);
        $stale = $this->expiring(self::NOW);
        $this->client->during = function () use ($locks, $stale, $first): void {
            $this->clock->sleep(31);
            $this->storage->setToken($stale);
            $this->listener(lockFactory: $locks)->authenticate($this->event());
            $this->storage->setToken($first);
        };
        $this->storage->setToken($first);

        $this->listener(lockFactory: $locks)->authenticate($this->event());

        self::assertSame(['rt1'], $this->client->presented);
        self::assertSame(['at1', 'rt1'], [$stale->getAttribute(TokenAttribute::ACCESS_TOKEN), $stale->getAttribute(TokenAttribute::REFRESH_TOKEN)], 'The request that found the refresh pending left its tokens as they were.');
        self::assertSame(['at2', 'rt2'], [$first->getAttribute(TokenAttribute::ACCESS_TOKEN), $first->getAttribute(TokenAttribute::REFRESH_TOKEN)]);
        self::assertSame(RefreshStatus::Refreshed, $this->outcomes->find('rt1')?->status);
    }

    public function testWithoutAPoolToShareTheOutcomeTheProviderIsNotCalled(): void
    {
        $this->outcomes = new EncryptedRefreshOutcomes(new RefusingPool(), 120);
        $first = $this->expiring(self::NOW);
        $this->storage->setToken($first);
        $this->listener()->authenticate($this->event());

        $stale = $this->expiring(self::NOW);
        $this->storage->setToken($stale);
        $this->listener()->authenticate($this->event());

        self::assertSame([], $this->client->presented);
        self::assertSame('rt1', $stale->getAttribute(TokenAttribute::REFRESH_TOKEN));
        self::assertSame([], $this->dispatcher->events);
        self::assertNotSame([], $this->logger->messages);
    }

    public function testAnOutcomeThePoolDidNotKeepNeverLetsTheOldTokenBePresentedAgain(): void
    {
        $this->outcomes = new EncryptedRefreshOutcomes(new RefusingPool(accepted: 1), 120);
        $winner = $this->expiring(self::NOW);
        $this->storage->setToken($winner);
        $this->listener()->authenticate($this->event());
        self::assertSame('rt2', $winner->getAttribute(TokenAttribute::REFRESH_TOKEN));

        $stale = $this->expiring(self::NOW);
        $this->storage->setToken($stale);
        $this->listener()->authenticate($this->event());

        self::assertSame(['rt1'], $this->client->presented);
        self::assertSame('rt1', $stale->getAttribute(TokenAttribute::REFRESH_TOKEN));
        self::assertSame($stale, $this->storage->getToken());
        self::assertContains('Could not share the renewal of the session tokens; the requests holding the previous ones keep them until they expire.', $this->logger->messages);
    }

    public function testTheLockIsReleasedAfterwards(): void
    {
        $this->storage->setToken($this->expiring(self::NOW));

        $this->listener()->authenticate($this->event());

        self::assertTrue(new LockFactory($this->store)->createLock('phil_identity_client.refresh.'.hash('sha256', 'rt1'))->acquire(false));
    }

    public function testTheLockIsReleasedWhenTheStoreFails(): void
    {
        $this->outcomes = new FailingRefreshOutcomes();
        $this->storage->setToken($this->expiring(self::NOW));

        try {
            $this->listener()->authenticate($this->event());
            self::fail('The store fails.');
        } catch (RuntimeException) {
            self::assertTrue(new LockFactory($this->store)->createLock('phil_identity_client.refresh.'.hash('sha256', 'rt1'))->acquire(false));
        }
    }

    public function testASubscriberThatFailsCannotLoseTheRotation(): void
    {
        $this->dispatcher->failure = new RuntimeException('subscriber');
        $winner = $this->expiring(self::NOW);
        $this->storage->setToken($winner);

        try {
            $this->listener()->authenticate($this->event());
            self::fail('The subscriber fails.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('subscriber', $runtimeException->getMessage());
        }

        self::assertSame('rt2', $winner->getAttribute(TokenAttribute::REFRESH_TOKEN));
        self::assertTrue(new LockFactory($this->store)->createLock('phil_identity_client.refresh.'.hash('sha256', 'rt1'))->acquire(false));

        $this->dispatcher->failure = null;
        $stale = $this->expiring(self::NOW);
        $this->storage->setToken($stale);
        $this->listener()->authenticate($this->event());

        self::assertSame(['rt1'], $this->client->presented);
        self::assertSame('at2', $stale->getAttribute(TokenAttribute::ACCESS_TOKEN));
        self::assertSame('rt2', $stale->getAttribute(TokenAttribute::REFRESH_TOKEN));
    }

    public function testASubscriberThatFailsAsAnAuthenticationErrorDoesNotTurnTheRotationIntoAnOutage(): void
    {
        $this->dispatcher->failure = new AuthenticationException('subscriber');
        $this->storage->setToken($this->expiring(self::NOW));

        try {
            $this->listener()->authenticate($this->event());
            self::fail('The subscriber fails.');
        } catch (AuthenticationException $authenticationException) {
            self::assertSame('subscriber', $authenticationException->getMessage());
        }

        self::assertSame(RefreshStatus::Refreshed, $this->outcomes->find('rt1')?->status);
        self::assertSame([], $this->logger->messages);
    }

    public function testASubscriberThatFailsCannotLoseTheRevocation(): void
    {
        $this->client->failure = new OidcInvalidGrantException('gone');
        $this->dispatcher->failure = new RuntimeException('subscriber');
        $this->storage->setToken($this->expiring(self::NOW));

        try {
            $this->listener()->authenticate($this->event());
            self::fail('The subscriber fails.');
        } catch (RuntimeException) {
            self::assertNull($this->storage->getToken());
            self::assertSame(RefreshStatus::Revoked, $this->outcomes->find('rt1')?->status);
            self::assertTrue(new LockFactory($this->store)->createLock('phil_identity_client.refresh.'.hash('sha256', 'rt1'))->acquire(false));
        }
    }

    public function testTheEventIsDispatchedOnceTheOutcomeIsPublishedAndTheLockReleased(): void
    {
        $seen = [];
        $this->dispatcher->listener = function () use (&$seen): void {
            $seen = [
                $this->outcomes->find('rt1')?->status,
                new LockFactory($this->store)->createLock('phil_identity_client.refresh.'.hash('sha256', 'rt1'))->acquire(false),
            ];
        };
        $this->storage->setToken($this->expiring(self::NOW));

        $this->listener()->authenticate($this->event());

        self::assertSame([RefreshStatus::Refreshed, true], $seen);
    }

    public function testOnlyTheRefreshedAttributesAreShared(): void
    {
        $token = $this->expiring(self::NOW);
        $token->setAttribute('unrelated', 'private');

        $this->storage->setToken($token);

        $this->listener()->authenticate($this->event());

        $found = $this->outcomes->find('rt1');
        self::assertNotNull($found);
        self::assertArrayNotHasKey('unrelated', $found->attributes);
        self::assertSame('rt2', $found->attributes[TokenAttribute::REFRESH_TOKEN]);
    }

    public function testAnotherActorEndsTheSession(): void
    {
        $token = $this->expiring(self::NOW);
        $token->setAttribute(TokenAttribute::PROVIDER_SESSION, 'sid');
        $token->setAttribute(TokenAttribute::ID_TOKEN, FakeOidcProvider::encode(['alg' => 'RS256'], ['act' => ['sub' => 'support-7']], 'sig'));

        $this->storage->setToken($token);

        $this->listener()->authenticate($this->event());

        self::assertNull($this->storage->getToken());
        self::assertEquals([new LocalSessionEnded('subject-1', 'sid', LocalSessionEndReason::DelegationRefused)], $this->dispatcher->events);
        self::assertSame(RefreshStatus::Revoked, $this->outcomes->find('rt1')?->status);
    }

    public function testARevokedFamilyEndsTheSession(): void
    {
        $this->client->failure = new OidcInvalidGrantException('gone');
        $this->storage->setToken($this->expiring(self::NOW));

        $this->listener()->authenticate($this->event());

        self::assertNull($this->storage->getToken());
        self::assertCount(1, $this->dispatcher->events);
        self::assertInstanceOf(RefreshTokenRejected::class, $this->dispatcher->events[0]);
        self::assertSame('subject-1', $this->dispatcher->events[0]->subject);
    }

    public function testAStaleRequestSharesTheRevocationWithoutCallingTheProvider(): void
    {
        $this->outcomes->publish('rt1', new RefreshOutcome(RefreshStatus::Revoked));
        $this->storage->setToken($this->expiring(self::NOW));

        $this->listener()->authenticate($this->event());

        self::assertNull($this->storage->getToken());
        self::assertSame([], $this->client->presented);
    }

    public function testARevocationInvalidatesTheWholeSession(): void
    {
        $this->client->failure = new OidcInvalidGrantException('gone');
        $this->storage->setToken($this->expiring(self::NOW));
        $session = new Session(new MockArraySessionStorage());
        $session->set('cart', 'kept until now');

        $before = $session->getId();
        $request = new Request();
        $request->setSession($session);

        $this->listener()->authenticate(new RequestEvent(self::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST));

        self::assertNull($this->storage->getToken());
        self::assertFalse($session->has('cart'));
        self::assertNotSame($before, $session->getId());
    }

    public function testARefreshLeavesTheSessionAlone(): void
    {
        $this->storage->setToken($this->expiring(self::NOW));
        $session = new Session(new MockArraySessionStorage());
        $session->set('cart', 'kept');

        $request = new Request();
        $request->setSession($session);

        $this->listener()->authenticate(new RequestEvent(self::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST));

        self::assertSame('kept', $session->get('cart'));
    }

    /**
     * @return iterable<string, array{Throwable}>
     */
    public static function callsNeverProcessed(): iterable
    {
        yield 'curl, refused' => [new TransportException('Failed to connect to id.example.test port 443 after 4 ms: Couldn\'t connect to server for "https://id.example.test/token".')];
        yield 'curl, unknown host' => [new TransportException('Could not resolve host: id.example.test for "https://id.example.test/token".')];
        yield 'PHP streams, refused' => [new TransportException('fopen(https://id.example.test/token): Failed to open stream: Connection refused')];
        yield 'throttled' => [self::answer(429)];
    }

    /**
     * @return iterable<string, array{?Throwable}>
     */
    public static function uncertainFailures(): iterable
    {
        yield 'a timeout' => [new TransportException('Idle timeout reached for "https://id.example.test/token".')];
        yield 'a connection closed' => [new TransportException('Connection closed before the end of the response headers for "https://id.example.test/token".')];
        yield 'a server error' => [self::answer(503)];
        yield 'a server error that reads like an outage' => [self::answer(502, 'Connection refused')];
        yield 'an answer that cannot be verified' => [null];
    }

    #[DataProvider('uncertainFailures')]
    public function testAnAnswerThatNeverCameIsNotAskedForTwice(?Throwable $cause): void
    {
        $this->client->failure = new AuthenticationException('lost', previous: $cause);
        $token = $this->expiring(self::NOW);
        $this->storage->setToken($token);

        $this->listener()->authenticate($this->event());

        self::assertSame(RefreshStatus::Pending, $this->outcomes->find('rt1')?->status);
        self::assertSame([TokenAttribute::ACCESS_TOKEN => 'at1', TokenAttribute::ACCESS_TOKEN_EXPIRES_AT => self::NOW], $token->getAttributes());
        self::assertSame(['The renewal of the session tokens failed without telling whether the provider rotated them; the session gives its refresh token up.'], $this->logger->messages);

        foreach ([6, 115] as $seconds) {
            $this->clock->sleep($seconds);
            $this->listener()->authenticate($this->event());
        }

        self::assertSame(['rt1'], $this->client->presented);
        self::assertSame($token, $this->storage->getToken());
        self::assertSame([], $this->dispatcher->events);
    }

    public function testAnUnreadableDiscoveryDocumentIsAnOutage(): void
    {
        $this->discovery = new MockResponse('', ['http_code' => 503]);
        $token = $this->expiring(self::NOW);
        $this->storage->setToken($token);

        $this->listener()->authenticate($this->event());

        self::assertSame([], $this->client->presented);
        self::assertSame('rt1', $token->getAttribute(TokenAttribute::REFRESH_TOKEN));
        self::assertSame(RefreshStatus::Unavailable, $this->outcomes->find('rt1')?->status);
    }

    public function testTheTokenOfAnotherFirewallIsLeftAlone(): void
    {
        $token = $this->expiring(self::NOW);
        $this->storage->setToken($token);

        $this->listener(firewall: 'admin')->authenticate($this->event());

        self::assertSame([], $this->client->presented);
        self::assertSame('rt1', $token->getAttribute(TokenAttribute::REFRESH_TOKEN));
        self::assertNull($this->outcomes->find('rt1'));
    }

    #[DataProvider('callsNeverProcessed')]
    public function testAnUnavailableProviderLeavesTheTokensAndIsRemembered(Throwable $cause): void
    {
        $this->client->failure = new AuthenticationException('down', previous: $cause);
        $token = $this->expiring(self::NOW);
        $this->storage->setToken($token);

        $this->listener()->authenticate($this->event());
        $this->listener()->authenticate($this->event());

        self::assertSame($token, $this->storage->getToken());
        self::assertSame('rt1', $token->getAttribute(TokenAttribute::REFRESH_TOKEN));
        self::assertSame(['rt1'], $this->client->presented);
        self::assertSame([], $this->dispatcher->events);
        self::assertSame(['Could not renew the tokens of the session; they stay as they are.'], $this->logger->messages);
        self::assertSame(RefreshStatus::Unavailable, $this->outcomes->find('rt1')?->status);
    }

    public function testARequestWaitsForTheResultOfTheOneUnderWay(): void
    {
        $holder = new LockFactory($this->store)->createLock('phil_identity_client.refresh.'.hash('sha256', 'rt1'));
        $holder->acquire();

        $clock = new class($this->clock, function () use ($holder): void {
            $this->outcomes->publish('rt1', new RefreshOutcome(RefreshStatus::Refreshed, [TokenAttribute::ACCESS_TOKEN => 'from-the-winner']));
            $holder->release();
        }) implements ClockInterface {
            public int $sleeps = 0;

            public float $slept = 0.0;

            public function __construct(private readonly MockClock $inner, private readonly Closure $onSecondSleep)
            {
            }

            #[Override]
            public function now(): DatePoint
            {
                return $this->inner->now();
            }

            #[Override]
            public function sleep(float|int $seconds): void
            {
                ++$this->sleeps;
                $this->slept = (float) $seconds;
                $this->inner->sleep($seconds);
                if (2 === $this->sleeps) {
                    ($this->onSecondSleep)();
                }
            }

            #[Override]
            public function withTimeZone(DateTimeZone|string $timezone): static
            {
                return $this;
            }
        };
        $token = $this->expiring(self::NOW);
        $this->storage->setToken($token);

        $this->listener($clock)->authenticate($this->event());

        self::assertSame(2, $clock->sleeps);
        self::assertSame(0.05, $clock->slept);
        self::assertSame([], $this->client->presented);
        self::assertSame('from-the-winner', $token->getAttribute(TokenAttribute::ACCESS_TOKEN));
    }

    public function testARequestGivesUpAfterTheTimeout(): void
    {
        $holder = new LockFactory($this->store)->createLock('phil_identity_client.refresh.'.hash('sha256', 'rt1'));
        $holder->acquire();

        $token = $this->expiring(self::NOW);
        $this->storage->setToken($token);

        $this->listener(waitTimeout: 0.1)->authenticate($this->event());

        self::assertSame([], $this->client->presented);
        self::assertSame('rt1', $token->getAttribute(TokenAttribute::REFRESH_TOKEN));
        self::assertSame(['Gave up waiting for the refresh of the session tokens; it is tried again on the next request.'], $this->logger->messages);
        self::assertEqualsWithDelta(self::NOW + 0.1, (float) $this->clock->now()->format('U.u'), 0.001);
        self::assertTrue($holder->isAcquired(), 'The lock of another request is not released.');
    }

    public function testTheLockLivesForItsTtl(): void
    {
        $seen = null;
        $store = new class($this->store, $seen) implements PersistingStoreInterface {
            public function __construct(private readonly InMemoryStore $inner, public ?float &$seen)
            {
            }

            #[Override]
            public function save(Key $key): void
            {
                $this->inner->save($key);
            }

            #[Override]
            public function delete(Key $key): void
            {
                $this->inner->delete($key);
            }

            #[Override]
            public function exists(Key $key): bool
            {
                return $this->inner->exists($key);
            }

            #[Override]
            public function putOffExpiration(Key $key, float $ttl): void
            {
                $this->seen = $ttl;
                $this->inner->putOffExpiration($key, $ttl);
            }
        };
        $this->storage->setToken($this->expiring(self::NOW));

        $this->listener(lockFactory: new LockFactory($store))->authenticate($this->event());

        self::assertSame(30.0, $seen);
    }

    private static function answer(int $status, string $body = ''): Throwable
    {
        try {
            return new LogicException(new MockHttpClient(new MockResponse($body, ['http_code' => $status]))->request('POST', 'https://id.example.test/token')->getContent());
        } catch (HttpExceptionInterface $httpException) {
            return $httpException;
        }
    }

    private function expiring(int $expiresAt): PostAuthenticationToken
    {
        return TokenFixture::token([TokenAttribute::REFRESH_TOKEN => 'rt1', TokenAttribute::ACCESS_TOKEN => 'at1', TokenAttribute::ACCESS_TOKEN_EXPIRES_AT => $expiresAt]);
    }

    private function event(): RequestEvent
    {
        return new RequestEvent(self::createStub(HttpKernelInterface::class), new Request(), HttpKernelInterface::MAIN_REQUEST);
    }

    private function listener(?ClockInterface $clock = null, float $waitTimeout = 10.0, ?LockFactory $lockFactory = null, string $firewall = 'main'): SerializedTokenRefreshListener
    {
        $logger = $this->logger;
        $discovery = new OidcDiscovery(new MockHttpClient($this->discovery), new ArrayAdapter(), 'https://id.example.test/.well-known/openid-configuration');
        $refresher = new OidcTokenRefresher($this->client, $discovery, new OidcIdToken($this->clock), 'client', null, 30, $this->clock);

        return new SerializedTokenRefreshListener(
            $this->storage,
            $refresher,
            $discovery,
            $lockFactory ?? new LockFactory($this->store),
            $this->outcomes,
            $this->dispatcher,
            $clock ?? $this->clock,
            $logger,
            30,
            $waitTimeout,
            30.0,
            $firewall,
            new DelegationGuard(new OidcIdToken($this->clock), new RecordingLogger(), false),
        );
    }
}
