<?php

declare(strict_types=1);

namespace Phil\Almanac\Tests\Unit\Rule;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Almanac\Almanac;
use Phil\Almanac\Astronomy\LunarEclipse;
use Phil\Almanac\Astronomy\LunarEclipseKind;
use Phil\Almanac\Astronomy\SolarEclipseKind;
use Phil\Almanac\Definition;
use Phil\Almanac\Exception\InvalidRule;
use Phil\Almanac\Place;
use Phil\Almanac\Rule\EclipseRule;
use Phil\Almanac\Rule\RuleParser;
use Phil\Almanac\Rule\WithinTheYear;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EclipseRule::class)]
#[CoversClass(RuleParser::class)]
final class EclipseRuleTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function rules(): iterable
    {
        yield 'every solar eclipse' => ['Solar  Eclipse', 'solar eclipse', ['2026-02-17 07:12', '2026-08-12 13:46']];
        yield 'total solar eclipses' => ['total solar eclipse', 'total solar eclipse', ['2026-08-12 13:46']];
        yield 'annular solar eclipses' => ['annular solar eclipse', 'annular solar eclipse', ['2026-02-17 07:12']];
        yield 'no hybrid solar eclipse in 2026' => ['hybrid solar eclipse', 'hybrid solar eclipse', []];
        yield 'no partial solar eclipse in 2026' => ['PARTIAL solar eclipse', 'partial solar eclipse', []];
        yield 'every lunar eclipse' => ['lunar eclipse', 'lunar eclipse', ['2026-03-03 06:34', '2026-08-28 00:13']];
        yield 'total lunar eclipses' => ['total lunar eclipse', 'total lunar eclipse', ['2026-03-03 06:34']];
        yield 'partial lunar eclipses' => ['partial lunar eclipse', 'partial lunar eclipse', ['2026-08-28 00:13']];
        yield 'the solar eclipses seen from Montreal' => ['Solar eclipse visible  from 45.50170 -73.5673', 'solar eclipse visible from 45.5017 -73.5673', ['2026-08-12 13:46']];
        yield 'a total eclipse seen as partial' => ['total solar eclipse visible from 45.5017 -73.5673', 'total solar eclipse visible from 45.5017 -73.5673', ['2026-08-12 13:46']];
        yield 'the annular one is not seen from there' => ['annular solar eclipse visible from 45.5017 -73.5673', 'annular solar eclipse visible from 45.5017 -73.5673', []];
        yield 'seen from one of two places' => ['solar eclipse visible from 45.5017 -73.5673,-33.9249 18.4241', 'solar eclipse visible from 45.5017 -73.5673, -33.9249 18.4241', ['2026-02-17 07:12', '2026-08-12 13:46']];
        yield 'the lunar eclipses seen from Paris' => ['lunar eclipse visible from 48.8566 2.3522', 'lunar eclipse visible from 48.8566 2.3522', ['2026-08-28 00:13']];
        yield 'a partial lunar eclipse seen from the equator' => ['partial lunar eclipse visible from -0.0 -0.00000001', 'partial lunar eclipse visible from 0 0', ['2026-08-28 00:13']];
        yield 'no penumbral lunar eclipse in 2026' => ['penumbral lunar eclipse', 'penumbral lunar eclipse', []];
    }

    /**
     * @param list<string> $dates in Toronto, to the minute
     */
    #[DataProvider('rules')]
    public function testARuleIsReadWrittenAndFound(string $text, string $canonical, array $dates): void
    {
        $zone = new DateTimeZone('America/Toronto');
        $rule = RuleParser::parse($text);

        self::assertInstanceOf(EclipseRule::class, $rule);
        self::assertInstanceOf(WithinTheYear::class, $rule);
        self::assertSame($canonical, (string) $rule);
        self::assertEquals($rule, RuleParser::parse($canonical));
        self::assertTrue($rule->isInstant());

        $found = $rule->in(2026, $zone);
        self::assertSame($dates, array_map(static fn (DateTimeImmutable $at): string => $at->format('Y-m-d H:i'), $found));

        foreach ($found as $at) {
            self::assertSame('America/Toronto', $at->getTimezone()->getName());
        }
    }

    public function testTheFactories(): void
    {
        self::assertTrue(EclipseRule::solar()->solar);
        self::assertNull(EclipseRule::solar()->kind);
        self::assertSame(SolarEclipseKind::Hybrid, EclipseRule::solar(SolarEclipseKind::Hybrid)->kind);
        self::assertFalse(EclipseRule::lunar()->solar);
        self::assertSame('penumbral lunar eclipse', (string) EclipseRule::lunar(LunarEclipseKind::Penumbral));
        self::assertSame('2023-04-20', EclipseRule::solar(SolarEclipseKind::Hybrid)->in(2023, new DateTimeZone('UTC'))[0]->format('Y-m-d'));
    }

    /**
     * @return iterable<array{string}>
     */
    public static function unreadable(): iterable
    {
        yield ['eclipse'];
        yield ['penumbral solar eclipse'];
        yield ['annular lunar eclipse'];
        yield ['total eclipse'];
        yield ['solar eclipse of the heart'];
        yield ['lunar eclipse of the heart'];
        yield ['solar eclipse visible from'];
        yield ['solar eclipse visible from montreal'];
        yield ['solar eclipse visible from 45.5017'];
        yield ['solar eclipse visible from 45.5017 -73.5673,'];
        yield ['lunar eclipse visible from 45.5017 -73.5673 10'];
        yield ['lunar eclipse visible from x45.5017 -73.5673'];
        yield ['full moon visible from 45.5017 -73.5673'];
    }

    #[DataProvider('unreadable')]
    public function testAnUnknownEclipseIsRefused(string $text): void
    {
        $this->expectException(InvalidRule::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('"%s" is not a rule the almanac reads.', $text));

        RuleParser::parse($text);
    }

    public function testAPlaceOutOfTheGlobeIsRefused(): void
    {
        $this->expectException(InvalidRule::class);
        $this->expectExceptionMessageIsOrContains('A latitude is between -90 and 90 degrees, not 91.');

        RuleParser::parse('solar eclipse visible from 91 0');
    }

    /**
     * A rule keeps the coordinates its text writes, to the sixth decimal, and no time zone; without a place, it keeps
     * every eclipse.
     */
    public function testThePlacesOfARule(): void
    {
        $montreal = new Place(45.50170004, -73.56730004, new DateTimeZone('America/Toronto'));
        $rule = EclipseRule::solar(SolarEclipseKind::Total)->visibleFrom(home: $montreal);

        self::assertEquals([new Place(45.5017, -73.5673, new DateTimeZone('UTC'))], $rule->places);
        self::assertSame('total solar eclipse visible from 45.5017 -73.5673', (string) $rule);
        self::assertEquals($rule, RuleParser::parse((string) $rule));
        self::assertEquals([new Place(10.123457, -20.123457, new DateTimeZone('UTC'))], EclipseRule::lunar()->visibleFrom(new Place(10.12345678, -20.12345678, new DateTimeZone('UTC')))->places);
        self::assertSame('lunar eclipse visible from 0 -0.000001', (string) EclipseRule::lunar()->visibleFrom(new Place(-0.0000001, -0.0000009, new DateTimeZone('UTC'))));
        self::assertEquals(EclipseRule::solar(SolarEclipseKind::Total), $rule->visibleFrom());
        self::assertSame('solar eclipse visible from 45.5017 -73.5673 + 3 days', (string) RuleParser::parse('solar eclipse visible from 45.5017 -73.5673 + 3 days'));
    }

    public function testTheEclipsesOfARule(): void
    {
        $from = new DateTimeImmutable('2026-01-01 UTC');
        $eclipses = EclipseRule::lunar(LunarEclipseKind::Partial)->eclipses($from, $from->modify('+1 year'));

        self::assertCount(1, $eclipses);
        self::assertInstanceOf(LunarEclipse::class, $eclipses[0]);
        self::assertSame([], EclipseRule::lunar(LunarEclipseKind::Partial)->eclipses($from, $eclipses[0]->at));
    }

    /**
     * The year of an eclipse runs from January 1 to its end: an eclipse of the first day belongs to it, one of the last
     * day to the year it ends.
     */
    public function testTheEclipsesAtTheEdgesOfAYear(): void
    {
        $utc = new DateTimeZone('UTC');
        $dates = static fn (int $year): array => array_map(static fn (DateTimeImmutable $at): string => $at->format('Y-m-d H:i'), EclipseRule::lunar()->in($year, $utc));

        self::assertSame(['2009-02-09 14:38', '2009-07-07 09:38', '2009-08-06 00:39', '2009-12-31 19:23'], $dates(2009));
        self::assertSame(['2048-01-01 06:52', '2048-06-26 02:01', '2048-12-20 06:27'], $dates(2048));
        self::assertSame(['2018-01-31 13:29', '2018-07-27 20:22'], $dates(2018));
        self::assertSame([], array_filter($dates(2029), static fn (string $date): bool => str_starts_with($date, '2028')));
    }

    /**
     * An eclipse is an instant: the almanac shows it at its time, or on its day.
     */
    public function testAnEclipseInTheAlmanac(): void
    {
        $zone = new DateTimeZone('Europe/Paris');
        $almanac = new Almanac([
            new Definition('solar-eclipse', 'Solar eclipse', RuleParser::parse('solar eclipse'), allDay: false),
            new Definition('lunar-eclipse', 'Lunar eclipse', RuleParser::parse('lunar eclipse')),
        ], $zone);

        $dates = $almanac->between(new DateTimeImmutable('2026-08-01', $zone), new DateTimeImmutable('2026-09-01', $zone));

        self::assertCount(2, $dates);
        self::assertSame('2026-08-12 19:46', $dates[0]->span->start->format('Y-m-d H:i'));
        self::assertFalse($dates[0]->span->allDay);
        self::assertSame('2026-08-28 00:00', $dates[1]->span->start->format('Y-m-d H:i'));
        self::assertTrue($dates[1]->span->allDay);
    }
}
