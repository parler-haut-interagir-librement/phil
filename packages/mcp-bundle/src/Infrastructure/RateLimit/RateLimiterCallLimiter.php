<?php

declare(strict_types=1);

namespace Phil\McpBundle\Infrastructure\RateLimit;

use Override;
use Phil\McpBundle\Application\Contract\CallLimiter;
use Phil\McpBundle\Domain\Caller;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * The calls of each caller counted by a limiter of symfony/rate-limiter.
 */
final readonly class RateLimiterCallLimiter implements CallLimiter
{
    public function __construct(
        private RateLimiterFactoryInterface $limiters,
    ) {
    }

    #[Override]
    public function consume(Caller $caller): bool
    {
        return $this->limiters->create($caller->id)->consume()->isAccepted();
    }
}
