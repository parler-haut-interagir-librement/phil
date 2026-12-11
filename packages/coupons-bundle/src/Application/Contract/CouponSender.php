<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Application\Contract;

use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Exception\CouponNotSent;

/**
 * Hands a coupon to the person it was drawn for. The bundle sends it through phil/notifications-bundle; an application
 * may send it its own way.
 */
interface CouponSender
{
    /**
     * @param string $recipient the stable identifier of the person, as the application's members are named
     *
     * @throws CouponNotSent when it cannot be sent
     */
    public function send(Coupon $coupon, string $recipient): void;
}
