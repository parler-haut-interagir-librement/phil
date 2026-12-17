<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Phil\CommerceBundle\Application\PaymentLinks;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommerceStorefrontBundle\Application\Contract\UnitOfWork;
use Phil\CommerceStorefrontBundle\Domain\Exception\StorefrontRefused;
use Phil\DddBundle\Domain\Exception\DomainError;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * Paying again an order whose payment failed or was given up, through the core's payment links.
 *
 * - **The link opens the placed order, as it was placed**: its lines and prices stay reserved while the link lasts,
 *   for `phil_commerce.payment_links`' hours, and no longer than the order stays unpaid before it expires.
 * - **One link of the storefront at a time**: a new link revokes the order's links still open, so that asking again
 *   and again leaves a single token that works.
 * - **The link tells nothing more** whether it is unknown, expired, revoked, or its order paid: the core refuses alike.
 * - **The amount is the server's**: a payment started from the link is what the order still lacks.
 */
final readonly class PaymentRetries
{
    public function __construct(
        private PaymentLinks $links,
        private Payments $payments,
        private CheckoutFlow $flow,
        private UnitOfWork $work,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Whether the order is placed and owes something no payment under way covers.
     */
    public function owes(Order $order): bool
    {
        return OrderState::Placed === $order->state() && $this->payments->summary($order)->payable()->isPositive();
    }

    /**
     * Creates the link that pays the order again and returns its token, shown once.
     *
     * @throws StorefrontRefused when the order owes nothing
     */
    public function link(Order $order): string
    {
        if (!$this->owes($order)) {
            throw StorefrontRefused::because('Only a placed order that owes something is paid again.');
        }

        $now = $this->clock->now();
        $this->links->revokeAll($order, $now);
        [, $token] = $this->links->create($order, $now);
        $this->work->commit();

        return $token;
    }

    /**
     * The order the token opens now, or `null`, whatever the reason.
     */
    public function open(string $token): ?Order
    {
        return $this->links->open($token, $this->clock->now());
    }

    /**
     * Starts a payment of what the order the token opens still lacks.
     *
     * @throws StorefrontRefused when the token opens nothing, the store does not take the method, or the core refuses
     *                           the payment
     */
    public function pay(string $token, string $paymentMethod): PaymentStart
    {
        $order = $this->open($token);

        if (!$order instanceof Order) {
            throw StorefrontRefused::because('The link opens nothing.');
        }

        if (!\in_array($paymentMethod, $this->flow->paymentMethods(), true)) {
            throw StorefrontRefused::because('The store does not take that payment method.');
        }

        try {
            [, $start] = $this->payments->start($order, $paymentMethod, $this->clock->now());
        } catch (DomainError|RuntimeException) {
            // A processor out of reach throws a runtime exception: the buyer may try again, as after a refusal.
            throw StorefrontRefused::because('The payment could not start.');
        }

        $this->work->commit();

        return $start;
    }
}
