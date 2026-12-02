<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\GroupsBundle\Domain\Exception\InvalidGroup;
use Phil\GroupsBundle\Domain\Model\Meeting;
use Phil\GroupsBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(Meeting::class)]
final class MeetingTest extends TestCase
{
    use AssertsThrown;

    private const string GROUP = '01JKGRP0000000000000000000';

    private const string MEETING = '01JKMEET000000000000000000';

    private static function start(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-08 19:00:00', new DateTimeZone('America/Toronto'));
    }

    public function testAMeetingKeepsItsWallClock(): void
    {
        $meeting = new Meeting(self::MEETING, self::GROUP, ' Weekly game ', self::start(), ' RRULE:FREQ=WEEKLY;BYDAY=TU ', 150, ' Library ', 'ana');

        self::assertSame([self::MEETING, self::GROUP, 'Weekly game', 'RRULE:FREQ=WEEKLY;BYDAY=TU', 150, 'Library', 'ana'], [$meeting->id(), $meeting->groupId(), $meeting->title(), $meeting->rule(), $meeting->duration(), $meeting->location(), $meeting->createdBy()]);
        self::assertTrue($meeting->recurs());
        self::assertSame('2026-12-08T19:00:00-05:00 America/Toronto', $meeting->start()->format('Y-m-d\TH:i:sP e'));

        $recurrence = $meeting->recurrence();
        self::assertNotNull($recurrence);
        $starts = array_map(static fn (DateTimeImmutable $start): string => $start->format('Y-m-d H:i T'), $recurrence->between(self::start(), self::start()->modify('+15 weeks'), 100));
        self::assertContains('2027-03-16 19:00 EDT', $starts);
        self::assertSame('2026-12-08 19:00 EST', $starts[0]);
    }

    public function testAMeetingHeldOnce(): void
    {
        $meeting = new Meeting(self::MEETING, self::GROUP, 'Launch', self::start(), null, 1, null, 'ana');

        self::assertFalse($meeting->recurs());
        self::assertNull($meeting->recurrence());
        self::assertNull($meeting->rule());
        self::assertNull($meeting->location());
        self::assertSame(1, $meeting->duration());
    }

    public function testRescheduling(): void
    {
        $meeting = new Meeting(self::MEETING, self::GROUP, 'Launch', self::start(), null, 60, null, 'ana');
        $meeting->reschedule('Monthly', new DateTimeImmutable('2027-01-05 18:30:00', new DateTimeZone('Europe/Paris')), 'FREQ=MONTHLY', Meeting::MAX_DURATION, 'Hall');

        self::assertSame(['Monthly', '2027-01-05 18:30 Europe/Paris', 'FREQ=MONTHLY', 1440, 'Hall'], [$meeting->title(), $meeting->start()->format('Y-m-d H:i e'), $meeting->rule(), $meeting->duration(), $meeting->location()]);
    }

    public function testUtcIsANamedZone(): void
    {
        $meeting = new Meeting(self::MEETING, self::GROUP, 'Launch', new DateTimeImmutable('2026-12-08 19:00:00', new DateTimeZone('UTC')), null, 60, null, 'ana');

        self::assertSame('UTC', $meeting->start()->getTimezone()->getName());
    }

    /**
     * @return iterable<string, array{DateTimeImmutable, ?string, int, string}>
     */
    public static function badMeetings(): iterable
    {
        $start = self::start();

        yield 'no minute' => [$start, null, 0, 'A meeting lasts 1 to 1440 minutes.'];
        yield 'more than a day' => [$start, null, 1441, 'A meeting lasts 1 to 1440 minutes.'];
        yield 'an offset' => [new DateTimeImmutable('2026-12-08 19:00:00-05:00'), null, 60, 'A meeting starts in a named time zone'];
        yield 'an abbreviation' => [new DateTimeImmutable('2026-12-08 19:00:00 EST'), null, 60, 'A meeting starts in a named time zone'];
        yield 'an empty rule' => [$start, '  ', 60, 'A recurrence rule is 1 to 500 bytes.'];
        yield 'a long rule' => [$start, 'FREQ=WEEKLY;'.str_repeat('X', 489), 60, 'A recurrence rule is 1 to 500 bytes.'];
        yield 'an unreadable rule' => [$start, 'FREQ=SOMETIMES', 60, 'FREQ'];
    }

    #[DataProvider('badMeetings')]
    public function testABadMeetingIsRefused(DateTimeImmutable $start, ?string $rule, int $duration, string $message): void
    {
        self::assertThrown(InvalidGroup::class, $message, static fn (): Meeting => new Meeting(self::MEETING, self::GROUP, 'Game', $start, $rule, $duration, null, 'ana'));
    }

    public function testARuleOfFiveHundredBytesIsParsed(): void
    {
        try {
            new Meeting(self::MEETING, self::GROUP, 'Game', self::start(), 'FREQ=WEEKLY;'.str_repeat('X', 488), 60, null, 'ana');
            self::fail('The rule is unreadable.');
        } catch (InvalidGroup $invalidGroup) {
            self::assertStringNotContainsString('500 bytes', $invalidGroup->getMessage());
        }
    }

    public function testABadLocationIsRefused(): void
    {
        self::assertThrown(InvalidGroup::class, 'A meeting location is 1 to 200 characters', static fn (): Meeting => new Meeting(self::MEETING, self::GROUP, 'Game', self::start(), null, 60, '', 'ana'));
    }

    public function testAnUnreadableStoredStartIsReported(): void
    {
        $meeting = new Meeting(self::MEETING, self::GROUP, 'Game', self::start(), null, 60, null, 'ana');
        new ReflectionProperty(Meeting::class, 'timezone')->setValue($meeting, 'Nowhere/Land');

        self::assertThrown(InvalidGroup::class, 'The meeting "01JKMEET000000000000000000" keeps an unreadable start.', static fn (): DateTimeImmutable => $meeting->start());
    }
}
