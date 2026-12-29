<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Support;

use LogicException;
use Override;
use Phil\CommerceBundle\Application\Port\OffSessionGateway;
use Phil\CommerceBundle\Domain\Exception\ChargeRefused;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;
use Phil\Money\Money;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * A processor for the method `sepa_debit` that charges saved methods and writes the money it takes in a file, one line
 * a debit, which several processes share. It forgets its idempotency keys when a test says so, as processors do.
 */
final class LedgerGateway implements OffSessionGateway
{
    public string $ledger = '';

    /** How the next charge goes: `answered`, `lost` once the money is taken, `unreachable` before, `refused`, or `killed`. */
    public string $next = 'answered';

    public bool $forgetsKeys = false;

    /** Microseconds a charge takes. */
    public int $delay = 0;

    /**
     * @return list<string> the payments debited, one entry a debit
     */
    public function debits(): array
    {
        $debits = is_file($this->ledger) ? file($this->ledger, \FILE_IGNORE_NEW_LINES) : false;

        return false === $debits ? [] : $debits;
    }

    #[Override]
    public function chargeOffSession(Payment $payment, Order $order, SavedPaymentMethod $saved): PaymentStart
    {
        [$outcome, $this->next] = [$this->next, 'answered'];
        usleep($this->delay);

        if ('unreachable' === $outcome) {
            throw new RuntimeException('The processor is unreachable.');
        }

        if ('refused' === $outcome) {
            throw ChargeRefused::because(new RuntimeException('No such customer.'));
        }

        if ($this->forgetsKeys || !\in_array($payment->id, $this->debits(), true)) {
            file_put_contents($this->ledger, $payment->id."\n", \FILE_APPEND | \LOCK_EX);
        }

        if ('killed' === $outcome) {
            // No destructor, no rollback: the connection drops with the process.
            new Process(['kill', '-9', (string) getmypid()])->mustRun();
        }

        return 'lost' === $outcome ? throw new RuntimeException('The answer is lost.') : $this->reference($payment);
    }

    #[Override]
    public function findOffSessionCharge(Payment $payment, SavedPaymentMethod $saved): ?PaymentStart
    {
        return \in_array($payment->id, $this->debits(), true) ? $this->reference($payment) : null;
    }

    #[Override]
    public function supports(string $method): bool
    {
        return 'sepa_debit' === $method;
    }

    #[Override]
    public function start(Payment $payment, Order $order): PaymentStart
    {
        throw new LogicException('This processor only charges saved methods.');
    }

    #[Override]
    public function refund(Payment $payment, Money $amount, string $idempotencyKey): void
    {
        throw new LogicException('This processor refunds nothing.');
    }

    #[Override]
    public function read(string $payload, array $headers): PaymentNotification
    {
        return PaymentNotification::of('evt_'.$payload, 'dd_'.$payload, PaymentEvent::Captured, paymentId: $payload);
    }

    private function reference(Payment $payment): PaymentStart
    {
        return PaymentStart::of('dd_'.$payment->id);
    }
}
