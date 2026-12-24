<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Tests\Unit\Application;

use LogicException;
use Phil\RateLimitBundle\Application\Contract\Limiter;
use Phil\RateLimitBundle\Application\Event\RateLimitStoreFailed;
use Phil\RateLimitBundle\Application\Exception\RateLimitUnavailable;
use Phil\RateLimitBundle\Application\KeyResolvers;
use Phil\RateLimitBundle\Application\Limiters;
use Phil\RateLimitBundle\Application\RateLimitEnforcer;
use Phil\RateLimitBundle\Application\RateLimitHeaders;
use Phil\RateLimitBundle\Domain\StoreFailure;
use Phil\RateLimitBundle\Domain\ValueObject\Decision;
use Phil\RateLimitBundle\Domain\ValueObject\Rule;
use Phil\RateLimitBundle\Infrastructure\RateLimiter\SymfonyLimiter;
use Phil\RateLimitBundle\Tests\Unit\Fixture\Enforcers;
use Phil\RateLimitBundle\Tests\Unit\Fixture\FailingLimiter;
use Phil\RateLimitBundle\Tests\Unit\Fixture\HeaderKey;
use Phil\RateLimitBundle\Tests\Unit\Fixture\Locator;
use Phil\RateLimitBundle\Tests\Unit\Fixture\RecordingEvents;
use Phil\RateLimitBundle\Tests\Unit\Fixture\RecordingLogger;
use Phil\RateLimitBundle\Tests\Unit\Fixture\ScriptedLimiter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Lock\Exception\LockAcquiringException;
use Symfony\Component\Lock\Exception\LockStorageException;
use Symfony\Component\RateLimiter\LimiterStateInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\StorageInterface;

/**
 * What a limiter does when its storage fails: refuse, or let through uncounted, by its `on_store_failure`.
 */
#[CoversClass(RateLimitEnforcer::class)]
#[CoversClass(Limiters::class)]
#[CoversClass(StoreFailure::class)]
#[CoversClass(RateLimitStoreFailed::class)]
#[CoversClass(RateLimitUnavailable::class)]
final class StoreFailureTest extends TestCase
{
    private RecordingEvents $events;

    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->events = new RecordingEvents();
        $this->logger = new RecordingLogger();
    }

    /**
     * @param array<string, Limiter> $limiters
     * @param array<string, string>  $failures what each limiter does when its storage fails
     */
    private function enforcer(array $limiters, array $failures = []): RateLimitEnforcer
    {
        $defaults = [];

        foreach (array_keys($limiters) as $name) {
            $defaults[$name] = ['key' => 'header', 'amount' => 1, 'observe' => false] + (isset($failures[$name]) ? ['on_store_failure' => $failures[$name]] : []);
        }

        return new RateLimitEnforcer(new Limiters(new Locator($limiters), $defaults), new KeyResolvers(new Locator(['header' => new HeaderKey()]), ['header']), new RateLimitHeaders(), $this->events, $this->logger);
    }

    private function request(string $method = 'GET', ?string $route = 'search'): Request
    {
        $request = Request::create('/', $method);
        $request->headers->set('X-Account', 'alice');

        if (null !== $route) {
            $request->attributes->set('_route', $route);
        }

        return $request;
    }

    /**
     * @return iterable<string, array{string|null, string, bool, bool}>
     */
    public static function outcomes(): iterable
    {
        yield 'auto lets a GET through' => [null, 'GET', false, false];
        yield 'auto lets a HEAD through' => ['auto', 'HEAD', false, false];
        yield 'auto lets an OPTIONS through' => ['auto', 'OPTIONS', false, false];
        yield 'auto refuses a POST' => ['auto', 'POST', false, true];
        yield 'auto refuses a PUT' => [null, 'PUT', false, true];
        yield 'auto refuses a DELETE' => ['auto', 'DELETE', false, true];
        yield 'auto refuses a form even on GET' => ['auto', 'GET', true, true];
        yield 'deny refuses a GET' => ['deny', 'GET', false, true];
        yield 'allow lets a POST through' => ['allow', 'POST', false, false];
        yield 'allow lets a form through' => ['allow', 'POST', true, false];
        yield 'an unknown setting is auto' => ['never', 'GET', false, false];
    }

    #[DataProvider('outcomes')]
    public function testWhatAFailedStorageDoes(?string $setting, string $method, bool $form, bool $denied): void
    {
        $enforcer = $this->enforcer(['api' => new FailingLimiter()], null === $setting ? [] : ['api' => $setting]);
        $formName = $form ? 'contact' : null;

        try {
            $decision = $enforcer->enforce($this->request($method), [new Rule('api')], $formName);
            self::assertFalse($denied, 'The request should have been refused.');
            self::assertNull($decision, 'a decision without a limit is never the tightest');
        } catch (RateLimitUnavailable $rateLimitUnavailable) {
            self::assertTrue($denied, 'The request should have gone through.');
            self::assertSame(503, $rateLimitUnavailable->getStatusCode());
            self::assertSame(['Retry-After' => 60], $rateLimitUnavailable->getHeaders());
            self::assertSame(['api', 60, 'The rate limit cannot count the request.'], [$rateLimitUnavailable->limiter, $rateLimitUnavailable->retryAfter, $rateLimitUnavailable->getMessage()]);
            self::assertInstanceOf(RuntimeException::class, $rateLimitUnavailable->getPrevious());
        }

        self::assertEquals([new RateLimitStoreFailed('api', $denied, 'search', $formName)], $this->events->events);
        self::assertCount(1, $this->logger->records);
        [$level, $message, $context] = $this->logger->records[0];
        self::assertSame(LogLevel::ERROR, $level);
        self::assertSame('The storage of the rate limit "{limiter}" failed: the request was {outcome}.', $message);
        self::assertSame(['limiter' => 'api', 'outcome' => $denied ? 'refused' : 'let through uncounted', 'route' => 'search', 'form' => $formName], array_diff_key($context, ['exception' => true]));
        self::assertInstanceOf(RuntimeException::class, $context['exception'] ?? null);
    }

    #[TestWith(['auto', 'GET'])]
    #[TestWith(['auto', 'POST'])]
    #[TestWith(['deny', 'POST'])]
    #[TestWith(['allow', 'POST'])]
    public function testAnHttpExceptionOfALimiterIsItsAnswerNotAFailure(string $setting, string $method): void
    {
        $answer = new BadRequestHttpException('The header is malformed.');

        try {
            $this->enforcer(['api' => new FailingLimiter($answer)], ['api' => $setting])->enforce($this->request($method), [new Rule('api')]);
            self::fail('The answer of the limiter is lost.');
        } catch (BadRequestHttpException $badRequestHttpException) {
            self::assertSame($answer, $badRequestHttpException);
        }

        self::assertSame([[], []], [$this->events->events, $this->logger->records]);
    }

    public function testALimiterInObservationRefusesNothingWhateverItThrows(): void
    {
        $enforcer = Enforcers::of(['api' => new FailingLimiter(new BadRequestHttpException())], $this->events, observed: ['api'], logger: $this->logger);

        self::assertNull($enforcer->enforce($this->request('POST'), [new Rule('api')]));
        self::assertCount(1, $this->logger->records);
    }

    public function testAnAcceptedDecisionWithoutLimitIsReturnedByConsume(): void
    {
        $decision = $this->enforcer(['api' => new FailingLimiter()])->consume($this->request('GET', null), 'api', 'alice', 1);

        self::assertEquals(new Decision(true, null, 0, 0, 0, null, 'api'), $decision);
        self::assertEquals([new RateLimitStoreFailed('api', false)], $this->events->events);
    }

    public function testALimiterInObservationRefusesNothingWhenItsStorageFails(): void
    {
        $enforcer = Enforcers::of(['api' => new FailingLimiter()], $this->events, observed: ['api'], logger: $this->logger);

        self::assertNull($enforcer->enforce($this->request('POST'), [new Rule('api')], 'contact'));
        self::assertEquals([new RateLimitStoreFailed('api', false, 'search', 'contact')], $this->events->events);
    }

    public function testTheOtherRulesStillCount(): void
    {
        $api = new ScriptedLimiter(3);
        $decision = $this->enforcer(['down' => new FailingLimiter(), 'api' => $api])->enforce($this->request(), [new Rule('down'), new Rule('api')]);

        self::assertEquals(new Decision(true, 3, 2, 60, 0, 60, 'api'), $decision);
        self::assertSame([['alice', 1]], $api->calls);
    }

    public function testAFailureOfTheLockOrOfRedisIsAFailedStorage(): void
    {
        foreach ([new LockAcquiringException('The lock store is down.'), new LockStorageException('Connection lost')] as $failure) {
            $this->enforcer(['api' => new FailingLimiter($failure)], ['api' => 'allow'])->enforce($this->request(), [new Rule('api')]);
        }

        self::assertCount(2, $this->events->events);
    }

    public function testAnotherErrorIsNotAFailedStorage(): void
    {
        $this->expectException(LogicException::class);

        $this->enforcer(['api' => new FailingLimiter(new LogicException('A bug.'))], ['api' => 'allow'])->enforce($this->request(), [new Rule('api')]);
    }

    public function testASymfonyLimiterWhoseStorageThrowsIsAFailedStorage(): void
    {
        $storage = new class implements StorageInterface {
            public function save(LimiterStateInterface $limiterState): void
            {
                throw new RuntimeException('Connection refused');
            }

            public function fetch(string $limiterStateId): ?LimiterStateInterface
            {
                throw new RuntimeException('Connection refused');
            }

            public function delete(string $limiterStateId): void
            {
                throw new RuntimeException('Connection refused');
            }
        };
        $factory = new RateLimiterFactory(['id' => 'api', 'policy' => 'fixed_window', 'limit' => 3, 'interval' => '1 minute'], $storage);

        $this->expectException(RateLimitUnavailable::class);

        $this->enforcer(['api' => new SymfonyLimiter($factory, 60)])->enforce($this->request('POST'), [new Rule('api')]);
    }

    public function testWithoutDispatcherNorLoggerTheSettingStillApplies(): void
    {
        $enforcer = new RateLimitEnforcer(new Limiters(new Locator(['api' => new FailingLimiter()]), ['api' => ['key' => 'header', 'amount' => 1, 'on_store_failure' => 'deny']]), new KeyResolvers(new Locator(['header' => new HeaderKey()]), ['header']), new RateLimitHeaders());

        $this->expectException(RateLimitUnavailable::class);

        $enforcer->enforce($this->request(), [new Rule('api')]);
    }

    public function testTheSettings(): void
    {
        self::assertSame([true, true, true, true], [StoreFailure::Deny->denies(true, false), StoreFailure::Deny->denies(false, true), StoreFailure::Auto->denies(false, false), StoreFailure::Auto->denies(true, true)]);
        self::assertSame([false, false, false], [StoreFailure::Allow->denies(false, true), StoreFailure::Auto->denies(true, false), StoreFailure::Allow->denies(true, false)]);
        self::assertSame(StoreFailure::Auto, new Limiters(new Locator([]), ['api' => ['key' => 'ip', 'amount' => 1]])->storeFailureOf('api'));
        self::assertSame(StoreFailure::Deny, new Limiters(new Locator([]), ['api' => ['key' => 'ip', 'amount' => 1, 'on_store_failure' => 'deny']])->storeFailureOf('api'));
    }
}
