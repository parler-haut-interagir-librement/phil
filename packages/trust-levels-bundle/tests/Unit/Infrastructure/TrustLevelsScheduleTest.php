<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\TrustLevelsBundle\Application\Message\EvaluateAllMembers;
use Phil\TrustLevelsBundle\Infrastructure\Scheduler\TrustLevelsSchedule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\RecurringMessage;

#[CoversClass(TrustLevelsSchedule::class)]
#[CoversClass(EvaluateAllMembers::class)]
final class TrustLevelsScheduleTest extends TestCase
{
    public function testEveryMemberIsEvaluatedEveryPeriodFromTheUtcTime(): void
    {
        $messages = new TrustLevelsSchedule('12 hours', '04:30')->getSchedule()->getRecurringMessages();

        self::assertCount(1, $messages);
        $message = $messages[0];
        self::assertInstanceOf(RecurringMessage::class, $message);
        self::assertSame('every 12 hours', (string) $message->getTrigger());
        self::assertSame(['2027-01-01 04:30:00', '2027-01-01 16:30:00'], $this->runs($message, '2027-01-01 00:00:00'));
        self::assertEquals([new EvaluateAllMembers()], iterator_to_array($message->getMessages($this->context($message)), false));
    }

    public function testTheDefaultIsOnceADayAtThreeInTheMorningUtc(): void
    {
        $message = new TrustLevelsSchedule()->getSchedule()->getRecurringMessages()[0];

        self::assertSame('every 1 day', (string) $message->getTrigger());
        self::assertSame(['2027-01-01 03:00:00', '2027-01-02 03:00:00'], $this->runs($message, '2027-01-01 00:00:00'));
        self::assertSame('phil_trust_levels', TrustLevelsSchedule::NAME);
    }

    /**
     * @return list<string>
     */
    private function runs(RecurringMessage $message, string $from): array
    {
        $utc = new DateTimeZone('UTC');
        $first = $message->getTrigger()->getNextRunDate(new DateTimeImmutable($from, $utc));
        self::assertNotNull($first);
        $second = $message->getTrigger()->getNextRunDate($first);
        self::assertNotNull($second);

        return [$first->setTimezone($utc)->format('Y-m-d H:i:s'), $second->setTimezone($utc)->format('Y-m-d H:i:s')];
    }

    private function context(RecurringMessage $message): MessageContext
    {
        $now = new DateTimeImmutable('2027-01-01 03:00:00 UTC');

        return new MessageContext('phil_trust_levels', $message->getId(), $message->getTrigger(), $now);
    }
}
