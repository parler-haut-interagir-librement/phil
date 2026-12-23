<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Infrastructure\Messenger;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Override;
use Phil\MonitoringBundle\Application\Contract\QueueWaitReader;
use Phil\MonitoringBundle\Application\Queue\QueueWait;
use Phil\MonitoringBundle\Domain\Exception\InvalidValue;
use Psr\Clock\ClockInterface;

/**
 * The wait of a queue of the Doctrine transport, read from its table: the messages the transport would deliver now, whose
 * `available_at` has passed and that no worker holds. A message taken longer ago than the transport's
 * `redeliver_timeout` was left by its worker, and is due again since then. The transport writes its dates in UTC without
 * a time zone, so they are read in UTC whatever the time zone of PHP; a date in another format throws rather than hide
 * the due messages.
 */
final readonly class DoctrineQueueWaitReader implements QueueWaitReader
{
    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
        private string $table = 'messenger_messages',
        private string $queueName = 'default',
        private int $redeliverTimeout = 3600,
    ) {
    }

    #[Override]
    public function wait(): ?QueueWait
    {
        $utc = new DateTimeZone('UTC');
        $format = $this->connection->getDatabasePlatform()->getDateTimeFormatString();
        $now = $this->clock->now()->setTimezone($utc);

        $row = $this->connection->createQueryBuilder()
            ->select(
                'MIN(m.created_at) AS queued_at',
                'MIN(CASE WHEN m.delivered_at IS NULL THEN m.available_at END) AS available_at',
                'MIN(m.delivered_at) AS delivered_at',
            )
            ->from($this->table, 'm')
            ->where('m.queue_name = :queue')
            ->andWhere('m.delivered_at IS NULL OR m.delivered_at < :redeliver_limit')
            ->andWhere('m.available_at <= :now')
            ->setParameter('queue', $this->queueName)
            ->setParameter('now', $now->format($format))
            ->setParameter('redeliver_limit', $now->sub(new DateInterval(\sprintf('PT%dS', $this->redeliverTimeout)))->format($format))
            ->fetchAssociative();

        $queuedAt = $row['queued_at'] ?? null;

        // MIN() over no row: no message is due.
        if (null === $queuedAt) {
            return null;
        }

        $firstDueAt = $row['available_at'] ?? null;
        $takenAt = $row['delivered_at'] ?? null;
        $dueSince = min(
            null === $firstDueAt ? \PHP_INT_MAX : $this->date($firstDueAt, $format, $utc)->getTimestamp(),
            null === $takenAt ? \PHP_INT_MAX : $this->date($takenAt, $format, $utc)->getTimestamp() + $this->redeliverTimeout,
        );

        // The query keeps the messages due by now, so only the age can come out negative: from a clock behind the one
        // that wrote the message.
        return new QueueWait(
            max(0, $now->getTimestamp() - $this->date($queuedAt, $format, $utc)->getTimestamp()),
            $now->getTimestamp() - $dueSince,
        );
    }

    private function date(mixed $value, string $format, DateTimeZone $utc): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat($format, \is_string($value) ? $value : '', $utc);

        if (false === $date) {
            throw InvalidValue::because(\sprintf('The table "%s" holds a date that is not in the format "%s" of its platform.', $this->table, $format));
        }

        return $date;
    }
}
