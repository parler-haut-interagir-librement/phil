<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Infrastructure\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Override;
use Phil\NewsletterBundle\Domain\Contract\DeliveryRepository;
use Phil\NewsletterBundle\Domain\Enum\DeliveryStatus;
use Phil\NewsletterBundle\Domain\Enum\SendRunStatus;
use Phil\NewsletterBundle\Domain\Model\Delivery;

/**
 * The deliveries in the table `phil_newsletter_delivery`, each created once by an insert that leaves a row of the
 * same id alone.
 */
final readonly class DbalDeliveryRepository implements DeliveryRepository
{
    private const string COLUMNS = 'id, subscriber_id, campaign_id, template, status, attempts, created_at, sent_at, run_id';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function create(Delivery $delivery): bool
    {
        return Sql::insertUnlessPresent($this->connection, NewsletterSchema::DELIVERIES, $this->row($delivery), ['id']);
    }

    #[Override]
    public function save(Delivery $delivery): void
    {
        $this->connection->executeStatement(
            \sprintf('UPDATE %s SET status = ?, attempts = ?, sent_at = ?, claimed_at = NULL WHERE id = ? AND status <> ?', NewsletterSchema::DELIVERIES),
            [$delivery->status->value, $delivery->attempts, $delivery->sentAt?->getTimestamp(), $delivery->id, DeliveryStatus::Bounced->value],
        );
    }

    #[Override]
    public function claim(string $id, DateTimeImmutable $now): bool
    {
        return 1 === $this->connection->executeStatement(
            \sprintf('UPDATE %s SET status = ?, claimed_at = ? WHERE id = ? AND status IN (?, ?)', NewsletterSchema::DELIVERIES),
            [DeliveryStatus::Sending->value, $now->getTimestamp(), $id, DeliveryStatus::Queued->value, DeliveryStatus::Failed->value],
            [ParameterType::STRING, ParameterType::INTEGER, ParameterType::STRING, ParameterType::STRING, ParameterType::STRING],
        );
    }

    #[Override]
    public function interrupt(DateTimeImmutable $claimedBefore, DateTimeImmutable $createdBefore, int $limit): array
    {
        $stopped = 'status = ? AND (claimed_at < ? OR (claimed_at IS NULL AND created_at < ?))';
        $parameters = [DeliveryStatus::Sending->value, $claimedBefore->getTimestamp(), $createdBefore->getTimestamp()];
        $types = [ParameterType::STRING, ParameterType::INTEGER, ParameterType::INTEGER];
        $closed = [];

        foreach ($this->connection->fetchAllAssociative(\sprintf('SELECT %s FROM %s WHERE %s ORDER BY created_at, id LIMIT %d', self::COLUMNS, NewsletterSchema::DELIVERIES, $stopped, max(1, $limit)), $parameters, $types) as $row) {
            $delivery = $this->delivery($row);
            $delivery->interrupted();

            // Asked again in the UPDATE: a worker that was only slow, or another schedule, may have saved it since.
            if (1 === $this->connection->executeStatement(
                \sprintf('UPDATE %s SET status = ?, claimed_at = NULL WHERE id = ? AND %s', NewsletterSchema::DELIVERIES, $stopped),
                [$delivery->status->value, $delivery->id, ...$parameters],
                [ParameterType::STRING, ParameterType::STRING, ...$types],
            )) {
                $closed[] = $delivery;
            }
        }

        return $closed;
    }

    #[Override]
    public function requeueInterrupted(string $runId): int
    {
        return (int) $this->connection->executeStatement(
            \sprintf('UPDATE %s SET status = ? WHERE run_id = ? AND status = ?', NewsletterSchema::DELIVERIES),
            [DeliveryStatus::Queued->value, $runId, DeliveryStatus::Interrupted->value],
        );
    }

    #[Override]
    public function get(string $id): ?Delivery
    {
        $row = $this->connection->fetchAssociative(\sprintf('SELECT %s FROM %s WHERE id = ?', self::COLUMNS, NewsletterSchema::DELIVERIES), [$id]);

        return false === $row ? null : $this->delivery($row);
    }

    #[Override]
    public function ofSubscriber(string $subscriberId): array
    {
        return array_map($this->delivery(...), $this->connection->fetchAllAssociative(\sprintf('SELECT %s FROM %s WHERE subscriber_id = ? ORDER BY created_at, id', self::COLUMNS, NewsletterSchema::DELIVERIES), [$subscriberId]));
    }

    #[Override]
    public function countByStatus(string $campaignId): array
    {
        $counts = [];

        foreach ($this->connection->fetchAllAssociative(\sprintf('SELECT status, COUNT(*) AS total FROM %s WHERE campaign_id = ? GROUP BY status ORDER BY status', NewsletterSchema::DELIVERIES), [$campaignId]) as $row) {
            $counts[DeliveryStatus::from(Sql::string($row['status']))->value] = Sql::integer($row['total']);
        }

        return $counts;
    }

    #[Override]
    public function countOfRun(string $runId): int
    {
        return Sql::integer($this->connection->fetchOne(\sprintf('SELECT COUNT(*) FROM %s WHERE run_id = ?', NewsletterSchema::DELIVERIES), [$runId]));
    }

    #[Override]
    public function pendingOfRun(string $runId, ?string $after, int $limit): array
    {
        $query = $this->connection->createQueryBuilder()
            ->select('id')
            ->from(NewsletterSchema::DELIVERIES)
            ->where('run_id = :run')
            ->andWhere('status IN (:queued, :failed)')
            ->orderBy('id')
            ->setMaxResults($limit)
            ->setParameter('run', $runId)
            ->setParameter('queued', DeliveryStatus::Queued->value)
            ->setParameter('failed', DeliveryStatus::Failed->value);

        if (null !== $after) {
            $query->andWhere('id > :after')->setParameter('after', $after);
        }

        return array_map(Sql::string(...), $query->executeQuery()->fetchFirstColumn());
    }

    #[Override]
    public function skipPendingOfRun(string $runId): int
    {
        return (int) $this->connection->executeStatement(
            \sprintf('UPDATE %s SET status = ? WHERE run_id = ? AND status IN (?, ?)', NewsletterSchema::DELIVERIES),
            [DeliveryStatus::Skipped->value, $runId, DeliveryStatus::Queued->value, DeliveryStatus::Failed->value],
        );
    }

    #[Override]
    public function removeOfSubscriber(string $subscriberId): int
    {
        return (int) $this->connection->delete(NewsletterSchema::DELIVERIES, ['subscriber_id' => $subscriberId]);
    }

    #[Override]
    public function purge(DateTimeImmutable $before, int $limit): int
    {
        // Read first: MySQL refuses a LIMIT in a subquery of IN.
        $ids = $this->connection->fetchFirstColumn(
            \sprintf('SELECT d.id FROM %s d LEFT JOIN %s r ON r.id = d.run_id WHERE d.created_at < ? AND (r.id IS NULL OR r.queued_at IS NOT NULL OR r.status IN (?, ?)) ORDER BY d.created_at LIMIT %d', NewsletterSchema::DELIVERIES, NewsletterSchema::SEND_RUNS, max(1, $limit)),
            [$before->getTimestamp(), SendRunStatus::Completed->value, SendRunStatus::Cancelled->value],
            [ParameterType::INTEGER, ParameterType::STRING, ParameterType::STRING],
        );

        return [] === $ids ? 0 : (int) $this->connection->executeStatement(\sprintf('DELETE FROM %s WHERE id IN (?)', NewsletterSchema::DELIVERIES), [$ids], [ArrayParameterType::STRING]);
    }

    /**
     * @return array<string, int|string|null>
     */
    private function row(Delivery $delivery): array
    {
        return [
            'id' => $delivery->id,
            'subscriber_id' => $delivery->subscriberId,
            'campaign_id' => $delivery->campaignId,
            'template' => $delivery->template,
            'status' => $delivery->status->value,
            'attempts' => $delivery->attempts,
            'created_at' => $delivery->createdAt->getTimestamp(),
            'sent_at' => $delivery->sentAt?->getTimestamp(),
            'run_id' => $delivery->runId,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function delivery(array $row): Delivery
    {
        return Delivery::restore(
            new Delivery(Sql::string($row['id']), Sql::string($row['subscriber_id']), Sql::nullableString($row['campaign_id']), Sql::nullableString($row['template']), Sql::instant($row['created_at']), Sql::nullableString($row['run_id'])),
            DeliveryStatus::from(Sql::string($row['status'])),
            Sql::integer($row['attempts']),
            Sql::nullableInstant($row['sent_at']),
        );
    }
}
