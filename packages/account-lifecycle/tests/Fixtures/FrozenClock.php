<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Fixtures;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * A clock that moves only when a test says so.
 */
final class FrozenClock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct(string $now = '2026-12-04T10:00:00+00:00')
    {
        $this->now = new DateTimeImmutable($now);
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function set(string $now): void
    {
        $this->now = new DateTimeImmutable($now);
    }

    public function advance(string $interval): void
    {
        $this->now = $this->now->modify($interval);
    }
}
