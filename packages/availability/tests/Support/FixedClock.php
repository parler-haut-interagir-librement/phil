<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Psr\Clock\ClockInterface;

/**
 * A clock that stands still until a test moves it, in UTC.
 */
final class FixedClock implements ClockInterface
{
    public function __construct(
        public string $time,
    ) {
    }

    #[Override]
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable($this->time, new DateTimeZone('UTC'));
    }
}
