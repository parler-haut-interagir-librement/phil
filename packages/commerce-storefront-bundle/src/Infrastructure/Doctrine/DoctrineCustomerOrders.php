<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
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
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $cursor = null === $after ? null : $this->entityManager->find(Order::class, $after);
        // An `OR` between the two tables would read every order: each search uses the index of its own table.
        $numbers = [
            ...$this->numbers($this->latest($limit), 'o.customer', $customer, $cursor),
            ...$this->numbers($this->latest($limit)->innerJoin(Checkout::class, 'c', 'WITH', 'c.orderNumber = o.number'), 'c.claimedBy', $customer, $cursor),
        ];

        if ([] === $numbers) {
            return [];
        }

        // The database puts the two pages in order, by the collation the cursor is compared with.
        /** @var list<Order> */
        return $this->latest($limit)
            ->select('o')
            ->where('o.number IN (:numbers)')
            ->setParameter('numbers', $numbers)
            ->getQuery()
            ->setHint(Query::HINT_READ_ONLY, true)
            ->getResult();
    }

    private function latest(int $limit): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('o.number')
            ->from(Order::class, 'o')
            ->orderBy('o.placedAt', 'DESC')
            ->addOrderBy('o.number', 'DESC')
            ->setMaxResults($limit);
    }

    /**
     * @return list<string>
     */
    private function numbers(QueryBuilder $query, string $field, string $customer, ?Order $cursor): array
    {
        // `utf8mb4_bin` ignores trailing spaces, which the lengths tell apart.
        $query->where(\sprintf('%1$s = :customer AND LENGTH(%1$s) = LENGTH(:customer)', $field))
            ->andWhere('o.state IN (:states)')
            ->setParameter('customer', $customer)
            ->setParameter('states', [OrderState::Placed->value, OrderState::Cancelled->value]);

        if ($cursor?->placedAt() instanceof DateTimeImmutable) {
            $query->andWhere('o.placedAt < :at OR (o.placedAt = :at AND o.number < :after)')
                ->setParameter('at', $cursor->placedAt())
                ->setParameter('after', $cursor->number);
        }

        /** @var list<string> */
        return $query->getQuery()->getSingleColumnResult();
    }
}
