<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Infrastructure\Store;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\MonitoringBundle\Domain\Contract\HeartbeatStore;
use Psr\Cache\CacheItemPoolInterface;

/**
 * The heartbeats in a PSR-6 cache pool, two keys per task that never expire: the last beat, `{"beat": "<ATOM>"}`, and
 * the alert of a beat, `{"beat": "<ATOM in UTC>", "deliveries": list<string>, "complete": bool}`. A beat never writes
 * the second, nor an alert the first, so that neither loses what the other records at the same moment.
 *
 * Give it a pool that does not evict — on a filesystem, or on Valkey or Redis without an eviction policy —: a lost
 * beat reads as a task that never ran, which is not alerted. An entry in another shape reads as no beat, or no alert.
 */
final readonly class CacheHeartbeatStore implements HeartbeatStore
{
    public const string KEY_PREFIX = 'phil_monitoring.heartbeat.';

    public const string ALERT_KEY_PREFIX = 'phil_monitoring.heartbeat_alert.';

    private const string FORMAT = 'Y-m-d\TH:i:s.uP';

    public function __construct(
        private CacheItemPoolInterface $pool,
    ) {
    }

    #[Override]
    public function lastBeat(string $task): ?DateTimeImmutable
    {
        $beat = $this->record(self::KEY_PREFIX, $task)['beat'] ?? null;
        $at = \is_string($beat) ? DateTimeImmutable::createFromFormat(self::FORMAT, $beat) : false;

        return false === $at ? null : $at;
    }

    #[Override]
    public function beat(string $task, DateTimeImmutable $at): void
    {
        $this->save(self::KEY_PREFIX, $task, ['beat' => $at->format(self::FORMAT)]);
    }

    #[Override]
    public function isAlerted(string $task, DateTimeImmutable $beat): bool
    {
        return $this->alert($task, $beat)['complete'];
    }

    #[Override]
    public function markAlerted(string $task, DateTimeImmutable $beat): void
    {
        $this->save(self::ALERT_KEY_PREFIX, $task, ['complete' => true] + $this->alert($task, $beat));
    }

    #[Override]
    public function deliveries(string $task, DateTimeImmutable $beat): array
    {
        return $this->alert($task, $beat)['deliveries'];
    }

    #[Override]
    public function markDelivered(string $task, DateTimeImmutable $beat, string $delivery): void
    {
        $alert = $this->alert($task, $beat);
        $alert['deliveries'][] = $delivery;
        $this->save(self::ALERT_KEY_PREFIX, $task, $alert);
    }

    /**
     * The alert of the lateness that follows `$beat`, empty when the one kept is of another beat.
     *
     * @return array{beat: string, deliveries: list<string>, complete: bool}
     */
    private function alert(string $task, DateTimeImmutable $beat): array
    {
        $record = $this->record(self::ALERT_KEY_PREFIX, $task);
        $of = $beat->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);

        if ($of !== ($record['beat'] ?? null)) {
            $record = [];
        }

        $deliveries = $record['deliveries'] ?? null;

        return [
            'beat' => $of,
            'deliveries' => \is_array($deliveries) ? array_values(array_filter($deliveries, is_string(...))) : [],
            'complete' => true === ($record['complete'] ?? null),
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    private function record(string $prefix, string $task): array
    {
        $record = $this->pool->getItem($this->key($prefix, $task))->get();

        return \is_array($record) ? $record : [];
    }

    /**
     * @param array<array-key, mixed> $record
     */
    private function save(string $prefix, string $task, array $record): void
    {
        $this->pool->save($this->pool->getItem($this->key($prefix, $task))->set($record));
    }

    /**
     * A task name may hold a character PSR-6 reserves, such as the colon: the key holds its hash.
     */
    private function key(string $prefix, string $task): string
    {
        return $prefix.hash('xxh128', $task);
    }
}
