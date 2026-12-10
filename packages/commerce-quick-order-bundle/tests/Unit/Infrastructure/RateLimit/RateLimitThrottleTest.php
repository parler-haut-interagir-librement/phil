<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Infrastructure\RateLimit;

use Phil\CommerceQuickOrderBundle\Domain\ThrottledAction;
use Phil\CommerceQuickOrderBundle\Infrastructure\RateLimit\RateLimitThrottle;
use Phil\RateLimitBundle\Application\Exception\TooManyRequests;
use Phil\RateLimitBundle\Application\KeyResolvers;
use Phil\RateLimitBundle\Application\Limiters;
use Phil\RateLimitBundle\Application\RateLimitEnforcer;
use Phil\RateLimitBundle\Application\RateLimitHeaders;
use Phil\RateLimitBundle\Infrastructure\Key\ClientIpKey;
use Phil\RateLimitBundle\Infrastructure\RateLimiter\SymfonyLimiter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Two pastes a minute and one scan per client address, counted by the limiters of phil/rate-limit-bundle.
 */
#[CoversClass(RateLimitThrottle::class)]
final class RateLimitThrottleTest extends TestCase
{
    private RequestStack $requests;

    protected function setUp(): void
    {
        $this->requests = new RequestStack();
    }

    public function testAPasteIsRefusedPastItsLimit(): void
    {
        $throttle = $this->throttle(['paste' => 'paste', 'scan' => 'scan']);
        $this->requests->push(Request::create('/cart/quick-order', 'POST', server: ['REMOTE_ADDR' => '203.0.113.7']));
        $throttle->hold(ThrottledAction::Paste);
        $throttle->hold(ThrottledAction::Paste);
        $throttle->hold(ThrottledAction::Scan);

        try {
            $throttle->hold(ThrottledAction::Paste);
            self::fail('The third paste is refused.');
        } catch (TooManyRequests $tooManyRequests) {
            self::assertSame('paste', $tooManyRequests->decision->limiter);
        }

        $this->expectException(TooManyRequests::class);

        $throttle->hold(ThrottledAction::Scan);
    }

    public function testAPasteConsumesWhatItWeighs(): void
    {
        $throttle = $this->throttle(['paste' => 'paste', 'scan' => null]);
        $this->requests->push(Request::create('/cart/quick-order', 'POST', server: ['REMOTE_ADDR' => '203.0.113.7']));
        $throttle->hold(ThrottledAction::Paste, 2);

        try {
            $throttle->hold(ThrottledAction::Paste);
            self::fail('The paste of two lines took the whole minute.');
        } catch (TooManyRequests $tooManyRequests) {
            self::assertSame(0, $tooManyRequests->decision->remaining);
        }
    }

    public function testEachClientCountsApart(): void
    {
        $throttle = $this->throttle(['paste' => null, 'scan' => 'scan']);
        $this->requests->push(Request::create('/scan', 'POST', server: ['REMOTE_ADDR' => '203.0.113.7']));
        $throttle->hold(ThrottledAction::Scan);
        $this->requests->pop();
        $this->requests->push(Request::create('/scan', 'POST', server: ['REMOTE_ADDR' => '198.51.100.9']));

        $throttle->hold(ThrottledAction::Scan);

        $this->expectNotToPerformAssertions();
    }

    public function testAnActionWithoutALimiterIsNeverCounted(): void
    {
        $throttle = $this->throttle(['paste' => null, 'scan' => 'scan']);
        $this->requests->push(Request::create('/cart/quick-order', 'POST', server: ['REMOTE_ADDR' => '203.0.113.7']));

        for ($paste = 0; $paste < 5; ++$paste) {
            $throttle->hold(ThrottledAction::Paste);
        }

        $this->expectNotToPerformAssertions();
    }

    public function testNothingIsCountedOutsideARequest(): void
    {
        $throttle = $this->throttle(['paste' => 'paste', 'scan' => 'scan']);

        for ($scan = 0; $scan < 5; ++$scan) {
            $throttle->hold(ThrottledAction::Scan);
        }

        $this->expectNotToPerformAssertions();
    }

    public function testTheMainRequestIsTheOneCounted(): void
    {
        $throttle = $this->throttle(['paste' => null, 'scan' => 'scan']);
        $this->requests->push(Request::create('/scan', 'POST', server: ['REMOTE_ADDR' => '203.0.113.7']));
        $throttle->hold(ThrottledAction::Scan);
        $this->requests->push(Request::create('/_fragment', server: ['REMOTE_ADDR' => '198.51.100.9']));

        $this->expectException(TooManyRequests::class);

        $throttle->hold(ThrottledAction::Scan);
    }

    /**
     * @param array{paste: string|null, scan: string|null} $limiters
     */
    private function throttle(array $limiters): RateLimitThrottle
    {
        $limiter = static fn (string $name, int $limit): SymfonyLimiter => new SymfonyLimiter(new RateLimiterFactory(['id' => $name, 'policy' => 'fixed_window', 'limit' => $limit, 'interval' => '1 minute'], new InMemoryStorage()), 60);
        $paste = $limiter('paste', 2);
        $scan = $limiter('scan', 1);
        $key = new ClientIpKey('a secret of the tests');
        $enforcer = new RateLimitEnforcer(
            new Limiters(new ServiceLocator(['paste' => static fn (): SymfonyLimiter => $paste, 'scan' => static fn (): SymfonyLimiter => $scan]), ['paste' => ['key' => 'ip', 'amount' => 1], 'scan' => ['key' => 'ip', 'amount' => 1]]),
            new KeyResolvers(new ServiceLocator(['ip' => static fn (): ClientIpKey => $key]), ['ip']),
            new RateLimitHeaders(),
        );

        return new RateLimitThrottle($enforcer, $this->requests, $limiters);
    }
}
