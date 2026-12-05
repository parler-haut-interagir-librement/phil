<?php

declare(strict_types=1);

namespace Phil\SurveyBundle\Tests\Fixtures;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

/**
 * A frozen clock that keeps the seconds of each sleep it is asked for, in order.
 */
final class SleepingClock implements ClockInterface
{
    /** @var list<float|int> */
    public array $sleeps = [];

    private MockClock $clock;

    public function __construct(string $now = '2026-11-21 19:30:00 UTC')
    {
        $this->clock = new MockClock($now);
    }

    #[Override]
    public function now(): DateTimeImmutable
    {
        return $this->clock->now();
    }

    #[Override]
    public function sleep(float|int $seconds): void
    {
        $this->sleeps[] = $seconds;
        $this->clock->sleep($seconds);
    }

    #[Override]
    public function withTimeZone(DateTimeZone|string $timezone): static
    {
        return $this;
    }
}
