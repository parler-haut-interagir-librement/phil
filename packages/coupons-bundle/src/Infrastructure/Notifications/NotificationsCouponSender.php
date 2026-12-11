<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Infrastructure\Notifications;

use Override;
use Phil\CouponsBundle\Application\Contract\CouponSender;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Exception\CouponNotSent;
use Phil\NotificationsBundle\Application\Notifications;
use Phil\NotificationsBundle\Domain\Exception\NotificationsException;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;

/**
 * Sends a coupon as a notification of phil/notifications-bundle, of the type `phil_coupons.code`, on the channels each
 * recipient chose: the notification refers to the coupon by its code, which CouponSubjects writes out when it is shown
 * or sent. The same code is never notified twice to the same person within the window of duplicates.
 */
final readonly class NotificationsCouponSender implements CouponSender
{
    public const string TYPE = 'phil_coupons.code';

    public function __construct(
        private Notifications $notifications,
    ) {
    }

    #[Override]
    public function send(Coupon $coupon, string $recipient): void
    {
        try {
            $this->notifications->send(self::TYPE, $recipient, new SubjectReference(CouponSubjects::SUBJECT, $coupon->code->value), dedupeKey: 'coupon:'.$coupon->code->value);
        } catch (NotificationsException $notificationsException) {
            throw CouponNotSent::because(\sprintf('The code %s could not be sent: %s', $coupon->code->value, $notificationsException->getMessage()), $notificationsException);
        }
    }
}
