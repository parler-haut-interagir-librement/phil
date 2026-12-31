<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\PodcastBundle\Domain\Contract\DownloadLog;
use Phil\PodcastBundle\Domain\Model\CountedListener;
use Phil\PodcastBundle\Domain\Model\DailyDownloads;

/**
 * The downloads, in the tables `phil_podcast_downloads` and `phil_podcast_listener`.
 */
final readonly class DbalDownloadLog implements DownloadLog
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function count(string $episode, string $day, string $digest): bool
    {
        $listener = ['episode_id' => $episode, 'counted_on' => $day, 'digest' => $digest];

        // Read first: a player asks for the same file many times, and most of its requests end here.
        if ($this->isCounted($listener)) {
            return false;
        }

        $this->openDay($episode, $day);

        try {
            $this->connection->transactional(static function (Connection $connection) use ($listener, $episode, $day): void {
                $connection->insert(CountedListener::TABLE, $listener);
                $connection->executeStatement('UPDATE '.DailyDownloads::TABLE.' SET total = total + 1 WHERE episode_id = ? AND counted_on = ?', [$episode, $day]);
            });
        } catch (UniqueConstraintViolationException) {
            // Another request of the same listener, at once, counted it.
            return false;
        }

        return true;
    }

    #[Override]
    public function carryOver(string $episode, string $day, int $total): void
    {
        $this->openDay($episode, $day);
        $this->connection->update(DailyDownloads::TABLE, ['carried_over' => $total], ['episode_id' => $episode, 'counted_on' => $day]);
    }

    #[Override]
    public function totals(array $episodes): array
    {
        if ([] === $episodes) {
            return [];
        }

        /** @var array<string, int|string> $totals */
        $totals = $this->connection->executeQuery(
            'SELECT episode_id, SUM(total + carried_over) FROM '.DailyDownloads::TABLE.' WHERE episode_id IN (?) GROUP BY episode_id',
            [$episodes],
            [ArrayParameterType::STRING],
        )->fetchAllKeyValue();

        return array_map(intval(...), $totals);
    }

    #[Override]
    public function daily(string $episode, string $from, string $to): array
    {
        /** @var array<string, int|string> $days */
        $days = $this->connection->executeQuery(
            'SELECT counted_on, total + carried_over FROM '.DailyDownloads::TABLE.' WHERE episode_id = ? AND counted_on BETWEEN ? AND ? AND total + carried_over > 0 ORDER BY counted_on',
            [$episode, $from, $to],
        )->fetchAllKeyValue();

        return array_map(intval(...), $days);
    }

    #[Override]
    public function purge(string $before): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM '.CountedListener::TABLE.' WHERE counted_on < ?', [$before]);
    }

    #[Override]
    public function forget(string $episode): void
    {
        $this->connection->delete(CountedListener::TABLE, ['episode_id' => $episode]);
        $this->connection->delete(DailyDownloads::TABLE, ['episode_id' => $episode]);
    }

    /**
     * @param array{episode_id: string, counted_on: string, digest: string} $listener
     */
    private function isCounted(array $listener): bool
    {
        return false !== $this->connection->fetchOne(
            'SELECT 1 FROM '.CountedListener::TABLE.' WHERE episode_id = ? AND counted_on = ? AND digest = ?',
            array_values($listener),
        );
    }

    /**
     * Creates the row of the day, at zero, on its own: on MySQL, transactions that each look for the missing row, then
     * insert it, lock one another out.
     */
    private function openDay(string $episode, string $day): void
    {
        if (false !== $this->connection->fetchOne('SELECT 1 FROM '.DailyDownloads::TABLE.' WHERE episode_id = ? AND counted_on = ?', [$episode, $day])) {
            return;
        }

        try {
            // In a transaction, so that a refused row undoes nothing of the one the application may have open.
            $this->connection->transactional(static function (Connection $connection) use ($episode, $day): void {
                $connection->insert(DailyDownloads::TABLE, ['episode_id' => $episode, 'counted_on' => $day, 'total' => 0]);
            });
        } catch (UniqueConstraintViolationException) {
            // Another request opened it.
        }
    }
}
