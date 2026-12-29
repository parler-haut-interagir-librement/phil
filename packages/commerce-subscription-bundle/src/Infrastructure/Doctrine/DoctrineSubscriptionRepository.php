<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;
use Phil\CommerceSubscriptionBundle\Domain\Repository\SubscriptionRepository;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionState;

/**
 * `SubscriptionRepository` on the Doctrine ORM: a subscription is one row of `phil_commerce_subscription`. Each read
 * of the sweep is a query of its own on the index `(state, period_end)`: the subscriptions over their period, the
 * pending ones to order, the pending ones to abandon, the unpaid ones to give up.
 */
final readonly class DoctrineSubscriptionRepository implements SubscriptionRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function find(string $id): ?Subscription
    {
        return $this->entityManager->find(Subscription::class, $id);
    }

    #[Override]
    public function forSubscriber(string $subscriber): array
    {
        return $this->forSubscribers([$subscriber]);
    }

    #[Override]
    public function forSubscribers(array $subscribers): array
    {
        // An empty list reads nothing: Doctrine matches no row against an empty `IN`.
        /** @var list<Subscription> $subscriptions */
        $subscriptions = $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(Subscription::class, 's')
            ->where('s.subscriber IN (:subscribers)')
            ->setParameter('subscribers', $subscribers)
            ->orderBy('s.createdAt', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->getQuery()
            ->getResult();

        // `utf8mb4_bin` ignores trailing spaces: `ann ` would be given the subscriptions of `ann`.
        return array_values(array_filter($subscriptions, static fn (Subscription $subscription): bool => \in_array($subscription->subscriber, $subscribers, true)));
    }

    #[Override]
    public function periodOverBy(DateTimeImmutable $at, ?int $limit = null): array
    {
        /** @var list<Subscription> */
        return $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(Subscription::class, 's')
            ->where('s.state IN (:running)')
            ->andWhere('s.periodEnd <= :at')
            ->setParameter('running', [SubscriptionState::Trialing, SubscriptionState::Active, SubscriptionState::PastDue])
            ->setParameter('at', $at)
            ->orderBy('s.periodEnd', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function pendingWithoutOrder(?int $limit = null): array
    {
        /** @var list<Subscription> */
        return $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(Subscription::class, 's')
            ->where('s.state = :pending')
            ->andWhere('s.awaitedOrder IS NULL')
            ->setParameter('pending', SubscriptionState::Pending)
            ->orderBy('s.createdAt', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function pendingCreatedBefore(DateTimeImmutable $before, ?int $limit = null): array
    {
        /** @var list<Subscription> */
        return $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(Subscription::class, 's')
            ->where('s.state = :pending')
            ->andWhere('s.createdAt < :before')
            ->setParameter('pending', SubscriptionState::Pending)
            ->setParameter('before', $before)
            ->orderBy('s.createdAt', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function unpaidSince(DateTimeImmutable $unpaidBefore, DateTimeImmutable $pastDueBefore, ?int $limit = null, ?string $afterId = null): array
    {
        /** @var list<Subscription> */
        return $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(Subscription::class, 's')
            ->where('s.id > :after')
            ->andWhere('s.awaitedOrder IS NOT NULL')
            // Without either moment, the row predates `unpaid_since` or `past_due_since`: its wait is yet to start.
            ->andWhere('(s.state IN (:running) AND (s.unpaidSince IS NULL OR s.unpaidSince <= :unpaidBefore))
                OR (s.state = :pastDue AND (s.pastDueSince IS NULL OR s.pastDueSince <= :pastDueBefore))')
            ->setParameter('after', $afterId ?? '')
            ->setParameter('running', [SubscriptionState::Trialing, SubscriptionState::Active])
            ->setParameter('pastDue', SubscriptionState::PastDue)
            ->setParameter('unpaidBefore', $unpaidBefore, Types::DATETIME_UTC_IMMUTABLE)
            ->setParameter('pastDueBefore', $pastDueBefore, Types::DATETIME_UTC_IMMUTABLE)
            ->orderBy('s.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function add(Subscription $subscription): void
    {
        $this->entityManager->persist($subscription);
    }
}
