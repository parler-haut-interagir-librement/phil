<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Infrastructure\Memory;

use Override;
use Phil\ReportingBundle\Application\Contract\ScheduledRunLog;
use Phil\ReportingBundle\Domain\ValueObject\Period;
use Phil\ReportingBundle\Infrastructure\Store\ScheduledRunKey;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The last period of each schedule in memory, for the tests and the `sync://` transport: forgotten when the container
 * is reset.
 */
final class InMemoryScheduledRunLog implements ScheduledRunLog, ResetInterface
{
    /** @var array<string, string> */
    private array $periods = [];

    #[Override]
    public function claim(string $schedule, Period $period): bool
    {
        $key = ScheduledRunKey::of($period);

        if (($this->periods[$schedule] ?? null) === $key) {
            return false;
        }

        $this->periods[$schedule] = $key;

        return true;
    }

    #[Override]
    public function release(string $schedule, Period $period): void
    {
        if (($this->periods[$schedule] ?? null) === ScheduledRunKey::of($period)) {
            unset($this->periods[$schedule]);
        }
    }

    #[Override]
    public function reset(): void
    {
        $this->periods = [];
    }
}
