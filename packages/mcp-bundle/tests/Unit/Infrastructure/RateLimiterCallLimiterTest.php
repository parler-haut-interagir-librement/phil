<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Infrastructure;

use Phil\McpBundle\Domain\Caller;
use Phil\McpBundle\Infrastructure\RateLimit\RateLimiterCallLimiter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

#[CoversClass(RateLimiterCallLimiter::class)]
final class RateLimiterCallLimiterTest extends TestCase
{
    public function testEachCallerHasItsOwnCount(): void
    {
        $limiter = new RateLimiterCallLimiter(new RateLimiterFactory(['id' => 'mcp', 'policy' => 'fixed_window', 'limit' => 2, 'interval' => '1 minute'], new InMemoryStorage()));
        $first = new Caller('api_token:t1', []);

        self::assertTrue($limiter->consume($first));
        self::assertTrue($limiter->consume($first));
        self::assertFalse($limiter->consume($first));
        self::assertTrue($limiter->consume(new Caller('api_token:t2', [])));
    }
}
