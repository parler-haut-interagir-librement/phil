<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Psr\Clock\ClockInterface;

/**
 * A clock that stays where the test puts it.
 */
final class FrozenClock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct(string $now = '2026-12-01T09:00:00+00:00')
    {
        $this->now = new DateTimeImmutable($now);
    }

    #[Override]
    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function at(int $timestamp): void
    {
        $this->now = new DateTimeImmutable('@'.$timestamp);
    }
}
