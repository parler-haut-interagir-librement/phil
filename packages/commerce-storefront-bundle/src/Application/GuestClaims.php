<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceStorefrontBundle\Application\Contract\ClaimLinks;
use Phil\CommerceStorefrontBundle\Application\Contract\ClaimLinkSender;
use Phil\CommerceStorefrontBundle\Application\Contract\UnitOfWork;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;
use Phil\CommerceStorefrontBundle\Domain\Repository\CheckoutRepository;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Psr\Clock\ClockInterface;
use SensitiveParameter;

/**
 * Attaching a guest's order to an account afterwards, if the buyer wants it: a one-time link goes to the address the
 * order was placed with — never to one typed at the time —, and the signed-in customer who opens it and confirms gets
 * the order, recorded on its checkout since the core keeps the customer of a cart only. Opening the link changes nothing; confirming it is a form of its own.
 */
final readonly class GuestClaims
{
    public function __construct(
        private ClaimLinks $links,
        private ClaimLinkSender $sender,
        private CheckoutRepository $checkouts,
        private OrderRepository $orders,
        private UnitOfWork $work,
        private ClockInterface $clock,
        private int $validDays = 7,
    ) {
    }

    /**
     * Sends the link for a guest's order; does nothing for an order that has a customer, has no address any more, or
     * was sent a link already.
     *
     * The link is marked as sent once the sender took it: a failure of the sender is thrown, and the next call issues
     * another link and sends it. The email therefore leaves at least once: a commit that fails after it sends a second
     * one, and both links open.
     *
     * @return bool whether a link was sent
     */
    public function send(string $orderNumber, ?string $locale = null): bool
    {
        $order = $this->orders->find($orderNumber);
        $checkout = $this->checkouts->find($orderNumber);
        $email = $checkout?->email();

        if (!$order instanceof Order || OrderState::Placed !== $order->state() || null !== $order->customer() || null !== $checkout?->claimedBy() || $checkout?->claimSentAt() instanceof DateTimeImmutable || !$email instanceof EmailAddress) {
            return false;
        }

        $link = $this->linkFor($checkout);

        if (!$link instanceof ClaimLink) {
            return false;
        }

        $this->sender->send($email, $link->url, $orderNumber, $locale);
        $checkout->claimLinkSent($this->clock->now());
        $this->work->commit();

        return true;
    }

    /**
     * The order a link names, for its page; reading it uses nothing.
     */
    public function orderOf(#[SensitiveParameter] string $token): ?string
    {
        $number = $this->links->orderOf($token);
        $order = null === $number ? null : $this->orders->find($number);
        $checkout = null === $number ? null : $this->checkouts->find($number);

        return $order instanceof Order && null === $order->customer() && $checkout instanceof Checkout && null === $checkout->claimedBy() ? $number : null;
    }

    /**
     * Gives the order to the customer, then uses the link: were the link used first, a failure of the commit would
     * leave the order without its customer and no link to try again. The same customer may confirm twice, which ends
     * a claim that was interrupted.
     *
     * @return string|null the order's number, or `null` when the link opens nothing or the order has another customer
     */
    public function claim(#[SensitiveParameter] string $token, string $customer): ?string
    {
        $number = $this->links->orderOf($token);
        $order = null === $number ? null : $this->orders->find($number);
        $checkout = null === $number ? null : $this->checkouts->find($number);

        if (!$order instanceof Order || null !== $order->customer() || !$checkout instanceof Checkout || !\in_array($checkout->claimedBy(), [null, $customer], true)) {
            return null;
        }

        if (null === $checkout->claimedBy()) {
            $checkout->claim($customer, $this->clock->now());
            $this->work->commit();
        }

        $this->links->consume($token, $customer);

        return $number;
    }

    /**
     * The first link of the order, its identifier committed before anything is sent, or another one when the first was
     * issued and never sent.
     */
    private function linkFor(Checkout $checkout): ?ClaimLink
    {
        $id = $checkout->claimLink();

        if (null !== $id) {
            return $this->links->reissue($id);
        }

        $link = $this->links->issue($checkout->orderNumber, $this->clock->now()->modify(\sprintf('+%d days', $this->validDays)));

        if ($link instanceof ClaimLink) {
            $checkout->keepClaimLink($link->id);
            $this->work->commit();
        }

        return $link;
    }
}
