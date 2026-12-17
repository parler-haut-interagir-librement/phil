<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;
use Phil\CommerceStorefrontBundle\Domain\Repository\CartRepository;

/**
 * `CartRepository` on the Doctrine ORM: a cart is one row of `phil_storefront_cart`, found by its token's hash; the
 * idle ones are read on the index of the moment last touched.
 */
final readonly class DoctrineCartRepository implements CartRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function find(string $tokenHash): ?Cart
    {
        return $this->entityManager->find(Cart::class, $tokenHash);
    }

    #[Override]
    public function add(Cart $cart): void
    {
        $this->entityManager->persist($cart);
    }

    #[Override]
    public function remove(Cart $cart): void
    {
        $this->entityManager->remove($cart);
    }

    #[Override]
    public function idleSince(DateTimeImmutable $before, int $limit): array
    {
        /** @var list<Cart> */
        return $this->entityManager->createQueryBuilder()
            ->select('c')
            ->from(Cart::class, 'c')
            ->where('c.touchedAt < :before', 'c.checkoutStartedAt IS NULL')
            ->setParameter('before', $before)
            ->orderBy('c.touchedAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
