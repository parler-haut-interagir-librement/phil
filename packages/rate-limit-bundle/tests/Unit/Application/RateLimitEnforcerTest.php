<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Tests\Unit\Application;

use Phil\RateLimitBundle\Application\AbuseReporter;
use Phil\RateLimitBundle\Application\Banishment;
use Phil\RateLimitBundle\Application\Event\AbuseDetected;
use Phil\RateLimitBundle\Application\Event\RateLimitExceeded;
use Phil\RateLimitBundle\Application\Event\RateLimitObserved;
use Phil\RateLimitBundle\Application\Exception\TooManyRequests;
use Phil\RateLimitBundle\Application\KeyResolvers;
use Phil\RateLimitBundle\Application\Limiters;
use Phil\RateLimitBundle\Application\RateLimitEnforcer;
use Phil\RateLimitBundle\Application\RateLimitHeaders;
use Phil\RateLimitBundle\Domain\Exception\UnknownLimiter;
use Phil\RateLimitBundle\Domain\HeaderStyle;
use Phil\RateLimitBundle\Domain\ValueObject\Decision;
use Phil\RateLimitBundle\Domain\ValueObject\Rule;
use Phil\RateLimitBundle\Infrastructure\Ban\CacheBanList;
use Phil\RateLimitBundle\Tests\Unit\Fixture\Enforcers;
use Phil\RateLimitBundle\Tests\Unit\Fixture\HeaderKey;
use Phil\RateLimitBundle\Tests\Unit\Fixture\Locator;
use Phil\RateLimitBundle\Tests\Unit\Fixture\RecordingEvents;
use Phil\RateLimitBundle\Tests\Unit\Fixture\RecordingLogger;
use Phil\RateLimitBundle\Tests\Unit\Fixture\ScriptedLimiter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\Event\RateLimitExceededEvent;

#[CoversClass(RateLimitEnforcer::class)]
#[CoversClass(Limiters::class)]
#[CoversClass(KeyResolvers::class)]
#[CoversClass(TooManyRequests::class)]
#[CoversClass(RateLimitExceeded::class)]
#[CoversClass(RateLimitObserved::class)]
final class RateLimitEnforcerTest extends TestCase
{
    use ClockSensitiveTrait;

    public function testEachRuleConsumesUntilTheLimiterRefuses(): void
    {
        $api = new ScriptedLimiter(3);
        $events = new RecordingEvents();
        $enforcer = Enforcers::of(['api' => $api], $events);

        foreach ([2, 1, 0] as $remaining) {
            self::assertEquals(new Decision(true, 3, $remaining, 60, 0, 60, 'api'), $enforcer->enforce($this->request(), [new Rule('api')]));
        }

        $request = $this->request();
        $request->attributes->set('_route', 'search');

        try {
            $enforcer->enforce($request, [new Rule('api')]);
            self::fail('The fourth request is refused.');
        } catch (TooManyRequests $tooManyRequests) {
            $refused = new Decision(false, 3, 0, 60, 60, null, 'api');
            self::assertEquals($refused, $tooManyRequests->decision);
            self::assertSame(429, $tooManyRequests->getStatusCode());
            self::assertSame('Too many requests.', $tooManyRequests->getMessage());
            self::assertSame(0, $tooManyRequests->getCode());
            self::assertSame(['RateLimit-Policy' => '"api";q=3', 'RateLimit' => '"api";r=0;t=60', 'Retry-After' => 60], $tooManyRequests->getHeaders());
            self::assertCount(2, $events->events);
            self::assertEquals(new RateLimitExceeded('api', 'alice', $refused, 'search'), $events->events[0]);
            $symfony = $events->events[1];
            self::assertInstanceOf(RateLimitExceededEvent::class, $symfony);
            self::assertSame(['api', 'alice', false, 3, 0], [$symfony->getLimiterName(), $symfony->getKey(), $symfony->getRateLimit()->isAccepted(), $symfony->getRateLimit()->getLimit(), $symfony->getRateLimit()->getRemainingTokens()]);
        }

        self::assertSame([['alice', 1], ['alice', 1], ['alice', 1], ['alice', 1]], $api->calls);
    }

    public function testTheRefusalNamesNoRouteWithoutOneAndWorksWithoutDispatcher(): void
    {
        $events = new RecordingEvents();
        $enforcer = Enforcers::of(['api' => new ScriptedLimiter(1)], $events);
        $enforcer->enforce($this->request(), [new Rule('api')]);

        try {
            $enforcer->enforce($this->request(), [new Rule('api')], 'contact');
            $enforcer->enforce($this->request(), [new Rule('api')], 'contact');
            self::fail('The second submission is refused.');
        } catch (TooManyRequests) {
            self::assertCount(2, $events->events);
            self::assertInstanceOf(RateLimitExceeded::class, $events->events[0]);
            self::assertNull($events->events[0]->route);
            self::assertSame('contact', $events->events[0]->form);
            self::assertSame('alice|form:contact', $events->events[0]->key);
        }

        $this->expectException(TooManyRequests::class);
        $quiet = Enforcers::of(['api' => new ScriptedLimiter(1)]);
        $quiet->enforce($this->request(), [new Rule('api', 2)]);
    }

    public function testALimiterInObservationReportsAndLetsTheRequestGoOn(): void
    {
        $watched = new ScriptedLimiter(1);
        $events = new RecordingEvents();
        $logger = new RecordingLogger();
        $enforcer = Enforcers::of(['watched' => $watched, 'wide' => new ScriptedLimiter(10, 30)], $events, observed: ['watched'], logger: $logger);

        $first = $enforcer->enforce($this->request(), [new Rule('watched'), new Rule('wide')], 'contact');
        self::assertSame(['watched', 0], [$first?->limiter, $first?->remaining]);
        self::assertSame([], $events->events);

        $request = $this->request();
        $request->attributes->set('_route', 'search');

        $second = $enforcer->enforce($request, [new Rule('watched'), new Rule('wide')], 'contact');

        self::assertSame(['wide', 8], [$second?->limiter, $second?->remaining], 'The refusal is left out of the headers.');
        $refused = new Decision(false, 1, 0, 60, 60, null, 'watched');
        self::assertEquals([new RateLimitObserved('watched', 'alice|form:contact', $refused, 'search', 'contact')], $events->events);
        self::assertSame([[LogLevel::WARNING, 'The rate limit "{limiter}" in observation would have refused a request.', ['limiter' => 'watched', 'route' => 'search', 'form' => 'contact', 'limit' => 1, 'retry_after' => 60]]], $logger->records);

        $quiet = Enforcers::of(['watched' => new ScriptedLimiter(1)], observed: ['watched']);
        $quiet->enforce($this->request(), [new Rule('watched')]);
        self::assertNull($quiet->enforce($this->request(), [new Rule('watched')]), 'Neither a dispatcher nor a logger is needed.');
    }

    public function testAnEnforcedLimiterBesideAnObservedOneStillRefuses(): void
    {
        $events = new RecordingEvents();
        $logger = new RecordingLogger();
        $enforcer = Enforcers::of(['watched' => new ScriptedLimiter(1), 'api' => new ScriptedLimiter(1)], $events, observed: ['watched'], logger: $logger);
        $enforcer->enforce($this->request(), [new Rule('watched'), new Rule('api')]);

        try {
            $enforcer->enforce($this->request(), [new Rule('watched'), new Rule('api')]);
            self::fail('The enforced limiter refuses.');
        } catch (TooManyRequests $tooManyRequests) {
            self::assertSame('api', $tooManyRequests->decision->limiter);
            self::assertCount(3, $events->events);
            self::assertInstanceOf(RateLimitObserved::class, $events->events[0]);
            self::assertInstanceOf(RateLimitExceeded::class, $events->events[1]);
            self::assertInstanceOf(RateLimitExceededEvent::class, $events->events[2]);
            self::assertNull($events->events[0]->route);
            self::assertNull($events->events[0]->form);
            self::assertCount(1, $logger->records);
        }
    }

    public function testTheAmountAndKeyOfTheRuleWinOverTheLimiters(): void
    {
        $api = new ScriptedLimiter(10);
        $request = $this->request();
        $request->headers->set('X-Other', 'bob');

        Enforcers::of(['api' => $api])->enforce($request, [new Rule('api', 4, 'account'), new Rule('api')]);

        self::assertSame([['bob', 4], ['alice', 1]], $api->calls);
    }

    public function testTheTightestAcceptedDecisionIsReturned(): void
    {
        $enforcer = Enforcers::of();

        $decision = $enforcer->enforce($this->request(), [new Rule('wide'), new Rule('api'), new Rule('free')]);
        self::assertSame(['api', 2], [$decision?->limiter, $decision?->remaining]);

        $decision = $enforcer->enforce($this->request(), [new Rule('free'), new Rule('api'), new Rule('wide', 8)]);
        self::assertSame(['api', 1], [$decision?->limiter, $decision?->remaining]);

        $decision = $enforcer->enforce($this->request(), [new Rule('api'), new Rule('wide')]);
        self::assertSame(['api', 0], [$decision?->limiter, $decision?->remaining]);

        self::assertNull($enforcer->enforce($this->request(), [new Rule('free')])?->limit);
    }

    public function testARequestWithoutKeyIsNotCounted(): void
    {
        $api = new ScriptedLimiter(1);

        self::assertNull(Enforcers::of(['api' => $api])->enforce(Request::create('/'), [new Rule('api'), new Rule('api')]));
        self::assertSame([], $api->calls);

        Enforcers::of(['api' => $api])->enforce($this->request(), [new Rule('api', key: 'account'), new Rule('api')]);
        self::assertSame([['alice', 1]], $api->calls, 'A rule without key does not stop the next.');
        self::assertNull(Enforcers::of()->enforce($this->request(), []));
    }

    public function testALongKeyIsHashed(): void
    {
        $api = new ScriptedLimiter(10);
        $enforcer = Enforcers::of(['api' => $api]);
        $long = str_repeat('k', 200);

        $enforcer->enforce($this->request($long), [new Rule('api')]);
        $enforcer->enforce($this->request($long.'k'), [new Rule('api')]);

        self::assertSame([[$long, 1], ['sha256:'.hash('sha256', $long.'k'), 1]], $api->calls);
        self::assertSame(200, RateLimitEnforcer::MAX_KEY_LENGTH);
    }

    public function testTheKeyOfAStrategyOrOfTheLimiter(): void
    {
        $enforcer = Enforcers::of();
        $request = $this->request();
        $request->headers->set('X-Other', 'bob');

        self::assertSame('alice', $enforcer->keyOf($request, 'api'));
        self::assertSame('bob', $enforcer->keyOf($request, 'api', 'account'));
        self::assertNull($enforcer->keyOf(Request::create('/'), 'api'));
    }

    public function testOneConsumptionForAKeyAlreadyHashed(): void
    {
        $api = new ScriptedLimiter(1);
        $events = new RecordingEvents();
        $enforcer = Enforcers::of(['api' => $api, 'watched' => new ScriptedLimiter(1)], $events, observed: ['watched']);
        $request = $this->request();

        self::assertTrue($enforcer->consume($request, 'api', 'key:1', 1)->accepted);
        self::assertSame([['key:1', 1]], $api->calls);

        $enforcer->consume($request, 'watched', 'key:1', 1);
        $observed = $enforcer->consume($request, 'watched', 'key:1', 1);
        self::assertFalse($observed->accepted);
        self::assertSame('watched', $observed->limiter);
        self::assertInstanceOf(RateLimitObserved::class, $events->events[0]);

        $this->expectException(TooManyRequests::class);
        $enforcer->consume($request, 'api', 'key:1', 1);
    }

    public function testTheTightestAcceptedDecisionIsRemembered(): void
    {
        $enforcer = Enforcers::of();
        $request = Request::create('/');
        $wide = Decision::accepted(10, 8, 30)->named('wide');
        $tight = Decision::accepted(3, 1, 60)->named('api');

        $enforcer->remember($request, $wide);
        self::assertSame($wide, $request->attributes->get(RateLimitEnforcer::DECISION_ATTRIBUTE));

        $enforcer->remember($request, $tight);
        $enforcer->remember($request, $wide);
        $enforcer->remember($request, Decision::refused(3, 0, 60, 60)->named('refused'));
        self::assertSame($tight, $request->attributes->get(RateLimitEnforcer::DECISION_ATTRIBUTE));
        self::assertSame('_phil_rate_limit', RateLimitEnforcer::DECISION_ATTRIBUTE);
    }

    public function testADecisionAsSymfonysRateLimit(): void
    {
        $clock = new MockClock('2026-11-28 12:00:00');
        $enforcer = Enforcers::of(clock: $clock);

        $refused = $enforcer->rateLimitOf(Decision::refused(3, 0, 60, 20)->named('api'));
        self::assertSame([false, 0, 3], [$refused->isAccepted(), $refused->getRemainingTokens(), $refused->getLimit()]);
        self::assertSame('2026-11-28 12:00:20', $refused->getRetryAfter()->format('Y-m-d H:i:s'));
        self::assertSame('2026-11-28 12:01:00', $refused->getResetAt()?->format('Y-m-d H:i:s'));

        $forced = $enforcer->rateLimitOf(Decision::refused(3, 0, 60, 20), true);
        self::assertTrue($forced->isAccepted());

        $unlimited = $enforcer->rateLimitOf(Decision::accepted(null, 0, 0));
        self::assertSame([true, \PHP_INT_MAX], [$unlimited->isAccepted(), $unlimited->getLimit()]);
        self::assertSame('2026-11-28 12:00:00', $unlimited->getRetryAfter()->format('Y-m-d H:i:s'));
    }

    public function testWithoutAClockTheDecisionIsCountedFromTheGlobalClock(): void
    {
        self::mockTime('2026-12-31 23:59:59 UTC');

        self::assertSame('2027-01-01 00:00:19', Enforcers::of()->rateLimitOf(Decision::refused(3, 0, 60, 20))->getRetryAfter()->format('Y-m-d H:i:s'));
    }

    public function testTheHeadersOfADecision(): void
    {
        self::assertSame(['RateLimit-Limit' => '3', 'RateLimit-Remaining' => '1', 'RateLimit-Reset' => '9'], Enforcers::of(style: HeaderStyle::Legacy)->headersOf(Decision::accepted(3, 1, 9)));
    }

    public function testAnUnknownLimiterOrStrategyIsALogicError(): void
    {
        $enforcer = Enforcers::of();

        try {
            $enforcer->enforce(Request::create('/'), [new Rule('nope')]);
            self::fail('An unknown limiter is refused.');
        } catch (UnknownLimiter $unknownLimiter) {
            self::assertSame('No rate limiter is named "nope"; the limiters declared are "api", "wide", "free".', $unknownLimiter->getMessage());
        }

        $this->expectExceptionObject(UnknownLimiter::key('nope', ['header', 'account']));

        $enforcer->enforce($this->request(), [new Rule('api', key: 'nope')]);
    }

    public function testTheEnforcerPenalizesEachRefusal(): void
    {
        $penalty = new ScriptedLimiter(3);
        $events = new RecordingEvents();
        $keys = new KeyResolvers(new Locator(['header' => new HeaderKey()]), ['header']);
        $limiters = new Limiters(new Locator(['api' => new ScriptedLimiter(1), 'penalty' => $penalty]), ['api' => ['key' => 'header', 'amount' => 1], 'penalty' => ['key' => 'header', 'amount' => 1]]);
        $banishment = new Banishment($limiters, $keys, new CacheBanList(new ArrayAdapter(), new MockClock()), 'penalty', 3600, $events);
        $enforcer = new RateLimitEnforcer($limiters, $keys, new RateLimitHeaders(HeaderStyle::Draft), $events, banishment: $banishment);

        $enforcer->enforce($this->request(), [new Rule('api')]);
        self::assertSame([], $penalty->calls, 'An accepted request is no penalty.');

        try {
            $enforcer->enforce($this->request(), [new Rule('api')]);
            self::fail('The limiter refuses.');
        } catch (TooManyRequests) {
            self::assertSame([['alice', 1]], $penalty->calls);
            self::assertInstanceOf(RateLimitExceeded::class, $events->events[0]);
        }
    }

    public function testAnEnforcedRefusalIsReportedAsAbuseAndAnObservedOneIsNot(): void
    {
        $events = new RecordingEvents();
        $keys = new KeyResolvers(new Locator(['header' => new HeaderKey()]), ['header']);
        $limiters = new Limiters(new Locator(['api' => new ScriptedLimiter(1), 'watched' => new ScriptedLimiter(1)]), ['api' => ['key' => 'header', 'amount' => 1], 'watched' => ['key' => 'header', 'amount' => 1, 'observe' => true]]);
        $enforcer = new RateLimitEnforcer($limiters, $keys, new RateLimitHeaders(HeaderStyle::Draft), abuse: new AbuseReporter(events: $events));
        $request = $this->request();
        $request->attributes->set('_route', 'search');

        $enforcer->enforce($request, [new Rule('watched'), new Rule('api')], 'contact');
        $enforcer->enforce($request, [new Rule('watched')], 'contact');
        self::assertSame([], $events->events, 'An accepted request and an observed refusal are no abuse.');

        try {
            $enforcer->enforce($request, [new Rule('api')], 'contact');
            self::fail('The limiter refuses.');
        } catch (TooManyRequests) {
            self::assertEquals([new AbuseDetected('rate_limit.refused', null, 'search', ['limiter' => 'api', 'form' => 'contact'])], $events->events);
        }
    }

    public function testAKeyIsBoundedAsALimiterReceivesIt(): void
    {
        $long = str_repeat('a', RateLimitEnforcer::MAX_KEY_LENGTH + 1);

        self::assertSame('sha256:'.hash('sha256', $long), RateLimitEnforcer::bounded($long));
        self::assertSame(substr($long, 1), RateLimitEnforcer::bounded(substr($long, 1)));
    }

    private function request(string $account = 'alice'): Request
    {
        $request = Request::create('/');
        $request->headers->set('X-Account', $account);

        return $request;
    }
}
