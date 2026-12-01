<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\CommerceSubscriptionBundle\Application\Message\PurgeDeliveryAddresses;
use Phil\CommerceSubscriptionBundle\Infrastructure\Scheduler\DeliveryAddressSchedule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Trigger\TriggerInterface;

#[CoversClass(DeliveryAddressSchedule::class)]
final class DeliveryAddressScheduleTest extends TestCase
{
    public function testItPurgesOnceADayByDefault(): void
    {
        $provider = new DeliveryAddressSchedule();
        $schedule = $provider->getSchedule();

        self::assertSame($schedule, $provider->getSchedule());
        [$recurring] = $schedule->getRecurringMessages();
        $messages = iterator_to_array($recurring->getMessages(new MessageContext('n', 'id', $recurring->getTrigger(), new DateTimeImmutable('2026-01-01'))), false);
        self::assertEquals([new PurgeDeliveryAddresses()], $messages);
        self::assertSame('every 1 day', (string) $recurring->getTrigger());
        self::assertNull($schedule->getLock());
    }

    public function testItPurgesAtTheConfiguredFrequency(): void
    {
        [$recurring] = new DeliveryAddressSchedule('6 hours')->getSchedule()->getRecurringMessages();

        self::assertInstanceOf(TriggerInterface::class, $recurring->getTrigger());
        self::assertSame('every 6 hours', (string) $recurring->getTrigger());
    }
}
