<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Tests\Unit\Fixture;

use Override;
use Phil\RateLimitBundle\Application\Contract\Limiter;
use Phil\RateLimitBundle\Domain\ValueObject\Decision;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

/**
 * A limiter whose storage is down: each consumption throws what it was given.
 */
final readonly class FailingLimiter implements Limiter
{
    public function __construct(
        private Throwable $failure = new RuntimeException('Connection refused'),
    ) {
    }

    #[Override]
    public function consume(string $key, int $amount, Request $request): Decision
    {
        throw $this->failure;
    }
}
