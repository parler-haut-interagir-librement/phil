<?php

declare(strict_types=1);

namespace Phil\RateLimit\Tests\Unit;

use Override;
use Symfony\Component\RateLimiter\LimiterStateInterface;

/**
 * A count that expires after the seconds it is given, or never.
 */
final readonly class ExpiringState implements LimiterStateInterface
{
    public function __construct(
        private string $id,
        private ?int $seconds,
    ) {
    }

    #[Override]
    public function getId(): string
    {
        return $this->id;
    }

    #[Override]
    public function getExpirationTime(): ?int
    {
        return $this->seconds;
    }
}
