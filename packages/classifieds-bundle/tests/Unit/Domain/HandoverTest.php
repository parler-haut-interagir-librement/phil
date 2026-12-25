<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ClassifiedsBundle\Domain\EventHandover;
use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\HandoverEvent;
use Phil\ClassifiedsBundle\Domain\Hours;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EventHandover::class)]
#[CoversClass(HandoverEvent::class)]
#[CoversClass(Hours::class)]
final class HandoverTest extends TestCase
{
    use AssertsRefusal;

    public function testAnEventAtItsBounds(): void
    {
        $event = self::event(str_repeat('a', 64), str_repeat('é', 200));

        self::assertSame([str_repeat('a', 64), str_repeat('é', 200), 'America/Toronto'], [$event->id, $event->name, $event->timeZone->getName()]);
        self::assertSame('Spring Fair', self::event('A.1_b:c-2', ' Spring  Fair ')->name);
    }

    public function testAnEventIsNamedAndEndsAfterItStarts(): void
    {
        foreach (['', '.a', 'a b', 'é', "a\n", str_repeat('a', 65)] as $id) {
            self::assertProblem(AdProblem::UnknownEvent, static fn (): HandoverEvent => self::event($id));
        }

        foreach (['', "Spring\u{202E}", str_repeat('a', 201)] as $name) {
            self::assertProblem(AdProblem::UnknownEvent, static fn (): HandoverEvent => self::event('spring', $name));
        }

        $at = World::at('2027-04-10 09:00');
        self::assertProblem(AdProblem::UnknownEvent, static fn (): HandoverEvent => HandoverEvent::of('spring', 'Spring', $at, $at, $at->getTimezone()));
    }

    public function testTheHoursAreKeptByTheirStart(): void
    {
        $handover = EventHandover::at(World::spring(), [World::hours('2027-04-10 13:00', '2027-04-10 17:00'), World::hours('2027-04-10 09:00', '2027-04-10 13:00')]);

        self::assertSame(['spring', 'Spring Fair', 'America/Toronto'], [$handover->eventId, $handover->eventName, $handover->timeZone->getName()]);
        self::assertEquals([World::hours('2027-04-10 09:00', '2027-04-10 13:00'), World::hours('2027-04-10 13:00', '2027-04-10 17:00')], $handover->hours);
    }

    /**
     * @param list<Hours> $hours
     */
    #[DataProvider('refusedHours')]
    public function testHoursOutOfTheEventAreRefused(array $hours): void
    {
        self::assertProblem(AdProblem::InvalidHours, static fn (): EventHandover => EventHandover::at(World::spring(), $hours));
    }

    /**
     * @return iterable<string, array{list<Hours>}>
     */
    public static function refusedHours(): iterable
    {
        yield 'none' => [[]];

        yield 'empty' => [[World::hours('2027-04-10 10:00', '2027-04-10 10:00')]];

        yield 'inverted' => [[World::hours('2027-04-10 11:00', '2027-04-10 10:00')]];

        yield 'before the event' => [[World::hours('2027-04-10 08:59', '2027-04-10 10:00')]];

        yield 'after the event' => [[World::hours('2027-04-10 16:00', '2027-04-10 17:01')]];

        yield 'overlapping' => [[World::hours('2027-04-10 10:00', '2027-04-10 12:00'), World::hours('2027-04-10 11:59', '2027-04-10 13:00')]];

        yield 'shorter than a second' => [[World::hours('2027-04-10 10:00:00.1', '2027-04-10 10:00:00.9')]];

        yield 'too many' => [self::stretches(13)];
    }

    public function testUpToTwelveStretches(): void
    {
        self::assertCount(12, EventHandover::at(World::spring(), self::stretches(12))->hours);
    }

    /**
     * The database keeps seconds: what comes back is what was given.
     */
    public function testWhatIsKeptComesBackAsItWas(): void
    {
        $event = HandoverEvent::of('night', 'Night', new DateTimeImmutable('2027-11-07 00:00:00.5', new DateTimeZone('America/Toronto')), World::at('2027-11-07 04:00'), new DateTimeZone('America/Toronto'));
        // 1:30 comes twice on the night the clocks go back: these two hours are one after the other.
        $handover = EventHandover::at($event, [
            new Hours(new DateTimeImmutable('2027-11-07 05:30:00 UTC'), new DateTimeImmutable('2027-11-07 06:30:00.7 UTC')),
            new Hours(new DateTimeImmutable('2027-11-07 00:00:00.2 America/Toronto'), new DateTimeImmutable('2027-11-07 01:00 America/Toronto')),
        ]);
        $stored = $handover->toArray();
        $back = EventHandover::fromArray($stored);

        self::assertSame([
            'id' => 'night',
            'name' => 'Night',
            'zone' => 'America/Toronto',
            'hours' => [['2027-11-07T04:00:00+00:00', '2027-11-07T05:00:00+00:00'], ['2027-11-07T05:30:00+00:00', '2027-11-07T06:30:00+00:00']],
        ], $stored);
        self::assertSame($stored, $back->toArray());
        self::assertSame(
            ['01:30 EDT', '01:30 EST'],
            [$back->hours[1]->from->format('H:i T'), $back->hours[1]->to->format('H:i T')],
        );
    }

    public function testItIsOverOnceTheAuthorHasLeft(): void
    {
        $handover = EventHandover::at(World::spring(), [World::hours('2027-04-10 09:00', '2027-04-10 10:00'), World::hours('2027-04-10 14:00', '2027-04-10 15:00')]);

        self::assertFalse($handover->isOver(World::at('2027-04-10 14:59:59')));
        self::assertTrue($handover->isOver(World::at('2027-04-10 15:00')));
    }

    public function testTheShortestNameAndTheIdentifiers(): void
    {
        self::assertSame('A', self::event('spring', 'A')->name);
        self::assertSame([true, false], [HandoverEvent::isId('spring'), HandoverEvent::isId('the spring')]);
    }

    /**
     * @return list<Hours>
     */
    private static function stretches(int $count): array
    {
        return array_map(static fn (int $number): Hours => World::hours(\sprintf('2027-04-10 10:%02d', 2 * $number), \sprintf('2027-04-10 10:%02d', 2 * $number + 1)), range(1, $count));
    }

    private static function event(string $id, string $name = 'Spring'): HandoverEvent
    {
        return HandoverEvent::of($id, $name, World::at('2027-04-10 09:00'), World::at('2027-04-10 17:00'), new DateTimeZone('America/Toronto'));
    }
}
