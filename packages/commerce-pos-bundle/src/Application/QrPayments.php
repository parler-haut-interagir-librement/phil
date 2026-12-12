<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommercePosBundle\Domain\Exception\PosRefused;
use Phil\CommercePosBundle\Domain\Model\CashSession;
use Phil\CommercePosBundle\Domain\Model\SessionPayment;
use Phil\CommercePosBundle\Domain\Repository\RegisterSaleRepository;
use Phil\Money\Money;

/**
 * Payment by QR code: the customer pays a sale of the register on their phone, through an online gateway of the
 * core — at a convention, when the terminal has no network. The register starts the payment and shows its page as a
 * QR code; the processor's notification settles it, through the core's webhook, and the session counts it once
 * captured. The till polls, or listens, for the outcome.
 */
final readonly class QrPayments
{
    /**
     * @param list<string> $methods the core's online methods the register may show as a QR code
     */
    public function __construct(
        private Payments $payments,
        private RegisterSaleRepository $sales,
        private array $methods,
    ) {
    }

    /**
     * Starts a payment of part or all of what is left to pay, for the customer to scan; a gateway that gives no page
     * to open sees its payment given up at once.
     *
     * @param Money|null $amount part of what is left to pay; all of it by default
     */
    public function present(Order $order, CashSession $session, string $method, DateTimeImmutable $at, ?Money $amount = null): QrPayment
    {
        if (!$session->isOpen()) {
            throw PosRefused::sessionClosed($session->id);
        }

        if (!\in_array($method, $this->methods, true)) {
            throw PosRefused::notAQrMethod($method);
        }

        [$payment, $start] = $this->payments->start($order, $method, $at, $amount);

        if (null === $start->redirectUrl) {
            $this->payments->abandon($payment);

            throw PosRefused::noPaymentPage($method);
        }

        return new QrPayment($payment, $start->redirectUrl);
    }

    /**
     * Counts a captured QR payment in the session, once: asked again, it counts nothing more.
     *
     * @return bool whether the payment is counted, now or before; false while its processor has not captured it
     */
    public function settle(Payment $payment, CashSession $session, DateTimeImmutable $at): bool
    {
        if (!\in_array($payment->method, $this->methods, true)) {
            throw PosRefused::notAQrMethod($payment->method);
        }

        if ($this->sales->findPayment($payment->id) instanceof SessionPayment) {
            return true;
        }

        if (!$payment->wasCaptured()) {
            return false;
        }

        if (!$session->isOpen()) {
            throw PosRefused::sessionClosed($session->id);
        }

        $this->sales->addPayment(SessionPayment::of($payment->id, $session, $payment->orderNumber, $payment->method, $payment->amount, $payment->externalReference(), $at));

        return true;
    }
}
