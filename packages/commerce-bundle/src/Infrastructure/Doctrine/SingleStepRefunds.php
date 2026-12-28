<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Phil\CommerceBundle\Application\Refunds;
use Phil\CommerceBundle\Domain\Exception\LockLost;
use Phil\CommerceBundle\Domain\Exception\PaymentRefused;
use Phil\CommerceBundle\Domain\Exception\RefundNotExecuted;
use Phil\CommerceBundle\Domain\Model\Refund;
use Phil\CommerceBundle\Domain\Refund\RefundState;
use Phil\CommerceBundle\Domain\Repository\PaymentRepository;
use Phil\Money\Money;
use Throwable;

/**
 * A refund granted and executed by one person, in two transactions: the refund is committed before the processor is
 * asked, so that a commit that fails after the money left never loses the idempotency key it left under.
 *
 * Both methods open their own transactions, and refuse to run inside another: rolled back, it would lose the refund
 * and its key.
 */
final readonly class SingleStepRefunds
{
    public function __construct(
        private RetriedTransaction $transaction,
        private Refunds $refunds,
        private PaymentRepository $payments,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws PaymentRefused    when the payment is not found or `Refunds::grant()` refuses: nothing is stored
     * @throws RefundNotExecuted when the refund is stored and its execution failed: `finish()` takes it up again
     * @throws LogicException    inside a transaction already open
     */
    public function refund(string $paymentId, Money $amount, string $reason, string $by, DateTimeImmutable $at): Refund
    {
        $this->checkNoTransaction();

        $refund = $this->transaction->run(fn (): Refund => $this->refunds->grant(
            $this->payments->find($paymentId) ?? throw PaymentRefused::unknownPayment($paymentId),
            $amount,
            $reason,
            $by,
            $at,
        ));

        try {
            return $this->finish($refund->id, $by, $at);
        } catch (Throwable $throwable) {
            throw new RefundNotExecuted($refund->id, $throwable);
        }
    }

    /**
     * Executes a refund granted and committed, under its own key; one already executed is given back as it is.
     *
     * @throws PaymentRefused when the refund is not found or was withdrawn, or its payment no longer covers it
     * @throws LogicException inside a transaction already open
     */
    public function finish(string $refundId, string $by, DateTimeImmutable $at): Refund
    {
        $this->checkNoTransaction();

        return $this->transaction->run(function () use ($refundId, $by, $at): Refund {
            $refund = $this->locked($refundId);

            if (RefundState::Executed !== $refund->state()) {
                $this->refunds->execute($refund, $by, $at);
            }

            return $refund;
        });
    }

    /**
     * The refund as the store holds it, locked: a second `finish()` at once waits, then finds it executed.
     */
    private function locked(string $refundId): Refund
    {
        try {
            /** @var int|null $stored */
            $stored = $this->entityManager->createQuery(\sprintf('SELECT r.version FROM %s r WHERE r.id = :refund', Refund::class))
                ->setParameter('refund', $refundId)
                ->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->getOneOrNullResult(AbstractQuery::HYDRATE_SINGLE_SCALAR);
        } catch (DeadlockException $deadlockException) {
            throw LockLost::on(\sprintf('the refund %s', $refundId), $deadlockException);
        }

        $refund = $this->entityManager->find(Refund::class, $refundId);

        if ($refund instanceof Refund && $stored !== $this->entityManager->getClassMetadata(Refund::class)->getFieldValue($refund, 'version')) {
            // Not `refresh()`, which cannot write the read-only moment the refund was granted at.
            $this->entityManager->detach($refund);
            $refund = $this->entityManager->find(Refund::class, $refundId);
        }

        return $refund ?? throw PaymentRefused::unknownRefund($refundId);
    }

    private function checkNoTransaction(): void
    {
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            throw new LogicException('A refund in one step commits the refund before the processor is asked: call SingleStepRefunds outside any transaction.');
        }
    }
}
