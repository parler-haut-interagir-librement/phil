<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Application;

use DateInterval;
use Phil\CouponsBundle\Domain\CodeFormat;
use Phil\CouponsBundle\Domain\Contract\CouponStore;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Terms;
use Psr\Clock\ClockInterface;

/**
 * Issues the coupon for the next order once an order is confirmed: one code, for one use, by the same customer, for a
 * number of days. Asked twice for the same order, it returns the coupon already issued.
 *
 * The application calls it from what listens to its confirmed orders; the coupons do not know the order's shop.
 */
final readonly class NextOrderCoupons
{
    /**
     * @param string|null $offer the offer the coupons give; `null` issues none
     * @param int         $days  how many days a coupon stays open
     */
    public function __construct(
        private CouponStore $store,
        private Batches $batches,
        private ClockInterface $clock,
        private ?string $offer,
        private int $days = 90,
        private CodeFormat $format = new CodeFormat(),
    ) {
        if ($days < 1) {
            throw InvalidCoupon::because(\sprintf('A next-order coupon stays open one day or more; %d does not.', $days));
        }
    }

    /**
     * The coupon for the order's next one; `null` when no offer is configured.
     *
     * @param string      $order    the application's reference of the confirmed order
     * @param string|null $customer the stable identifier of who placed it, the only one who may use the coupon; `null`
     *                              for a guest, whose coupon anyone holding it may use
     */
    public function issue(string $order, ?string $customer): ?Coupon
    {
        if (null === $this->offer) {
            return null;
        }

        $source = 'next-order:'.$order;
        $issued = $this->store->findBySource($source);

        if ($issued instanceof Coupon) {
            return $issued;
        }

        $terms = new Terms(1, $customer, endsAt: $this->clock->now()->add(new DateInterval(\sprintf('P%dD', $this->days))));

        return $this->batches->generate($this->offer, 1, $this->format, $terms, $source)[0];
    }
}
