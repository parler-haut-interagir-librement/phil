<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Infrastructure;

use Phil\CouponsBundle\Domain\Exception\CouponNotSent;
use Phil\CouponsBundle\Infrastructure\Notifications\NotificationsCouponSender;
use Phil\CouponsBundle\Tests\Fixtures\RecordingBus;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use Phil\NotificationsBundle\Application\Handler\SendNotificationHandler;
use Phil\NotificationsBundle\Application\Message\SendNotification;
use Phil\NotificationsBundle\Application\Notifications;
use Phil\NotificationsBundle\Application\NotificationType;
use Phil\NotificationsBundle\Application\NotificationTypes;
use Phil\NotificationsBundle\Domain\Exception\InvalidNotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(NotificationsCouponSender::class)]
final class NotificationsCouponSenderTest extends TestCase
{
    public function testTheCouponIsNotifiedByItsCodeOnce(): void
    {
        $bus = new RecordingBus();

        new NotificationsCouponSender($this->notifications($bus))->send(Shop::coupon(), 'member-1');

        self::assertCount(1, $bus->messages);
        $message = $bus->messages[0];
        self::assertInstanceOf(SendNotification::class, $message);
        self::assertSame('phil_coupons.code', $message->type);
        self::assertSame(['member-1'], $message->recipients);
        self::assertSame('coupon', $message->subjectType);
        self::assertSame('SPRING26', $message->subjectId);
        self::assertSame('coupon:SPRING26', $message->dedupeKey);
        self::assertSame([], $message->data);
        self::assertNull($message->actor);
    }

    public function testARecipientTheNotificationsRefuseIsNotSent(): void
    {
        try {
            new NotificationsCouponSender($this->notifications(new RecordingBus()))->send(Shop::coupon(), 'member 1');
            self::fail('The coupon was sent.');
        } catch (CouponNotSent $couponNotSent) {
            $previous = $couponNotSent->getPrevious();
            self::assertInstanceOf(InvalidNotification::class, $previous);
            self::assertSame('The code SPRING26 could not be sent: '.$previous->getMessage(), $couponNotSent->getMessage());
        }
    }

    private function notifications(RecordingBus $bus): Notifications
    {
        // The handler never runs: the bus keeps the message.
        $handler = new ReflectionClass(SendNotificationHandler::class)->newInstanceWithoutConstructor();

        return new Notifications(new NotificationTypes(new NotificationType(NotificationsCouponSender::TYPE)), $handler, $bus);
    }
}
