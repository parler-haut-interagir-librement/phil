<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceReturnsBundle\Domain\Contract\CustomerReturns;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnCreditNote;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnOrderLock;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnRequest;
use Symfony\Component\Uid\Uuid;

/**
 * The returns of a customer, found by the numbers of their orders and by the number their returns without a receipt are
 * kept under. The erasure is written by queries, as a number never changes; the returns loaded before it are detached.
 */
final readonly class DoctrineCustomerReturns implements CustomerReturns
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function ofCustomer(string $customer): array
    {
        return $this->entityManager->getRepository(ReturnRequest::class)->findBy(['orderNumber' => $this->numbers($customer)], ['requestedAt' => 'ASC', 'id' => 'ASC']);
    }

    #[Override]
    public function eraseCustomer(string $customer): void
    {
        array_map($this->entityManager->detach(...), $this->ofCustomer($customer));

        $this->entityManager->wrapInTransaction(function () use ($customer): void {
            $this->entityManager->createQuery(\sprintf('UPDATE %s r SET r.note = NULL, r.label = NULL, r.version = r.version + 1 WHERE r.orderNumber IN (:numbers)', ReturnRequest::class))
                ->setParameter('numbers', $this->numbers($customer))
                ->execute();
            $pseudonym = ReturnRequest::RECEIPTLESS.'erased-'.Uuid::v4()->toRfc4122();

            foreach ([ReturnRequest::class, ReturnOrderLock::class, ReturnCreditNote::class] as $class) {
                $this->entityManager->createQuery(\sprintf('UPDATE %s r SET r.orderNumber = :pseudonym WHERE r.orderNumber = :receiptless', $class))
                    ->setParameter('pseudonym', $pseudonym)
                    ->setParameter('receiptless', ReturnRequest::RECEIPTLESS.$customer)
                    ->execute();
            }
        });
    }

    /**
     * @return non-empty-list<string>
     */
    private function numbers(string $customer): array
    {
        /** @var list<string> $numbers */
        $numbers = $this->entityManager->createQuery(\sprintf('SELECT o.number FROM %s o WHERE o.customer = :customer', Order::class))
            ->setParameter('customer', $customer)
            ->getSingleColumnResult();

        return array_merge([ReturnRequest::RECEIPTLESS.$customer], $numbers);
    }
}
