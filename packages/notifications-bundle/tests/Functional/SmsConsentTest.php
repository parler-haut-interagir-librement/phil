<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Functional;

use DateTimeImmutable;
use Override;
use Phil\NotificationsBundle\Application\NotificationDispatcher;
use Phil\NotificationsBundle\Application\Notifications;
use Phil\NotificationsBundle\Domain\Contract\NotificationRepository;
use Phil\NotificationsBundle\Infrastructure\Sms\SmsChannelConsent;
use Phil\NotificationsBundle\Tests\Functional\Sms\SentTexts;
use Phil\NotificationsBundle\Tests\Functional\Sms\SmsKernel;
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Application\SmsReceiver;
use Phil\SmsBundle\Domain\InboundSms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A member answers ARRÊT to a text of the site: no notification is texted to them again until they answer START.
 */
#[CoversClass(NotificationDispatcher::class)]
#[CoversClass(SmsChannelConsent::class)]
final class SmsConsentTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return SmsKernel::class;
    }

    #[TestWith(['seat.freed'])]
    #[TestWith(['seat.lost'])]
    public function testAMemberWhoAnsweredStopIsNotTextedUntilTheyAnswerStart(string $type): void
    {
        $container = self::getContainer();
        $notifications = $container->get(Notifications::class);
        self::assertInstanceOf(Notifications::class, $notifications);
        $receiver = $container->get(SmsReceiver::class);
        self::assertInstanceOf(SmsReceiver::class, $receiver);
        $texts = $container->get(SentTexts::class);
        self::assertInstanceOf(SentTexts::class, $texts);
        $centre = $container->get(NotificationRepository::class);
        self::assertInstanceOf(NotificationRepository::class, $centre);
        $phone = PhoneNumber::parse('+15145550142');

        $notifications->send($type, '42');
        $counts = [\count($texts->sent())];

        $receiver->receive(new InboundSms($phone, 'Arrêt', new DateTimeImmutable('2026-12-28 10:00:00'), id: 'SM1'));
        self::assertSame(['+15145550142', 'You will receive no more texts.'], $texts->sent()[1] ?? null);

        $notifications->send($type, '42');
        $counts[] = \count($texts->sent());
        self::assertSame(2, $centre->unreadCount('42'), 'The centre still keeps the notification.');

        $notifications->send($type, '43');
        $counts[] = \count($texts->sent());

        $receiver->receive(new InboundSms($phone, 'START', new DateTimeImmutable('2026-12-28 10:01:00'), id: 'SM2'));
        $notifications->send($type, '42');
        $counts[] = \count($texts->sent());

        self::assertSame([1, 2, 3, 4], $counts, 'The answer to ARRÊT is the only text it gets, another member is still texted, and START opens the channel again.');
    }
}
