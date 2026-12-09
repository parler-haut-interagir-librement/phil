<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\CommerceSubscriptionBundle\Application\Contract\PriceIncreaseRepository;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionState;

/**
 * `PriceIncreaseRepository` on the Doctrine ORM, over `phil_commerce_subscription`.
 */
final readonly class DoctrinePriceIncreaseRepository implements PriceIncreaseRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function renewingAt(string $offerCode): array
    {
        /** @var list<Subscription> */
        return $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(Subscription::class, 's')
            ->where('s.state <> :ended')
            ->andWhere('s.offerCode = :offer OR s.nextOfferCode = :offer')
            ->setParameter('ended', SubscriptionState::Ended)
            ->setParameter('offer', $offerCode)
            ->orderBy('s.createdAt', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function awaitingPriceNotice(?int $limit = null): array
    {
        /** @var list<Subscription> */
        return $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(Subscription::class, 's')
            ->where('s.state <> :ended')
            ->andWhere('s.priceNoticeOwed = true')
            ->setParameter('ended', SubscriptionState::Ended)
            ->orderBy('s.createdAt', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
