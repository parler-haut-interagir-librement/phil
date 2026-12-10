<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Infrastructure\Store;

use DateTimeImmutable;
use Override;
use Phil\MonitoringBundle\Domain\Contract\CheckStreakStore;
use Phil\MonitoringBundle\Domain\ValueObject\CheckStreak;
use Psr\Cache\CacheItemPoolInterface;

/**
 * The streaks in a PSR-6 cache pool, one key per check that never expires:
 * `{"failures": int, "successes": int, "incident_since": "<ATOM>"|null}`. A lost or malformed entry reads as an empty
 * streak: the incident it held is forgotten, and opens again only after as many failures as the threshold asks.
 */
final readonly class CacheCheckStreakStore implements CheckStreakStore
{
    public const string KEY_PREFIX = 'phil_monitoring.check_streak.';

    private const string FORMAT = 'Y-m-d\TH:i:s.uP';

    public function __construct(
        private CacheItemPoolInterface $pool,
    ) {
    }

    #[Override]
    public function streak(string $check): CheckStreak
    {
        $record = $this->pool->getItem($this->key($check))->get();

        if (!\is_array($record)) {
            return new CheckStreak();
        }

        $failures = $record['failures'] ?? null;
        $successes = $record['successes'] ?? null;
        $since = $record['incident_since'] ?? null;
        $incidentSince = \is_string($since) ? DateTimeImmutable::createFromFormat(self::FORMAT, $since) : null;

        if (!\is_int($failures) || $failures < 0 || !\is_int($successes) || $successes < 0 || false === $incidentSince) {
            return new CheckStreak();
        }

        return new CheckStreak($failures, $successes, $incidentSince);
    }

    #[Override]
    public function save(string $check, CheckStreak $streak): void
    {
        $this->pool->save($this->pool->getItem($this->key($check))->set([
            'failures' => $streak->failures,
            'successes' => $streak->successes,
            'incident_since' => $streak->incidentSince?->format(self::FORMAT),
        ]));
    }

    /**
     * A check name may hold a character PSR-6 reserves, such as the colon: the key holds its hash.
     */
    private function key(string $check): string
    {
        return self::KEY_PREFIX.hash('xxh128', $check);
    }
}
