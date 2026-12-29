<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use LogicException;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Exception\ChargeNotConfirmed;
use Phil\CommerceBundle\Domain\Exception\LockLost;
use Phil\CommerceBundle\Domain\Exception\PaymentRefused;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Payment\PaymentState;
use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;
use Phil\Money\Money;
use Throwable;

/**
 * A saved payment method charged without the buyer, in two transactions: the payment is committed before the processor
 * is asked, so that an answer or a commit lost never loses the idempotency key the money left under.
 *
 * - **The same key charges once**: called again after any failure, `charge()` takes up the payment the key named.
 * - **Two processes at once charge once**: the second waits for the lock of the first, then finds its payment.
 *
 * Both methods open their own transactions, and refuse to run inside another: rolled back, it would lose the payment
 * and its key.
 */
final readonly class OffSessionCharges
{
    /** The charges `awaiting()` gives at most, unless told otherwise. */
    private const int MAX_BATCH = 100;

    public function __construct(
        private RetriedTransaction $transaction,
        private Payments $payments,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param string     $key    the application's key of the charge within its order — `instalment-3` —, the same for
     *                           every try; a new one after a decline, to try again
     * @param Money|null $amount part of what is left to pay; all of it by default
     *
     * @return Payment processing, or failed when the processor refused it at once; the state it reached when the key was
     *                 charged before
     *
     * @throws PaymentRefused          when the order is not found or `Payments` refuses the charge: nothing is stored
     * @throws OptimisticLockException when the order changed since the entity manager read it: nothing is stored
     * @throws ChargeNotConfirmed      when the payment is stored and its outcome unknown: take it up again
     * @throws LogicException          inside a transaction already open
     */
    public function charge(string $orderNumber, SavedPaymentMethod $saved, string $key, DateTimeImmutable $at, ?Money $amount = null): Payment
    {
        $this->checkNoTransaction();

        [$payment, $askedBefore] = $this->transaction->run(function () use ($orderNumber, $saved, $key, $at, $amount): array {
            $payment = $this->payments->prepareOffSessionCharge($this->lockedOrder($orderNumber), $saved, $key, $at, $amount);

            return [$payment, !$this->entityManager->getUnitOfWork()->isScheduledForInsert($payment)];
        });

        try {
            return $this->ask($payment->id, $askedBefore);
        } catch (Throwable $throwable) {
            throw new ChargeNotConfirmed($payment->id, $throwable);
        }
    }

    /**
     * Takes up a charge stored whose outcome is unknown: what the processor already holds for it is read first, and it is
     * charged only when there is nothing. A charge whose outcome is known is given back as it is.
     *
     * @throws PaymentRefused when the payment is not found
     * @throws LogicException inside a transaction already open
     */
    public function finish(string $paymentId): Payment
    {
        $this->checkNoTransaction();

        return $this->ask($paymentId, true);
    }

    /**
     * The payments whose outcome is unknown, oldest first, for a scheduled task to hand to `finish()` before it charges
     * anything else.
     *
     * @return list<string> their identifiers
     */
    public function awaiting(int $limit = self::MAX_BATCH): array
    {
        /** @var list<string> */
        return $this->entityManager->createQuery(\sprintf('SELECT p.id FROM %s p WHERE p.state = :state AND p.chargeKey IS NOT NULL ORDER BY p.createdAt ASC, p.id ASC', Payment::class))
            ->setParameter('state', PaymentState::New)
            ->setMaxResults($limit)
            ->getSingleColumnResult();
    }

    private function ask(string $paymentId, bool $askedBefore): Payment
    {
        return $this->transaction->run(function () use ($paymentId, $askedBefore): Payment {
            $payment = $this->lockedPayment($paymentId);

            if ($payment->awaitsCharge()) {
                $order = $this->entityManager->find(Order::class, $payment->orderNumber) ?? throw PaymentRefused::unknownOrder($payment->orderNumber);
                $this->payments->chargeOffSession($payment, $order, $askedBefore);
            }

            return $payment;
        });
    }

    /**
     * The order, locked before its payments are read: they are then those every other process committed.
     */
    private function lockedOrder(string $number): Order
    {
        $stored = $this->lock(Order::class, 'number', $number);
        // The entity manager may still hold an order deleted since.
        $order = null === $stored ? null : $this->entityManager->find(Order::class, $number);

        if (!$order instanceof Order) {
            throw PaymentRefused::unknownOrder($number);
        }

        if ($stored !== $order->version()) {
            throw OptimisticLockException::lockFailedVersionMismatch($order, $order->version(), $stored);
        }

        return $order;
    }

    private function lockedPayment(string $id): Payment
    {
        $stored = $this->lock(Payment::class, 'id', $id);
        $payment = $this->entityManager->find(Payment::class, $id);

        if ($payment instanceof Payment && $stored !== $payment->version()) {
            // Not `refresh()`, which cannot write the read-only columns.
            $this->entityManager->detach($payment);
            $payment = $this->entityManager->find(Payment::class, $id);
        }

        return $payment ?? throw PaymentRefused::unknownCharge($id);
    }

    /**
     * Locks the row for writing until the transaction ends, and gives its version as the store holds it.
     *
     * @param class-string $entity
     */
    private function lock(string $entity, string $field, string $value): ?int
    {
        try {
            /** @var int|null */
            return $this->entityManager->createQuery(\sprintf('SELECT e.version FROM %s e WHERE e.%s = :value', $entity, $field))
                ->setParameter('value', $value)
                ->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->getOneOrNullResult(AbstractQuery::HYDRATE_SINGLE_SCALAR);
        } catch (DeadlockException $deadlockException) {
            throw LockLost::on($value, $deadlockException);
        }
    }

    private function checkNoTransaction(): void
    {
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            throw new LogicException('A charge without the buyer commits its payment before the processor is asked: call OffSessionCharges outside any transaction.');
        }
    }
}
