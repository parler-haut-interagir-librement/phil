<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Infrastructure;

use Phil\CalendarBundle\Domain\Repository\AttendanceRepository;
use Phil\CalendarBundle\Domain\ValueObject\Member;
use Phil\GalleryBundle\Infrastructure\Calendar\CalendarEventParticipants;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CalendarEventParticipants::class)]
final class CalendarEventParticipantsTest extends TestCase
{
    public function testTheAttendeesOfAnEvent(): void
    {
        $participants = new CalendarEventParticipants($this->attendances(['member:ana' => ['event-1' => [''], 'event-2' => ['2026-07-01T10:00:00Z']]]));

        self::assertTrue($participants->participates('event-1', 'ana'));
        self::assertTrue($participants->participates('event-2', 'ana'));
        self::assertFalse($participants->participates('event-3', 'ana'));
        self::assertFalse($participants->participates('event-1', 'bob'));
    }

    public function testTheKindOfTheMembers(): void
    {
        $participants = new CalendarEventParticipants($this->attendances(['user:ana' => ['event-1' => ['']]]), 'user');

        self::assertTrue($participants->participates('event-1', 'ana'));
    }

    public function testAMemberTheCalendarCannotName(): void
    {
        self::assertFalse(new CalendarEventParticipants($this->attendances([]))->participates('event-1', str_repeat('a', 65)));
    }

    /**
     * @param array<string, array<string, list<string>>> $attended by member
     */
    private function attendances(array $attended): AttendanceRepository
    {
        $attendances = self::createStub(AttendanceRepository::class);
        $attendances->method('attendedBy')->willReturnCallback(static fn (Member $member): array => $attended[$member->toString()] ?? []);

        return $attendances;
    }
}
