<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\MentoringBundle\Domain\Exception\InvalidMentoring;
use Phil\MentoringBundle\Domain\Model\Meeting;
use Phil\MentoringBundle\Domain\Model\Mentorship;
use Phil\MentoringBundle\Domain\Model\Note;
use Phil\MentoringBundle\Domain\Model\Program;
use Phil\MentoringBundle\Domain\Status\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(Meeting::class)]
#[CoversClass(Note::class)]
final class MeetingAndNoteTest extends TestCase
{
    private function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment.' UTC');
    }

    private function mentorship(): Mentorship
    {
        return Mentorship::propose(Program::create('Program', $this->at('2026-11-01 08:00')), 'ada', 'grace', $this->at('2026-11-01 12:00'));
    }

    public function testAMeetingHeld(): void
    {
        $mentorship = $this->mentorship();
        $meeting = Meeting::held($mentorship, $this->at('2026-11-10 09:00'), $this->at('2026-11-10 10:00'), $this->at('2026-11-10 10:00'));

        self::assertTrue(Uuid::isValid($meeting->id));
        self::assertSame($mentorship, $meeting->mentorship());
        self::assertEquals($this->at('2026-11-10 09:00'), $meeting->startsAt());
        self::assertEquals($this->at('2026-11-10 10:00'), $meeting->endsAt());

        $day = Meeting::held($mentorship, $this->at('2026-11-10 09:00'), $this->at('2026-11-11 09:00'), $this->at('2026-11-12 00:00'));
        self::assertEquals($this->at('2026-11-11 09:00'), $day->endsAt());
    }

    public function testAMeetingOutOfBounds(): void
    {
        $refusals = [
            ['2026-11-10 09:00', '2026-11-10 09:00', 'A meeting ends after it starts.'],
            ['2026-11-10 09:00', '2026-11-10 08:00', 'A meeting ends after it starts.'],
            ['2026-11-10 09:00', '2026-11-11 09:00:01', 'A meeting lasts at most 24 hours.'],
            ['2026-11-12 09:00', '2026-11-12 09:30', 'A meeting is recorded once it is over.'],
        ];

        foreach ($refusals as [$start, $end, $message]) {
            try {
                Meeting::held($this->mentorship(), $this->at($start), $this->at($end), $this->at('2026-11-12 09:29:59'));
                self::fail($message);
            } catch (InvalidMentoring $invalid) {
                self::assertSame($message, $invalid->getMessage());
            }
        }
    }

    public function testANoteIsReadByItsAuthorAndSharedWithTheOther(): void
    {
        $mentorship = $this->mentorship();
        $now = $this->at('2026-11-10 10:00');
        $shared = Note::write($mentorship, 'ada', Visibility::Shared, "  Read chapter 3.\n ", $now);

        self::assertTrue(Uuid::isValid($shared->id));
        self::assertSame($mentorship, $shared->mentorship());
        self::assertSame('ada', $shared->author());
        self::assertSame(Visibility::Shared, $shared->visibility());
        self::assertSame('Read chapter 3.', $shared->body());
        self::assertSame($now, $shared->createdAt());
        self::assertTrue($shared->isReadBy('ada'));
        self::assertTrue($shared->isReadBy('grace'));
        self::assertFalse($shared->isReadBy('linus'));

        $private = Note::write($mentorship, 'grace', Visibility::Private, 'Nervous about it.', $now);
        self::assertTrue($private->isReadBy('grace'));
        self::assertFalse($private->isReadBy('ada'));
        self::assertFalse($private->isReadBy('linus'));
    }

    public function testANoteOutOfBounds(): void
    {
        $mentorship = $this->mentorship();
        $now = $this->at('2026-11-10 10:00');
        self::assertSame(10_000, mb_strlen(Note::write($mentorship, 'ada', Visibility::Private, str_repeat('é', 10_000), $now)->body()));

        $refusals = [
            ['linus', 'Hello', 'Only the mentor or the mentee writes a note.'],
            ['ada', " \n ", 'A note has 1 to 10000 characters.'],
            ['ada', str_repeat('é', 10_001), 'A note has 1 to 10000 characters.'],
        ];

        foreach ($refusals as [$author, $body, $message]) {
            try {
                Note::write($mentorship, $author, Visibility::Shared, $body, $now);
                self::fail($message);
            } catch (InvalidMentoring $invalid) {
                self::assertSame($message, $invalid->getMessage());
            }
        }
    }
}
