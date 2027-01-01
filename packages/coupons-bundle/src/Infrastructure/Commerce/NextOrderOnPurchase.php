<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Infrastructure\Commerce;

use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CouponsBundle\Application\Contract\CouponSender;
use Phil\CouponsBundle\Application\NextOrderCoupons;
use Phil\CouponsBundle\Domain\Contract\CouponDeliveries;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Exception\CouponsException;
use Psr\Log\LoggerInterface;

/**
 * Issues the coupon for the next order at each `OrderPurchased` of phil/commerce-bundle, and sends it to the customer
 * when a sender is wired; a guest's coupon is only issued, for the receipt to show. The event comes while the payment
 * is applied: a coupon that cannot be issued or sent is logged, and never fails the payment. The event told again sends
 * nothing more once the coupon was sent.
 */
final readonly class NextOrderOnPurchase
{
    public function __construct(
        private NextOrderCoupons $coupons,
        private ?CouponSender $sender = null,
        private ?LoggerInterface $logger = null,
        private ?CouponDeliveries $deliveries = null,
    ) {
    }

    public function __invoke(OrderPurchased $event): ?Coupon
    {
        try {
            $coupon = $this->coupons->issue($event->orderNumber, $event->customer);

            if ($coupon instanceof Coupon && null !== $event->customer && $this->sender instanceof CouponSender && true !== $this->deliveries?->wasSent($coupon->code)) {
                $this->sender->send($coupon, $event->customer);
                $this->deliveries?->recordSent($coupon->code);
            }

            return $coupon;
        } catch (CouponsException $couponsException) {
            $this->logger?->warning('The coupon for the next order of {order} was not issued or sent: {reason}', ['order' => $event->orderNumber, 'reason' => $couponsException->getMessage()]);

            return null;
        }
    }
}
