<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Tests\Unit\Application;

use Override;
use Phil\RateLimitBundle\Application\AbuseReporter;
use Phil\RateLimitBundle\Application\Banishment;
use Phil\RateLimitBundle\Application\Event\AbuseDetected;
use Phil\RateLimitBundle\Application\Event\KeyBanned;
use Phil\RateLimitBundle\Application\Event\RateLimitStoreFailed;
use Phil\RateLimitBundle\Application\Exception\RateLimitUnavailable;
use Phil\RateLimitBundle\Application\Exception\TooManyRequests;
use Phil\RateLimitBundle\Application\KeyResolvers;
use Phil\RateLimitBundle\Application\Limiters;
use Phil\RateLimitBundle\Application\RateLimitEnforcer;
use Phil\RateLimitBundle\Application\RateLimitHeaders;
use Phil\RateLimitBundle\Domain\ValueObject\Decision;
use Phil\RateLimitBundle\Infrastructure\Ban\CacheBanList;
use Phil\RateLimitBundle\Tests\Unit\Fixture\FailingLimiter;
use Phil\RateLimitBundle\Tests\Unit\Fixture\HeaderKey;
use Phil\RateLimitBundle\Tests\Unit\Fixture\Locator;
use Phil\RateLimitBundle\Tests\Unit\Fixture\RecordingEvents;
use Phil\RateLimitBundle\Tests\Unit\Fixture\RecordingLogger;
use Phil\RateLimitBundle\Tests\Unit\Fixture\ScriptedLimiter;
use Phil\RateLimitBundle\Tests\Unit\Fixture\UnsavingPool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\PdoAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(Banishment::class)]
#[CoversClass(KeyBanned::class)]
final class BanishmentTest extends TestCase
{
    private MockClock $clock;

    private ScriptedLimiter $penalty;

    private RecordingEvents $events;

    private RecordingLogger $logger;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-08 22:00:00');
        $this->penalty = new ScriptedLimiter(2);
        $this->events = new RecordingEvents();
        $this->logger = new RecordingLogger();
    }

    public function testAKeyIsBannedOnceItsRefusalsPassThePenaltyLimit(): void
    {
        $banishment = $this->banishment();
        $request = $this->request();
        $request->attributes->set('_route', 'search');

        $banishment->penalize($request);
        $banishment->penalize($request);
        $banishment->check($request);
        self::assertSame([], $this->events->events, 'Two refusals stay within the penalty limit.');

        $banishment->penalize($request);

        self::assertEquals([new KeyBanned('penalty', 'alice', 3600, 'search')], $this->events->events);
        self::assertSame([[LogLevel::WARNING, 'The penalty limit "{limiter}" banned a key for {seconds} seconds.', ['limiter' => 'penalty', 'route' => 'search', 'seconds' => 3600]]], $this->logger->records);
        self::assertSame([['alice', 1], ['alice', 1], ['alice', 1]], $this->penalty->calls);

        $this->clock->sleep(600);

        try {
            $banishment->check($this->request());
            self::fail('The banned key is refused.');
        } catch (TooManyRequests $tooManyRequests) {
            self::assertEquals(new Decision(false, null, 0, 3000, 3000, null, 'penalty'), $tooManyRequests->decision);
            self::assertSame(['Retry-After' => 3000], $tooManyRequests->getHeaders());
        }

        $banishment->check($this->request('bob'));
        $this->clock->sleep(3000);
        $banishment->check($this->request());
    }

    public function testTheBanAndTheRequestsItRefusesAreReportedAsAbuse(): void
    {
        $abuses = new RecordingEvents();
        $banishment = new Banishment($this->limiters(new ScriptedLimiter(1)), $this->keys(), new CacheBanList(new ArrayAdapter(), $this->clock), 'penalty', 3600, abuse: new AbuseReporter(events: $abuses));
        $request = $this->request();
        $request->attributes->set('_route', 'search');

        $banishment->penalize($request);
        $banishment->check($request);
        self::assertSame([], $abuses->events, 'A refusal within the penalty limit bans nothing.');

        $banishment->penalize($request);
        $this->clock->sleep(600);

        try {
            $banishment->check($request);
            self::fail('The banned key is refused.');
        } catch (TooManyRequests) {
            self::assertEquals([
                new AbuseDetected('rate_limit.banned', null, 'search', ['limiter' => 'penalty', 'seconds' => 3600]),
                new AbuseDetected('rate_limit.ban_refused', null, 'search', ['limiter' => 'penalty', 'retry_after' => 3000]),
            ], $abuses->events);
        }
    }

    public function testAPenaltyLimiterInObservationReportsNoAbuse(): void
    {
        $abuses = new RecordingEvents();
        $banishment = new Banishment($this->limiters(new ScriptedLimiter(1), observe: true), $this->keys(), new CacheBanList(new ArrayAdapter(), $this->clock), 'penalty', 3600, abuse: new AbuseReporter(events: $abuses));

        $banishment->penalize($this->request());
        $banishment->penalize($this->request());
        $banishment->check($this->request());

        self::assertSame([], $abuses->events);
    }

    public function testTheAmountOfThePenaltyLimiterIsConsumed(): void
    {
        $this->banishment(amount: 2)->penalize($this->request());

        self::assertSame([['alice', 2]], $this->penalty->calls);
    }

    public function testARequestWithoutKeyIsNeitherCountedNorRefused(): void
    {
        $banishment = $this->banishment(new ScriptedLimiter(1));
        $request = Request::create('/');

        $banishment->penalize($request);
        $banishment->check($request);

        self::assertSame([], $this->penalty->calls);
        self::assertSame([], $this->events->events);
        self::assertSame([], $this->logger->records);
    }

    public function testAPenaltyLimiterInObservationOnlyLogs(): void
    {
        $banishment = $this->banishment(new ScriptedLimiter(1), observe: true);

        $banishment->penalize($this->request());
        $banishment->penalize($this->request());
        $banishment->check($this->request());

        self::assertSame([], $this->events->events);
        new Banishment($this->limiters(observe: true), $this->keys(), new CacheBanList(new ArrayAdapter(), $this->clock), 'penalty', 60)->penalize($this->request());
        self::assertSame([[LogLevel::WARNING, 'The penalty limit "{limiter}" in observation would have banned a key for {seconds} seconds.', ['limiter' => 'penalty', 'route' => null, 'seconds' => 3600]]], $this->logger->records);
    }

    public function testALongKeyIsBannedAsItsHash(): void
    {
        $long = str_repeat('a', RateLimitEnforcer::MAX_KEY_LENGTH + 1);
        $bans = new CacheBanList(new ArrayAdapter(), $this->clock);
        $banishment = new Banishment($this->limiters(new ScriptedLimiter(1)), $this->keys(), $bans, 'penalty', 60);
        $banishment->penalize($this->request($long));
        $banishment->penalize($this->request($long));

        $hashed = 'sha256:'.hash('sha256', $long);
        self::assertSame(60, $bans->secondsLeft($hashed));
        self::assertSame([[$hashed, 1], [$hashed, 1]], $this->penalty->calls);
    }

    public function testNeitherADispatcherNorALoggerIsNeeded(): void
    {
        $bans = new CacheBanList(new ArrayAdapter(), $this->clock);
        $banishment = new Banishment($this->limiters(new ScriptedLimiter(1)), $this->keys(), $bans, 'penalty', 60);

        $banishment->penalize($this->request());
        $banishment->penalize($this->request());

        self::assertSame(60, $bans->secondsLeft('alice'));
    }

    /**
     * The refusal being answered stands: a penalty that cannot be counted is reported, and bans nothing.
     */
    public function testAPenaltyWhoseStorageFailsIsReportedAndLeavesTheRefusal(): void
    {
        $failure = new RuntimeException('Connection refused');
        $bans = new CacheBanList(new ArrayAdapter(), $this->clock);
        $limiters = new Limiters(new Locator(['penalty' => new FailingLimiter($failure), 'api' => new ScriptedLimiter(1)]), ['penalty' => ['key' => 'header', 'amount' => 1], 'api' => ['key' => 'header', 'amount' => 1]]);
        $banishment = new Banishment($limiters, $this->keys(), $bans, 'penalty', 3600, $this->events, $this->logger);
        $enforcer = new RateLimitEnforcer($limiters, $this->keys(), new RateLimitHeaders(), banishment: $banishment);
        $request = $this->request();
        $request->attributes->set('_route', 'search');

        $enforcer->consume($request, 'api', 'alice', 1);

        try {
            $enforcer->consume($request, 'api', 'alice', 1);
            self::fail('The limiter that counts still refuses.');
        } catch (TooManyRequests $tooManyRequests) {
            self::assertSame('api', $tooManyRequests->decision->limiter);
        }

        self::assertEquals([new RateLimitStoreFailed('penalty', true, 'search')], $this->events->events);
        self::assertSame([[LogLevel::ERROR, 'The storage of the ban by "{limiter}" failed: {outcome}.', ['limiter' => 'penalty', 'outcome' => 'the refusal was not counted against its key', 'route' => 'search', 'exception' => $failure]]], $this->logger->records);
        self::assertSame(0, $bans->secondsLeft('alice'));
    }

    public function testABanThatIsNotKeptIsReportedAsAFailedStorageNotAsABan(): void
    {
        $abuses = new RecordingEvents();
        $banishment = new Banishment($this->limiters(new ScriptedLimiter(1)), $this->keys(), new CacheBanList(new UnsavingPool(new ArrayAdapter()), $this->clock), 'penalty', 3600, $this->events, $this->logger, new AbuseReporter(events: $abuses));

        $banishment->penalize($this->request());
        $banishment->penalize($this->request());

        self::assertEquals([new RateLimitStoreFailed('penalty', true)], $this->events->events);
        self::assertSame([LogLevel::ERROR], array_column($this->logger->records, 0));
        self::assertSame([], $abuses->events);
    }

    /**
     * @return iterable<string, array{string, string, bool, bool}>
     */
    public static function unreadBans(): iterable
    {
        yield 'auto lets a GET through' => ['auto', 'GET', false, false];
        yield 'auto refuses a POST' => ['auto', 'POST', false, true];
        yield 'deny refuses a GET' => ['deny', 'GET', false, true];
        yield 'allow lets a POST through' => ['allow', 'POST', false, false];
        yield 'a penalty in observation refuses nothing' => ['deny', 'POST', true, false];
    }

    /**
     * A pool on a database throws when it cannot be opened, where the others answer that the key is not there.
     */
    #[DataProvider('unreadBans')]
    public function testABanThatCannotBeReadFollowsTheSettingOfThePenaltyLimiter(string $setting, string $method, bool $observe, bool $denied): void
    {
        $limiters = new Limiters(new Locator(['penalty' => $this->penalty]), ['penalty' => ['key' => 'header', 'amount' => 1, 'observe' => $observe, 'on_store_failure' => $setting]]);
        $banishment = new Banishment($limiters, $this->keys(), new CacheBanList(new PdoAdapter('sqlite:/nonexistent/limits.db'), $this->clock), 'penalty', 3600, $this->events, $this->logger);
        $request = $this->request();
        $request->setMethod($method);
        $request->attributes->set('_route', 'search');

        try {
            $banishment->check($request);
            self::assertFalse($denied, 'The request should have been refused.');
        } catch (RateLimitUnavailable $rateLimitUnavailable) {
            self::assertTrue($denied, 'The request should have gone through.');
            self::assertSame(['penalty', 60], [$rateLimitUnavailable->limiter, $rateLimitUnavailable->retryAfter]);
            self::assertInstanceOf(RuntimeException::class, $rateLimitUnavailable->getPrevious());
        }

        self::assertEquals([new RateLimitStoreFailed('penalty', $denied, 'search')], $this->events->events);
        self::assertSame([$denied ? 'the request was refused' : 'the request was let through'], array_map(static fn (array $record): mixed => $record[2]['outcome'] ?? null, $this->logger->records));
    }

    public function testAFailedStorageNeedsNeitherADispatcherNorALogger(): void
    {
        $bans = new CacheBanList(new ArrayAdapter(), $this->clock);
        $limiters = new Limiters(new Locator(['penalty' => new FailingLimiter()]), ['penalty' => ['key' => 'header', 'amount' => 1]]);

        new Banishment($limiters, $this->keys(), $bans, 'penalty', 60)->penalize($this->request());

        self::assertSame(0, $bans->secondsLeft('alice'));
    }

    private function banishment(?ScriptedLimiter $penalty = null, int $amount = 1, bool $observe = false): Banishment
    {
        return new Banishment($this->limiters($penalty, $amount, $observe), $this->keys(), new CacheBanList(new ArrayAdapter(), $this->clock), 'penalty', 3600, $this->events, $this->logger);
    }

    private function limiters(?ScriptedLimiter $penalty = null, int $amount = 1, bool $observe = false): Limiters
    {
        if ($penalty instanceof ScriptedLimiter) {
            $this->penalty = $penalty;
        }

        return new Limiters(new Locator(['penalty' => $this->penalty]), ['penalty' => ['key' => 'header', 'amount' => $amount, 'observe' => $observe]]);
    }

    private function keys(): KeyResolvers
    {
        return new KeyResolvers(new Locator(['header' => new HeaderKey()]), ['header']);
    }

    private function request(string $account = 'alice'): Request
    {
        $request = Request::create('/');
        $request->headers->set('X-Account', $account);

        return $request;
    }
}
