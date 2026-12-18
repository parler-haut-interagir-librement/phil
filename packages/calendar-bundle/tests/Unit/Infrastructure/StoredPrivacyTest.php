<?php

declare(strict_types=1);

namespace Phil\CalendarBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\CalendarBundle\Application\CalendarChoices;
use Phil\CalendarBundle\Application\PersonalFeeds;
use Phil\CalendarBundle\Domain\Choice\ChoiceSource;
use Phil\CalendarBundle\Domain\Model\Attendance;
use Phil\CalendarBundle\Domain\Model\CalendarChoice;
use Phil\CalendarBundle\Domain\Model\Event;
use Phil\CalendarBundle\Domain\Model\PersonalFeedToken;
use Phil\CalendarBundle\Domain\ValueObject\Member;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrineAttendanceRepository;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrineCalendarChoiceRepository;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrineEventRepository;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrinePersonalFeedTokenRepository;
use Phil\CalendarBundle\Infrastructure\Privacy\CalendarPrivacy;
use Phil\CalendarBundle\Tests\Unit\Fixtures\StoredDatabase;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The erasure of a member on the tables of the calendar, read in the raw rows.
 */
#[CoversClass(CalendarPrivacy::class)]
final class StoredPrivacyTest extends TestCase
{
    use AssertsRawErasure;

    public function testTheErasureLeavesNothingOfTheMemberInTheRawRows(): void
    {
        $manager = StoredDatabase::entityManager();
        $clock = new MockClock('2026-11-03 12:00:00 UTC');
        $events = new DoctrineEventRepository($manager);
        $attendances = new DoctrineAttendanceRepository($manager);
        $choices = new CalendarChoices(new DoctrineCalendarChoiceRepository($manager), $clock);
        $feeds = new PersonalFeeds(new DoctrinePersonalFeedTokenRepository($manager), $clock);
        $ada = Member::of('member', 'ada-member');
        $linus = Member::of('member', 'linus');
        $zone = new DateTimeZone('America/Toronto');

        $club = Event::schedule('Club', new DateTimeImmutable('2026-11-10 19:00', $zone), new DateTimeImmutable('2026-11-10 21:00', $zone));
        $proposal = Event::schedule('Proposé', new DateTimeImmutable('2026-11-12 19:00', $zone), new DateTimeImmutable('2026-11-12 21:00', $zone));
        $proposal->proposeBy($ada);

        $events->save($club);
        $events->save($proposal);

        foreach ([$ada, $linus] as $member) {
            $attendances->save(new Attendance($club, null, $member, $clock->now()));
            $choices->follow($member, ChoiceSource::Tag, 'jeux');
            $feeds->issue($member);
        }

        $manager->clear();
        $connection = $manager->getConnection();
        $member = ['member' => $ada->toString()];

        self::assertErasureLeavesNoPersonalValue(
            $connection,
            new CalendarPrivacy($choices, $feeds, $attendances, $events),
            DataSubject::fromString('ada-member'),
            PersonalColumns::named(CalendarChoice::TABLE, CalendarChoice::TABLE, ['member'], $member),
            PersonalColumns::named(PersonalFeedToken::TABLE, PersonalFeedToken::TABLE, ['member', 'digest'], $member),
            PersonalColumns::named(Attendance::TABLE, Attendance::TABLE, ['member'], $member),
            PersonalColumns::named('phil_calendar_event.proposed_by', 'phil_calendar_event', ['proposed_by'], ['proposed_by' => $ada->toString()]),
        );

        foreach ([CalendarChoice::TABLE, PersonalFeedToken::TABLE, Attendance::TABLE] as $table) {
            self::assertSame([$linus->toString()], $connection->fetchFirstColumn('SELECT member FROM '.$table), "the other member's row of {$table} stays");
        }

        self::assertCount(2, $connection->fetchFirstColumn('SELECT id FROM phil_calendar_event'), 'the proposal stays');
    }
}
