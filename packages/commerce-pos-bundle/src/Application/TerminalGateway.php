<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Application;

use Override;
use Phil\CommerceBundle\Application\Port\PaymentGateway;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommercePosBundle\Application\Contract\PaymentTerminal;
use Phil\CommercePosBundle\Domain\Exception\PosRefused;
use Phil\CommercePosBundle\Domain\Exception\UnknownTerminalStatus;
use Phil\CommercePosBundle\Domain\Model\Terminal;
use Phil\CommercePosBundle\Domain\Model\TerminalPayment;
use Phil\CommercePosBundle\Domain\Repository\RegisterRepository;
use Phil\CommercePosBundle\Domain\Repository\RegisterSaleRepository;
use Phil\Money\Money;

/**
 * The core's gateway for the payments taken on connected terminals, under one method — `card_present` by default.
 * A payment's reference is its own id, which the adapter hands to the processor and reads back from its
 * notifications; `TerminalPayments` presents it on the device once the core created it.
 *
 * A signature only proves which processor speaks: a notification is read for a payment presented on a terminal of the
 * adapter that verified it, and for no other.
 */
final readonly class TerminalGateway implements PaymentGateway
{
    /** The type a notification is ignored under when its payment was never presented on a terminal. */
    public const string NOT_PRESENTED = 'phil.payment_not_presented';

    public function __construct(
        private TerminalAdapters $adapters,
        private RegisterRepository $registers,
        private RegisterSaleRepository $sales,
        private string $method = 'card_present',
    ) {
    }

    public function method(): string
    {
        return $this->method;
    }

    #[Override]
    public function supports(string $method): bool
    {
        return $this->method === $method;
    }

    #[Override]
    public function start(Payment $payment, Order $order): PaymentStart
    {
        return PaymentStart::of($payment->id);
    }

    #[Override]
    public function refund(Payment $payment, Money $amount, string $idempotencyKey): void
    {
        $presented = $this->sales->findTerminalPayment($payment->id);

        if (!$presented instanceof TerminalPayment) {
            throw PosRefused::notPresented($payment->id);
        }

        $terminal = $this->registers->findTerminal($presented->terminal) ?? throw PosRefused::unknownTerminal($presented->terminal);
        $this->adapters->named($terminal->adapter)->refund($presented->processorReference, $amount, $idempotencyKey);
    }

    /**
     * @throws InvalidNotification   when no adapter recognises the notification, when its signature does not verify, or
     *                               when its payment is another adapter's
     * @throws UnknownTerminalStatus when the adapter of its payment does not know the status
     */
    #[Override]
    public function read(string $payload, array $headers): PaymentNotification
    {
        $adapter = $this->adapters->recognising($headers);

        try {
            $notification = $adapter->read($payload, $headers);
        } catch (UnknownTerminalStatus $unknownTerminalStatus) {
            $this->isPresentedBy($adapter, $unknownTerminalStatus->payment);

            throw $unknownTerminalStatus;
        }

        if (null === $notification->externalReference || $this->isPresentedBy($adapter, $notification->externalReference)) {
            return $notification;
        }

        return PaymentNotification::ignored($notification->id, self::NOT_PRESENTED);
    }

    /**
     * @return bool whether the payment was presented on a terminal at all
     *
     * @throws InvalidNotification when it was, on a terminal of another adapter or on one that is gone
     */
    private function isPresentedBy(PaymentTerminal $adapter, string $payment): bool
    {
        $presented = $this->sales->findTerminalPayment($payment);

        if (!$presented instanceof TerminalPayment) {
            return false;
        }

        $terminal = $this->registers->findTerminal($presented->terminal);

        if (!$terminal instanceof Terminal || !$this->adapters->isNamed($terminal->adapter, $adapter)) {
            throw InvalidNotification::because('The payment was not presented on a terminal of the processor that sent the notification.');
        }

        return true;
    }
}
