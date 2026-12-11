<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Infrastructure\Commerce;

use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CouponsBundle\Application\Contract\CouponSender;
use Phil\CouponsBundle\Application\NextOrderCoupons;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Exception\CouponsException;
use Psr\Log\LoggerInterface;

/**
 * Issues the coupon for the next order at each `OrderPurchased` of phil/commerce-bundle, and sends it to the customer
 * when a sender is wired; a guest's coupon is only issued, for the receipt to show. The event comes while the payment
 * is applied: a coupon that cannot be issued or sent is logged, and never fails the payment.
 */
final readonly class NextOrderOnPurchase
{
    public function __construct(
        private NextOrderCoupons $coupons,
        private ?CouponSender $sender = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(OrderPurchased $event): ?Coupon
    {
        try {
            $coupon = $this->coupons->issue($event->orderNumber, $event->customer);

            if ($coupon instanceof Coupon && null !== $event->customer) {
                $this->sender?->send($coupon, $event->customer);
            }

            return $coupon;
        } catch (CouponsException $couponsException) {
            $this->logger?->warning('The coupon for the next order of {order} was not issued or sent: {reason}', ['order' => $event->orderNumber, 'reason' => $couponsException->getMessage()]);

            return null;
        }
    }
}
