<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;
use Phil\CommerceStorefrontBundle\Domain\Repository\CheckoutRepository;

/**
 * `CheckoutRepository` on the Doctrine ORM: a checkout is one row of `phil_storefront_checkout`, keyed by its order's
 * number; those due to be forgotten are read on the index of the moment placed.
 */
final readonly class DoctrineCheckoutRepository implements CheckoutRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function find(string $orderNumber): ?Checkout
    {
        return $this->entityManager->find(Checkout::class, $orderNumber);
    }

    #[Override]
    public function add(Checkout $checkout): void
    {
        $this->entityManager->persist($checkout);
    }

    #[Override]
    public function placedBefore(DateTimeImmutable $before, int $limit): array
    {
        /** @var list<Checkout> */
        return $this->entityManager->createQueryBuilder()
            ->select('c')
            ->from(Checkout::class, 'c')
            ->where('c.placedAt < :before', 'c.forgottenAt IS NULL')
            ->setParameter('before', $before)
            ->orderBy('c.placedAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
