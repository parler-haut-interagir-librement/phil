<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Infrastructure\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Override;
use Phil\NewsletterBundle\Application\Inactivity;
use Phil\NewsletterBundle\Domain\Contract\SubscriberRepository;
use Phil\NewsletterBundle\Domain\Enum\MembershipStatus;
use Phil\NewsletterBundle\Domain\Enum\SubscriberStatus;
use Phil\NewsletterBundle\Domain\Model\Membership;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\ValueObject\Site;

/**
 * The subscribers in the table `phil_newsletter_subscriber`, their memberships in `phil_newsletter_membership`.
 */
final readonly class DbalSubscriberRepository implements SubscriberRepository
{
    private const string COLUMNS = 'id, site, email, external_id, status, created_at, confirmed_at, paused_until, soft_bounces, acted_at, stay_asked_at';

    private const string UNCONFIRMED = 'status IN (?, ?) AND changed_at < ? AND (confirmation_sent_at IS NULL OR confirmation_sent_at < ?)';

    private const string ENDED = 'status = ? AND changed_at < ?';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function save(Subscriber $subscriber): void
    {
        Sql::upsert($this->connection, NewsletterSchema::SUBSCRIBERS, [
            'id' => $subscriber->id,
            'site' => $subscriber->site->key,
            'email' => $subscriber->email,
            'email_key' => $subscriber->emailKey(),
            'external_id' => $subscriber->externalId,
            'status' => $subscriber->status->value,
            'created_at' => $subscriber->createdAt->getTimestamp(),
            'confirmed_at' => $subscriber->confirmedAt?->getTimestamp(),
            'paused_until' => $subscriber->pausedUntil?->getTimestamp(),
            'soft_bounces' => $subscriber->softBounces,
        ], ['id']);
    }

    #[Override]
    public function get(string $id): ?Subscriber
    {
        return $this->one('id = ?', [$id]);
    }

    #[Override]
    public function byEmail(Site $site, string $emailKey): ?Subscriber
    {
        return $this->one('site = ? AND email_key = ?', [$site->key, $emailKey]);
    }

    #[Override]
    public function byExternalId(Site $site, string $externalId): ?Subscriber
    {
        return $this->one('site = ? AND '.Sql::same('external_id'), [$site->key, $externalId, $externalId]);
    }

    #[Override]
    public function withExternalId(string $externalId): array
    {
        return array_map($this->subscriber(...), $this->connection->fetchAllAssociative(\sprintf('SELECT %s FROM %s WHERE %s ORDER BY site', self::COLUMNS, NewsletterSchema::SUBSCRIBERS, Sql::same('external_id')), [$externalId, $externalId]));
    }

    #[Override]
    public function linkExternalId(string $id, string $externalId): void
    {
        $this->connection->executeStatement(\sprintf('UPDATE %s SET external_id = ? WHERE id = ? AND external_id IS NULL', NewsletterSchema::SUBSCRIBERS), [$externalId, $id]);
    }

    #[Override]
    public function forgetPendingExternalId(string $externalId): void
    {
        $this->connection->executeStatement(\sprintf('UPDATE %s SET pending_external_id = NULL WHERE %s', NewsletterSchema::MEMBERSHIPS, Sql::same('pending_external_id')), [$externalId, $externalId]);
    }

    #[Override]
    public function remove(string $id): void
    {
        $this->connection->delete(NewsletterSchema::MEMBERSHIPS, ['subscriber_id' => $id]);
        $this->connection->delete(NewsletterSchema::SUBSCRIBERS, ['id' => $id]);
        // After the subscriber, whose row a count in progress holds: it keeps no notice of someone forgotten.
        $this->connection->delete(NewsletterSchema::SOFT_BOUNCES, ['subscriber_id' => $id]);
    }

    #[Override]
    public function messageAccepted(string $id, DateTimeImmutable $now): void
    {
        $this->connection->update(NewsletterSchema::SUBSCRIBERS, ['soft_bounces' => 0], ['id' => $id]);
        $this->connection->executeStatement(
            \sprintf('UPDATE %s SET status = ?, paused_until = NULL WHERE id = ? AND status = ? AND paused_until <= ?', NewsletterSchema::SUBSCRIBERS),
            [SubscriberStatus::Active->value, $id, SubscriberStatus::Paused->value, $now->getTimestamp()],
        );
    }

    #[Override]
    public function saveSuppressed(Subscriber $subscriber): void
    {
        $this->connection->executeStatement(
            \sprintf('UPDATE %s SET status = ? WHERE id = ? AND status <> ?', NewsletterSchema::SUBSCRIBERS),
            [$subscriber->status->value, $subscriber->id, SubscriberStatus::Complained->value],
        );
    }

    #[Override]
    public function countSoftBounce(string $subscriberId, ?string $notice): ?int
    {
        return $this->connection->transactional(static function (Connection $connection) use ($subscriberId, $notice): ?int {
            $counted = ['subscriber_id' => $subscriberId, 'notice_hash' => hash('sha256', (string) $notice)];

            if (null !== $notice && !Sql::insertUnlessPresent($connection, NewsletterSchema::SOFT_BOUNCES, $counted, array_keys($counted))) {
                return null;
            }

            $connection->executeStatement(\sprintf('UPDATE %s SET soft_bounces = soft_bounces + 1 WHERE id = ?', NewsletterSchema::SUBSCRIBERS), [$subscriberId]);
            $count = $connection->fetchOne(\sprintf('SELECT soft_bounces FROM %s WHERE id = ?', NewsletterSchema::SUBSCRIBERS), [$subscriberId]);

            if (false === $count) {
                $connection->delete(NewsletterSchema::SOFT_BOUNCES, $counted);

                return null;
            }

            return Sql::integer($count);
        });
    }

    #[Override]
    public function saveMembership(Membership $membership): void
    {
        Sql::upsert($this->connection, NewsletterSchema::MEMBERSHIPS, [
            'subscriber_id' => $membership->subscriberId,
            'list_id' => $membership->listId,
            'status' => $membership->status->value,
            'changed_at' => $membership->changedAt->getTimestamp(),
            'confirmation_sent_at' => $membership->confirmationSentAt?->getTimestamp(),
            'pending_external_id' => $membership->pendingExternalId,
        ], ['subscriber_id', 'list_id']);
    }

    #[Override]
    public function saveRefused(Membership $membership): void
    {
        $this->connection->update(
            NewsletterSchema::MEMBERSHIPS,
            ['status' => $membership->status->value, 'changed_at' => $membership->changedAt->getTimestamp(), 'pending_external_id' => null],
            ['subscriber_id' => $membership->subscriberId, 'list_id' => $membership->listId, 'status' => MembershipStatus::Pending->value],
        );
    }

    #[Override]
    public function markConfirmationSent(string $subscriberId, string $listId, DateTimeImmutable $sentAt): void
    {
        $this->connection->update(NewsletterSchema::MEMBERSHIPS, ['confirmation_sent_at' => $sentAt->getTimestamp()], ['subscriber_id' => $subscriberId, 'list_id' => $listId]);
    }

    #[Override]
    public function membership(string $subscriberId, string $listId): ?Membership
    {
        $row = $this->connection->fetchAssociative(\sprintf('SELECT subscriber_id, list_id, status, changed_at, confirmation_sent_at, pending_external_id FROM %s WHERE subscriber_id = ? AND list_id = ?', NewsletterSchema::MEMBERSHIPS), [$subscriberId, $listId]);

        return false === $row ? null : $this->membershipOf($row);
    }

    #[Override]
    public function memberships(string $subscriberId): array
    {
        return array_map($this->membershipOf(...), $this->connection->fetchAllAssociative(\sprintf('SELECT subscriber_id, list_id, status, changed_at, confirmation_sent_at, pending_external_id FROM %s WHERE subscriber_id = ? ORDER BY list_id', NewsletterSchema::MEMBERSHIPS), [$subscriberId]));
    }

    #[Override]
    public function recipients(string $listId, DateTimeImmutable $now, ?string $after, int $limit): array
    {
        $query = $this->connection->createQueryBuilder()
            ->select('m.subscriber_id')
            ->from(NewsletterSchema::MEMBERSHIPS, 'm')
            ->innerJoin('m', NewsletterSchema::SUBSCRIBERS, 's', 's.id = m.subscriber_id')
            ->where('m.list_id = :list')
            ->andWhere('m.status = :active')
            ->andWhere('s.status = :active OR (s.status = :paused AND s.paused_until <= :now)')
            ->orderBy('m.subscriber_id')
            ->setMaxResults(max(1, $limit))
            ->setParameter('list', $listId)
            ->setParameter('active', MembershipStatus::Active->value)
            ->setParameter('paused', SubscriberStatus::Paused->value)
            ->setParameter('now', $now->getTimestamp(), ParameterType::INTEGER);

        if (null !== $after) {
            $query->andWhere('m.subscriber_id > :after')->setParameter('after', $after);
        }

        return array_map(Sql::string(...), $query->executeQuery()->fetchFirstColumn());
    }

    #[Override]
    public function unconfirmed(DateTimeImmutable $before, int $limit): array
    {
        return array_map($this->membershipOf(...), $this->connection->fetchAllAssociative(
            \sprintf('SELECT subscriber_id, list_id, status, changed_at, confirmation_sent_at, pending_external_id FROM %s WHERE %s ORDER BY changed_at, subscriber_id, list_id LIMIT %d', NewsletterSchema::MEMBERSHIPS, self::UNCONFIRMED, max(1, $limit)),
            [MembershipStatus::Pending->value, MembershipStatus::Refused->value, $before->getTimestamp(), $before->getTimestamp()],
            [ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER, ParameterType::INTEGER],
        ));
    }

    #[Override]
    public function removeUnconfirmed(Membership $membership, DateTimeImmutable $before): bool
    {
        return 0 < $this->connection->executeStatement(
            \sprintf('DELETE FROM %s WHERE %s AND subscriber_id = ? AND list_id = ?', NewsletterSchema::MEMBERSHIPS, self::UNCONFIRMED),
            [MembershipStatus::Pending->value, MembershipStatus::Refused->value, $before->getTimestamp(), $before->getTimestamp(), $membership->subscriberId, $membership->listId],
            [ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER, ParameterType::INTEGER, ParameterType::STRING, ParameterType::STRING],
        );
    }

    #[Override]
    public function ended(DateTimeImmutable $before, int $limit): array
    {
        return array_map($this->membershipOf(...), $this->connection->fetchAllAssociative(
            \sprintf('SELECT subscriber_id, list_id, status, changed_at, confirmation_sent_at, pending_external_id FROM %s WHERE %s ORDER BY changed_at, subscriber_id, list_id LIMIT %d', NewsletterSchema::MEMBERSHIPS, self::ENDED, max(1, $limit)),
            [MembershipStatus::Unsubscribed->value, $before->getTimestamp()],
            [ParameterType::STRING, ParameterType::INTEGER],
        ));
    }

    #[Override]
    public function removeEnded(Membership $membership, DateTimeImmutable $before): bool
    {
        return 0 < $this->connection->executeStatement(
            \sprintf('DELETE FROM %s WHERE %s AND subscriber_id = ? AND list_id = ?', NewsletterSchema::MEMBERSHIPS, self::ENDED),
            [MembershipStatus::Unsubscribed->value, $before->getTimestamp(), $membership->subscriberId, $membership->listId],
            [ParameterType::STRING, ParameterType::INTEGER, ParameterType::STRING, ParameterType::STRING],
        );
    }

    #[Override]
    public function recordAction(string $id, DateTimeImmutable $at): void
    {
        $this->connection->update(NewsletterSchema::SUBSCRIBERS, ['acted_at' => $at->getTimestamp(), 'stay_asked_at' => null], ['id' => $id]);
    }

    #[Override]
    public function inactive(DateTimeImmutable $before, DateTimeImmutable $now, DateTimeImmutable $queuedBefore, int $limit): array
    {
        $active = 'SELECT 1 FROM '.NewsletterSchema::MEMBERSHIPS.' m WHERE m.subscriber_id = s.id AND m.status = :active';
        $query = $this->connection->createQueryBuilder()
            ->select('s.id')
            ->from(NewsletterSchema::SUBSCRIBERS, 's')
            ->where('s.stay_asked_at IS NULL')
            ->andWhere('s.status = :active OR (s.status = :paused AND s.paused_until <= :now)')
            ->andWhere(\sprintf('s.acted_at < :before OR (s.acted_at IS NULL AND COALESCE(s.confirmed_at, s.created_at) < :before AND NOT EXISTS (%s AND m.changed_at >= :before))', $active))
            ->andWhere(\sprintf('EXISTS (%s)', $active))
            ->andWhere(\sprintf('NOT EXISTS (SELECT 1 FROM %s d WHERE d.subscriber_id = s.id AND d.template = :template AND d.campaign_id IS NULL AND d.created_at >= :queued)', NewsletterSchema::DELIVERIES))
            ->orderBy('s.id')
            ->setMaxResults(max(1, $limit))
            ->setParameter('active', SubscriberStatus::Active->value)
            ->setParameter('paused', SubscriberStatus::Paused->value)
            ->setParameter('now', $now->getTimestamp(), ParameterType::INTEGER)
            ->setParameter('before', $before->getTimestamp(), ParameterType::INTEGER)
            ->setParameter('template', Inactivity::TEMPLATE)
            ->setParameter('queued', $queuedBefore->getTimestamp(), ParameterType::INTEGER);

        return array_map(Sql::string(...), $query->executeQuery()->fetchFirstColumn());
    }

    #[Override]
    public function markAskedToStay(string $id, DateTimeImmutable $at): void
    {
        $this->connection->update(NewsletterSchema::SUBSCRIBERS, ['stay_asked_at' => $at->getTimestamp()], ['id' => $id]);
    }

    #[Override]
    public function unanswered(DateTimeImmutable $before, int $limit): array
    {
        return array_map(Sql::string(...), $this->connection->fetchFirstColumn(
            \sprintf('SELECT id FROM %s WHERE stay_asked_at < ? AND status IN (?, ?) ORDER BY stay_asked_at, id LIMIT %d', NewsletterSchema::SUBSCRIBERS, max(1, $limit)),
            [$before->getTimestamp(), SubscriberStatus::Active->value, SubscriberStatus::Paused->value],
            [ParameterType::INTEGER, ParameterType::STRING, ParameterType::STRING],
        ));
    }

    #[Override]
    public function claimUnanswered(string $id, DateTimeImmutable $before): bool
    {
        return 0 < $this->connection->executeStatement(
            \sprintf('UPDATE %s SET stay_asked_at = NULL WHERE id = ? AND stay_asked_at < ?', NewsletterSchema::SUBSCRIBERS),
            [$id, $before->getTimestamp()],
            [ParameterType::STRING, ParameterType::INTEGER],
        );
    }

    /**
     * @param list<string> $parameters
     */
    private function one(string $where, array $parameters): ?Subscriber
    {
        $row = $this->connection->fetchAssociative(\sprintf('SELECT %s FROM %s WHERE %s', self::COLUMNS, NewsletterSchema::SUBSCRIBERS, $where), $parameters);

        return false === $row ? null : $this->subscriber($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function subscriber(array $row): Subscriber
    {
        return Subscriber::restore(
            Sql::string($row['id']),
            Site::of(Sql::string($row['site'])),
            Sql::string($row['email']),
            Sql::nullableString($row['external_id']),
            SubscriberStatus::from(Sql::string($row['status'])),
            Sql::instant($row['created_at']),
            Sql::nullableInstant($row['confirmed_at']),
            Sql::nullableInstant($row['paused_until']),
            Sql::integer($row['soft_bounces']),
            Sql::nullableInstant($row['acted_at']),
            Sql::nullableInstant($row['stay_asked_at']),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function membershipOf(array $row): Membership
    {
        return new Membership(Sql::string($row['subscriber_id']), Sql::string($row['list_id']), MembershipStatus::from(Sql::string($row['status'])), Sql::instant($row['changed_at']), Sql::nullableInstant($row['confirmation_sent_at']), Sql::nullableString($row['pending_external_id']));
    }
}
