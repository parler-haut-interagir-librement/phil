<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Override;
use Phil\ReportingBundle\Application\Contract\ScheduledRunLog;
use Phil\ReportingBundle\Domain\ValueObject\Period;
use Phil\ReportingBundle\Infrastructure\Store\ScheduledRunKey;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The last run of each schedule in memory, for the tests and the `sync://` transport: forgotten when the container is
 * reset.
 */
final class InMemoryScheduledRunLog implements ScheduledRunLog, ResetInterface
{
    /** @var array<string, string> */
    private array $runs = [];

    #[Override]
    public function claim(string $schedule, Period $period, ?DateTimeImmutable $dueAt = null): bool
    {
        $key = ScheduledRunKey::of($period, $dueAt);

        if (($this->runs[$schedule] ?? null) === $key) {
            return false;
        }

        $this->runs[$schedule] = $key;

        return true;
    }

    #[Override]
    public function release(string $schedule, Period $period, ?DateTimeImmutable $dueAt = null): void
    {
        if (($this->runs[$schedule] ?? null) === ScheduledRunKey::of($period, $dueAt)) {
            unset($this->runs[$schedule]);
        }
    }

    #[Override]
    public function reset(): void
    {
        $this->runs = [];
    }
}
