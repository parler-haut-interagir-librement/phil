<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Functional;

use Phil\Availability\AbsenceReason;
use Phil\Availability\Contract\AbsenceBook;
use Phil\Availability\Holidays\Holiday;
use Phil\AvailabilityBundle\Application\AbsenceDraft;
use Phil\AvailabilityBundle\Application\AwayNotices;
use Phil\AvailabilityBundle\Application\Contract\ComputedHolidays;
use Phil\AvailabilityBundle\Application\Contract\FeedStates;
use Phil\AvailabilityBundle\Application\Contract\ResourcePeople;
use Phil\AvailabilityBundle\Application\HolidayCalendars;
use Phil\AvailabilityBundle\Application\HolidayFeeds;
use Phil\AvailabilityBundle\Application\SpecialDates;
use Phil\AvailabilityBundle\Domain\Repository\AbsenceRepository;
use Phil\AvailabilityBundle\Domain\Repository\DateRepository;
use Phil\AvailabilityBundle\Domain\Repository\ProfileRepository;
use Phil\AvailabilityBundle\Integration\Booking\BookingAwayPeriods;
use Phil\AvailabilityBundle\Integration\Calendar\AbsenceItems;
use Phil\AvailabilityBundle\Integration\Privacy\AvailabilityPrivacy;
use Phil\BookingBundle\Domain\ValueObject\AwayPeriod;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Contracts\Translation\TranslatorInterface;

#[CoversClass(BookingAwayPeriods::class)]
#[CoversClass(AbsenceItems::class)]
#[CoversClass(AvailabilityPrivacy::class)]
final class IntegrationsTest extends AvailabilityTestCase
{
    public function testBookingReadsTheNoteTheReplacementAndTheHolidays(): void
    {
        $this->service(HolidayFeeds::class)->refreshDue();
        $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-03-08', '2027-03-12'), AbsenceReason::Sickness, false, 'Back on the 15th.', 'Surgery', $this->bob->id));
        $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-04-01', '2027-04-02'), publicNote: str_repeat('n', 500), forwardTo: $this->bob->id));

        self::assertSame(['Back on the 15th. You can ask Bob instead.'], $this->notes('2027-03-09'));
        self::assertSame([str_repeat('n', 500)], $this->notes('2027-04-01'));
        self::assertSame(['Fête nationale'], $this->notes('2027-06-24'));
        self::assertSame([], $this->notes('2027-06-25'));

        $this->service(SpecialDates::class)->set($this->ana->id, '2027-06-24', '2027-06-24', [[540, 720]]);
        self::assertSame([], $this->notes('2027-06-24'));
    }

    public function testBookingSaysTheReasonOnlyWhenItIsShown(): void
    {
        $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-03-08', '2027-03-08'), AbsenceReason::Vacation, true));
        $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-03-09', '2027-03-09'), AbsenceReason::Sickness));
        $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-03-10', '2027-03-10'), AbsenceReason::Vacation, true, 'In Lisbon'));
        $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-03-11', '2027-03-11'), forwardTo: $this->bob->id));
        // With the name of the replacement, 500 characters, then 501.
        $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-04-01', '2027-04-01'), publicNote: str_repeat('é', 475), forwardTo: $this->bob->id));
        $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-04-02', '2027-04-02'), publicNote: str_repeat('é', 476), forwardTo: $this->bob->id));

        self::assertSame(['Vacation'], $this->notes('2027-03-08'));
        self::assertSame([null], $this->notes('2027-03-09'));
        self::assertSame(['In Lisbon'], $this->notes('2027-03-10'));
        self::assertSame(['You can ask Bob instead.'], $this->notes('2027-03-11'));
        self::assertSame([str_repeat('é', 475).' You can ask Bob instead.'], $this->notes('2027-04-01'));
        self::assertSame([str_repeat('é', 476)], $this->notes('2027-04-02'));
        self::assertSame(['Vacation', null, 'In Lisbon'], array_column($this->away($this->days('2027-03-08', '2027-03-10')), 'publicNote'));
    }

    public function testBookingReadsEachDayAHolidayCloses(): void
    {
        $profiles = $this->service(ProfileRepository::class);
        $profile = $profiles->get($this->ana->id);
        self::assertNotNull($profile);
        $profile->follow(['almanac']);
        $profiles->save($profile);
        $this->service(SpecialDates::class)->set($this->ana->id, '2027-12-24', '2027-12-24', [[540, 720]]);
        $almanac = new class implements ComputedHolidays {
            public function between(string $first, string $last): array
            {
                return [new Holiday('break', 'Winter break', '2027-12-23', 5)];
            }
        };
        $calendars = new HolidayCalendars($profiles, $this->service(FeedStates::class), [], $almanac);

        $away = $this->away($this->days('2027-12-20', '2027-12-26'), $calendars);
        self::assertSame(['2027-12-23 00:00', '2027-12-25 00:00', '2027-12-26 00:00'], array_map(static fn (AwayPeriod $period): string => $period->interval->start->format('Y-m-d H:i'), $away));
        self::assertSame(array_fill(0, 3, 'Winter break'), array_column($away, 'publicNote'));
    }

    public function testBookingKnowsNothingOfAnotherResourceNorOfAYearTypedByMistake(): void
    {
        $away = $this->reader($this->service(HolidayCalendars::class));

        self::assertSame([], $away->during('unknown', $this->days('2027-03-08', '2027-03-08')));
        self::assertSame([], $away->during($this->ana->id, new Interval($this->at('0207-03-08 10:00'), $this->at('0207-03-08 11:00'))));
    }

    public function testACalendarShowsTheNameAlone(): void
    {
        $id = $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-03-08', '2027-03-12'), AbsenceReason::Sickness, true, 'Back soon', 'Surgery'))->id;
        $this->absences()->record(new AbsenceDraft($this->bob->id, $this->days('2027-03-15', '2027-03-15')));
        $items = new AbsenceItems($this->service(AbsenceRepository::class), $this->service(TranslatorInterface::class))->items($this->at('2027-03-01'), $this->at('2027-04-01'));

        self::assertCount(2, $items);
        self::assertSame(['absence:'.$id->toString(), 'Ana: absence', null, false, ['Ana']], [$items[0]->id, $items[0]->title, $items[0]->description, $items[0]->allDay, $items[0]->tags]);
        self::assertDoesNotMatchRegularExpression('/sick|Surgery|Back/i', serialize($items));
    }

    public function testAPersonIsExportedThenErasedAsOftenAsAsked(): void
    {
        $days = $this->days('2027-03-08', '2027-03-12');
        $id = $this->absences()->record(new AbsenceDraft($this->ana->id, $days, AbsenceReason::Sickness, false, 'Back soon', 'Surgery', $this->bob->id))->id;
        $this->absences()->record(new AbsenceDraft($this->bob->id, $days, forwardTo: $this->ana->id));
        $room = $this->resource('Room', 'ana');
        $this->service(SpecialDates::class)->set($this->ana->id, '2027-12-24', '2027-12-25', []);
        $this->service(SpecialDates::class)->set($room->id, '2027-12-24', '2027-12-24', [[540, 720]]);
        $privacy = new AvailabilityPrivacy($this->service(ResourcePeople::class), $this->service(AbsenceRepository::class), $this->service(DateRepository::class), $this->service(ProfileRepository::class), 'phil_availability_');

        self::assertSame([], $privacy->export(DataSubject::fromString('Ana')));
        $export = $privacy->export(DataSubject::fromString('ana'));
        self::assertEqualsCanonicalizing([$this->ana->id, $room->id], $export['resources']);
        self::assertSame([[
            'id' => $id->toString(),
            'resource' => $this->ana->id,
            'starts_at' => '2027-03-08T00:00:00-05:00',
            'ends_at' => '2027-03-13T00:00:00-05:00',
            'reason' => 'sickness',
            'shows_reason' => false,
            'public_note' => 'Back soon',
            'private_note' => 'Surgery',
            'forward_to' => $this->bob->id,
        ]], $export['absences']);
        self::assertEqualsCanonicalizing([
            ['resource' => $this->ana->id, 'day' => '2027-12-24', 'hours' => []],
            ['resource' => $this->ana->id, 'day' => '2027-12-25', 'hours' => []],
            ['resource' => $room->id, 'day' => '2027-12-24', 'hours' => [[540, 720]]],
        ], $export['special_dates']);

        foreach ([1, 2] as $time) {
            $report = $privacy->erase(DataSubject::fromString('ana'));
            self::assertSame(['phil_availability_absence' => ErasureEffect::Deleted, 'phil_availability_resource' => ErasureEffect::Redacted, 'phil_availability_date' => ErasureEffect::Survives], $report->effects);
            $this->forget();
            self::assertSame([], $privacy->export(DataSubject::fromString('ana')), (string) $time);
        }

        $book = $this->service(AbsenceBook::class);
        self::assertSame([], $book->during($this->ana->id, $days));
        self::assertNull($book->during($this->bob->id, $days)[0]->forwardTo);
        self::assertNotNull($this->service(ResourceRepository::class)->get($this->ana->id));
    }

    /**
     * @return list<?string>
     */
    private function notes(string $day): array
    {
        return array_column($this->away(new Interval($this->at($day.' 10:00'), $this->at($day.' 11:00'))), 'publicNote');
    }

    /**
     * @return list<AwayPeriod>
     */
    private function away(Interval $period, ?HolidayCalendars $calendars = null): array
    {
        return $this->reader($calendars ?? $this->service(HolidayCalendars::class))->during($this->ana->id, $period);
    }

    private function reader(HolidayCalendars $calendars): BookingAwayPeriods
    {
        return new BookingAwayPeriods(
            $this->service(ResourceRepository::class),
            $this->service(AbsenceBook::class),
            $this->service(DateRepository::class),
            $calendars,
            $this->service(AwayNotices::class),
            $this->service(TranslatorInterface::class),
        );
    }
}
