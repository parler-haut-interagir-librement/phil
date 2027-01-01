<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit;

use Phil\EquipmentRental\Exception\RentalRefused;
use Phil\EquipmentRental\RentalAvailability;
use Phil\EquipmentRental\RentalLine;
use Phil\EquipmentRental\RentalShop;
use Phil\EquipmentRental\Rule\CounterHours;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRental\Tests\Unit\Fixture\Counter;
use Phil\Reservation\Availability\WeeklyAvailability;
use Phil\Reservation\Interval;
use Phil\Reservation\Rule\MinimumNotice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * The next span with everything asked for.
 */
#[CoversClass(CounterHours::class)]
#[CoversClass(RentalShop::class)]
#[CoversClass(RentalAvailability::class)]
final class NextSpanTest extends TestCase
{
    /**
     * The quick start of the README.
     */
    public function testThreeMicrophonesAskedForTwoFree(): void
    {
        $shop = new Counter();
        $shop->pieces('microphones', 4, turnaround: 120);

        $evening = Counter::march('05 18:00', '05 22:00');
        $shop->desk->book(Selection::of('microphones', 2), $evening, 'account-7');

        $answer = $shop->availability->answer('microphones', $evening, 3);
        self::assertSame([3, 2, false], [$answer->asked, $answer->free, $answer->isEnough()]);
        self::assertEquals(Counter::march('06 00:00', '06 04:00'), $answer->next);

        $enough = $shop->availability->answer('microphones', $evening, 2);
        self::assertTrue($enough->isEnough());
        self::assertEquals($evening, $enough->next);
    }

    public function testASpanThatSuitsIsGivenAsItIsEvenOffTheGrid(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 1);

        $span = Counter::march('12:07', '01 13:00:30');

        self::assertEquals($span, $shop->availability->next(Selection::of('chairs'), $span));

        // Taken, the next one starts on the grid and lasts as many minutes, the last one whole.
        $shop->desk->book(Selection::of('chairs'), $span, 'account-1');
        self::assertEquals(Counter::march('14:00', '14:54'), $shop->availability->next(Selection::of('chairs'), $span));
    }

    public function testTheGridIsThatOfTheShop(): void
    {
        $shop = new Counter(new RentalShop(Counter::zone(), step: 30));
        $shop->pieces('chairs', 1);
        $shop->desk->book(Selection::of('chairs'), Counter::march('12:00', '13:10'), 'account-1');

        self::assertEquals(Counter::march('13:30', '14:30'), $shop->availability->next(Selection::of('chairs'), Counter::march('12:00', '13:00')));
    }

    public function testEquipmentsAreFreeTogether(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 1);
        $shop->pieces('tables', 1);
        $shop->desk->book(Selection::of('chairs'), Counter::march('10:00', '12:00'), 'account-1');
        $shop->desk->book(Selection::of('tables'), Counter::march('12:00', '14:00'), 'account-1');
        $shop->desk->book(Selection::of('chairs'), Counter::march('14:00', '15:00'), 'account-1');

        $both = new Selection([new RentalLine('chairs'), new RentalLine('tables')]);
        self::assertEquals(Counter::march('15:00', '17:00'), $shop->availability->next($both, Counter::march('10:00', '12:00')));
    }

    public function testEquipmentsNeverFreeTogetherGiveNothing(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 1);
        $shop->pieces('tables', 1);
        $shop->desk->book(Selection::of('chairs'), Counter::march('10:00', '02 00:00'), 'account-1');
        $shop->desk->book(Selection::of('tables'), Counter::march('02 00:00', '03 10:00'), 'account-1');

        $both = new Selection([new RentalLine('chairs'), new RentalLine('tables')]);
        self::assertNull($shop->availability->next($both, Counter::march('10:00', '11:00'), 1));
    }

    public function testTheCounterClosedForTheWeekendMovesItToMonday(): void
    {
        $day = [[540, 1020]];
        $shop = new Counter(new RentalShop(Counter::zone(), new WeeklyAvailability([1 => $day, 2 => $day, 3 => $day, 4 => $day, 5 => $day], Counter::zone())));
        $shop->pieces('chairs', 1);
        $shop->desk->book(Selection::of('chairs'), Counter::march('05 15:00', '05 17:00'), 'account-1');

        self::assertEquals(Counter::march('08 09:00', '08 11:00'), $shop->availability->next(Selection::of('chairs'), Counter::march('05 15:00', '05 17:00')));
        // The pieces are free on Saturday, the counter is not open.
        $answer = $shop->availability->answer('chairs', Counter::march('06 10:00', '06 11:00'));
        self::assertTrue($answer->isEnough());
        self::assertEquals(Counter::march('08 09:00', '08 10:00'), $answer->next);
    }

    public function testARentalOfSeveralDaysKeepsItsLength(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 1);
        $shop->desk->book(Selection::of('chairs'), Counter::march('03 10:00', '03 11:00'), 'account-1');

        self::assertEquals(Counter::march('03 11:00', '06 11:00'), $shop->availability->next(Selection::of('chairs'), Counter::march('02 10:00', '05 10:00')));
    }

    public function testItNeverStartsInThePastNorBeforeTheNotice(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 1);

        $asked = Counter::march('08:00', '09:00');
        self::assertEquals(Counter::march('10:00', '11:00'), $shop->availability->next(Selection::of('chairs'), $asked));

        $strict = new Counter(new RentalShop(Counter::zone(), rules: [new MinimumNotice(90)]));
        $strict->pieces('chairs', 1);
        self::assertEquals(Counter::march('12:00', '13:00'), $strict->availability->next(Selection::of('chairs'), $asked));
    }

    public function testTheLastStartIsAsManyDaysAfterTheOneAskedFor(): void
    {
        foreach (['02 12:00' => true, '02 12:01' => false] as $busy => $found) {
            $shop = new Counter();
            $shop->pieces('chairs', 1);
            $shop->desk->book(Selection::of('chairs'), Counter::march('12:00', $busy), 'account-1');

            self::assertEquals(
                $found ? Counter::march('02 12:00', '02 13:00') : null,
                $shop->availability->next(Selection::of('chairs'), Counter::march('12:00', '13:00'), 1),
            );
        }
    }

    public function testMorePiecesThanOfferedAreNeverFree(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 2);

        self::assertNull($shop->availability->next(Selection::of('chairs', 3), Counter::march('12:00', '13:00')));
    }

    public function testItLooksFrom1To180Days(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 1);

        $span = Counter::march('12:00', '13:00');
        $next = static fn (int $days): ?Interval => $shop->availability->next(Selection::of('chairs'), $span, $days);

        self::assertEquals($span, $next(1));
        self::assertEquals($span, $next(180));
        self::assertSame('Another span is looked for over 1 to 180 days.', Counter::invalid(static fn (): ?Interval => $next(0)));
        self::assertSame('Another span is looked for over 1 to 180 days.', Counter::invalid(static fn (): ?Interval => $next(181)));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function seeds(): iterable
    {
        for ($seed = 1; $seed <= 20; ++$seed) {
            yield 'draw '.$seed => [$seed];
        }
    }

    /**
     * Over the night the clocks go forward, rentals drawn at random: the span given is accepted, and no earlier start of
     * the grid is.
     */
    #[DataProvider('seeds')]
    public function testItIsTheFirstSpanAccepted(int $seed): void
    {
        $draw = new Randomizer(new Xoshiro256StarStar($seed));
        $open = array_fill_keys(range(1, 7), [[480, 1200]]);
        $shop = new Counter(new RentalShop(Counter::zone(), new WeeklyAvailability($open, Counter::zone())), '2027-03-12 10:00');
        $shop->pieces('chairs', 4, 30, 60);
        $shop->pieces('tables', 2, 0, 180);

        $start = $shop->clock->now()->getTimestamp();

        for ($count = 0; $count < 25; ++$count) {
            $from = $start + $draw->getInt(0, 5 * 24) * 3_600;
            $selection = $draw->getInt(0, 1) > 0 ? Selection::of('chairs', $draw->getInt(1, 4)) : Selection::of('tables', $draw->getInt(1, 2));

            try {
                $shop->desk->book($selection, Interval::ofTimestamps($from, $from + $draw->getInt(1, 30) * 3_600, Counter::zone()), 'account-1');
            } catch (RentalRefused) {
                // Taken or closed: the draw goes on.
            }
        }

        $wanted = new Selection([new RentalLine('chairs', $draw->getInt(1, 4)), new RentalLine('tables')]);
        $length = $draw->getInt(1, 26) * 3_600;
        $first = null;

        for ($from = $start; $from <= $start + 5 * 86_400 && !$first instanceof Interval; $from += 3_600) {
            $span = Interval::ofTimestamps($from, $from + $length, Counter::zone());
            $first = $shop->availability->check($wanted, $span)->allowed() ? $span : null;
        }

        self::assertEquals($first, $shop->availability->next($wanted, Interval::ofTimestamps($start, $start + $length, Counter::zone()), 5));
    }
}
