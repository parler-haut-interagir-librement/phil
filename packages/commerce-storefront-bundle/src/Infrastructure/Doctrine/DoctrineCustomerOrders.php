<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerOrders;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;

/**
 * `CustomerOrders` on the Doctrine ORM: the orders whose customer is the one asked, or whose checkout that customer
 * claimed, placed or cancelled, the most recently placed first, a page starting after the order the cursor names.
 */
final readonly class DoctrineCustomerOrders implements CustomerOrders
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function ordersOf(string $customer, ?string $after, int $limit): array
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('o')
            ->from(Order::class, 'o')
            ->leftJoin(Checkout::class, 'c', 'WITH', 'c.orderNumber = o.number')
            // `utf8mb4_bin` ignores trailing spaces, which the lengths tell apart.
            ->where('(o.customer = :customer AND LENGTH(o.customer) = LENGTH(:customer)) OR (c.claimedBy = :customer AND LENGTH(c.claimedBy) = LENGTH(:customer))')
            ->andWhere('o.state IN (:states)')
            ->setParameter('customer', $customer)
            ->setParameter('states', [OrderState::Placed->value, OrderState::Cancelled->value])
            ->orderBy('o.placedAt', 'DESC')
            ->addOrderBy('o.number', 'DESC')
            ->setMaxResults(max(1, min(self::MAX_LIMIT, $limit)));

        $cursor = null === $after ? null : $this->entityManager->find(Order::class, $after);

        if ($cursor instanceof Order && $cursor->placedAt() instanceof DateTimeImmutable) {
            $query->andWhere('o.placedAt < :at OR (o.placedAt = :at AND o.number < :after)')
                ->setParameter('at', $cursor->placedAt())
                ->setParameter('after', $cursor->number);
        }

        /** @var list<Order> */
        return $query->getQuery()->setHint(Query::HINT_READ_ONLY, true)->getResult();
    }
}
