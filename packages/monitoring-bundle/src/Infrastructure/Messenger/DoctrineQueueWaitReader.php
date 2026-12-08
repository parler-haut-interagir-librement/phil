<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Infrastructure\Messenger;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Override;
use Phil\MonitoringBundle\Application\Contract\QueueWaitReader;
use Phil\MonitoringBundle\Application\Queue\QueueWait;
use Phil\MonitoringBundle\Domain\Exception\InvalidValue;
use Psr\Clock\ClockInterface;

/**
 * The wait of a queue of the Doctrine transport, read from its table: the messages of the queue no worker has taken
 * whose `available_at` has passed. The transport writes its dates in UTC without a time zone, so they are read in UTC
 * whatever the time zone of PHP; a date in another format throws rather than hide the due messages.
 */
final readonly class DoctrineQueueWaitReader implements QueueWaitReader
{
    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
        private string $table = 'messenger_messages',
        private string $queueName = 'default',
    ) {
    }

    #[Override]
    public function wait(): ?QueueWait
    {
        $utc = new DateTimeZone('UTC');
        $format = $this->connection->getDatabasePlatform()->getDateTimeFormatString();
        $now = $this->clock->now()->setTimezone($utc);

        $row = $this->connection->createQueryBuilder()
            ->select('MIN(m.created_at) AS queued_at', 'MIN(m.available_at) AS available_at')
            ->from($this->table, 'm')
            ->where('m.queue_name = :queue')
            ->andWhere('m.delivered_at IS NULL')
            ->andWhere('m.available_at <= :now')
            ->setParameter('queue', $this->queueName)
            ->setParameter('now', $now->format($format))
            ->fetchAssociative();

        $queuedAt = $row['queued_at'] ?? null;

        // MIN() over no row: no message is due.
        if (null === $queuedAt) {
            return null;
        }

        // The query keeps the messages available by now, so only the age can come out negative: from a clock behind the
        // one that wrote the message.
        return new QueueWait(
            max(0, $now->getTimestamp() - $this->date($queuedAt, $format, $utc)->getTimestamp()),
            $now->getTimestamp() - $this->date($row['available_at'] ?? null, $format, $utc)->getTimestamp(),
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
