<?php

declare(strict_types=1);

namespace Phil\Almanac\Tests\Unit\Astronomy;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Almanac\Astronomy\Eclipses;
use Phil\Almanac\Astronomy\EclipseView;
use Phil\Almanac\Astronomy\EclipseViews;
use Phil\Almanac\Astronomy\LunarEclipse;
use Phil\Almanac\Astronomy\LunarEclipseKind;
use Phil\Almanac\Astronomy\Moon;
use Phil\Almanac\Astronomy\SolarEclipse;
use Phil\Almanac\Astronomy\SolarEclipseKind;
use Phil\Almanac\Astronomy\Sun;
use Phil\Almanac\Astronomy\Vantage;
use Phil\Almanac\Place;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EclipseViews::class)]
#[CoversClass(EclipseView::class)]
#[CoversClass(Vantage::class)]
#[CoversClass(Moon::class)]
#[CoversClass(Sun::class)]
final class EclipseViewsTest extends TestCase
{
    /** Latitudes and longitudes, in decimal degrees. */
    private const array PLACES = [
        'Montreal' => [45.5017, -73.5673],
        'Quebec' => [46.8139, -71.208],
        'Toronto' => [43.6532, -79.3832],
        'New York' => [40.7167, -74.0167],
        'Mazatlan' => [23.2494, -106.4111],
        'Paris' => [48.8566, 2.3522],
        'Santiago' => [-33.4489, -70.6693],
        'Sydney' => [-33.8688, 151.2093],
        'Reykjavik' => [64.1466, -21.9426],
        'Buenos Aires' => [-34.6037, -58.3816],
        'Cape Town' => [-33.9249, 18.4241],
        'Luxor' => [25.6872, 32.6396],
        'Burgos' => [42.3439, -3.6969],
        'Albuquerque' => [35.0844, -106.6504],
        'Tokyo' => [35.6762, 139.6503],
        'Tromso' => [69.6492, 18.9553],
    ];

    /**
     * What each place sees, computed from the Besselian elements NASA publishes for these eclipses: the kind there, the
     * instant in universal time and the magnitude, the last two at sunrise or sunset when the greatest is below the
     * horizon.
     *
     * @see https://eclipse.gsfc.nasa.gov/SEbeselm/SEbeselm2001/SE2024Apr08Tbeselm.html and, on the same path,
     *      SE2027Feb06A, SE2027Aug02T, SE2026Aug12T, SE2023Oct14A, SE2025Mar29P and SE2020Dec14T
     *
     * @return iterable<string, array{string, string, SolarEclipseKind|null, string|null, float|null}>
     */
    public static function solarEclipses(): iterable
    {
        yield '2024-04-08, Montreal' => ['2024-04-08', 'Montreal', SolarEclipseKind::Total, '19:27:31', 1.0508];
        yield '2024-04-08, Quebec' => ['2024-04-08', 'Quebec', SolarEclipseKind::Partial, '19:30:13', 0.9830];
        yield '2024-04-08, Toronto' => ['2024-04-08', 'Toronto', SolarEclipseKind::Partial, '19:19:55', 0.9971];
        yield '2024-04-08, New York' => ['2024-04-08', 'New York', SolarEclipseKind::Partial, '19:25:31', 0.9109];
        yield '2024-04-08, Mazatlan' => ['2024-04-08', 'Mazatlan', SolarEclipseKind::Total, '18:09:37', 1.0565];
        yield '2024-04-08, Paris' => ['2024-04-08', 'Paris', null, null, null];
        yield '2024-04-08, Santiago' => ['2024-04-08', 'Santiago', null, null, null];
        yield '2024-04-08, Sydney' => ['2024-04-08', 'Sydney', null, null, null];
        yield '2024-04-08, Reykjavik' => ['2024-04-08', 'Reykjavik', SolarEclipseKind::Partial, '19:39:49', 0.5625];
        yield '2027-02-06, Montreal' => ['2027-02-06', 'Montreal', null, null, null];
        yield '2027-02-06, Quebec' => ['2027-02-06', 'Quebec', null, null, null];
        yield '2027-02-06, Santiago' => ['2027-02-06', 'Santiago', SolarEclipseKind::Partial, '15:04:24', 0.7068];
        yield '2027-02-06, Buenos Aires' => ['2027-02-06', 'Buenos Aires', SolarEclipseKind::Partial, '15:31:48', 0.8806];
        yield '2027-02-06, Sydney' => ['2027-02-06', 'Sydney', null, null, null];
        yield '2027-02-06, Cape Town' => ['2027-02-06', 'Cape Town', SolarEclipseKind::Partial, '16:57:54', 0.0732];
        yield '2027-08-02, Montreal' => ['2027-08-02', 'Montreal', null, null, null];
        yield '2027-08-02, Quebec' => ['2027-08-02', 'Quebec', null, null, null];
        yield '2027-08-02, Paris' => ['2027-08-02', 'Paris', SolarEclipseKind::Partial, '09:01:12', 0.5982];
        yield '2027-08-02, Luxor' => ['2027-08-02', 'Luxor', SolarEclipseKind::Total, '10:05:12', 1.0790];
        yield '2027-08-02, Sydney' => ['2027-08-02', 'Sydney', null, null, null];
        yield '2027-08-02, Cape Town' => ['2027-08-02', 'Cape Town', null, null, null];
        yield '2027-08-02, Reykjavik' => ['2027-08-02', 'Reykjavik', SolarEclipseKind::Partial, '08:59:06', 0.1311];
        yield '2026-08-12, Montreal' => ['2026-08-12', 'Montreal', SolarEclipseKind::Partial, '17:45:37', 0.2923];
        yield '2026-08-12, Quebec' => ['2026-08-12', 'Quebec', SolarEclipseKind::Partial, '17:46:25', 0.3519];
        yield '2026-08-12, Paris' => ['2026-08-12', 'Paris', SolarEclipseKind::Partial, '18:17:19', 0.9308];
        yield '2026-08-12, Burgos' => ['2026-08-12', 'Burgos', SolarEclipseKind::Total, '18:29:13', 1.0331];
        yield '2026-08-12, Santiago' => ['2026-08-12', 'Santiago', null, null, null];
        yield '2026-08-12, Reykjavik' => ['2026-08-12', 'Reykjavik', SolarEclipseKind::Total, '17:48:43', 1.0383];
        yield '2023-10-14, Montreal' => ['2023-10-14', 'Montreal', SolarEclipseKind::Partial, '17:17:50', 0.2851];
        yield '2023-10-14, Paris' => ['2023-10-14', 'Paris', null, null, null];
        yield '2023-10-14, Buenos Aires' => ['2023-10-14', 'Buenos Aires', SolarEclipseKind::Partial, '19:43:44', 0.1345];
        yield '2023-10-14, Albuquerque' => ['2023-10-14', 'Albuquerque', SolarEclipseKind::Annular, '16:36:55', 0.9465];
        yield '2025-03-29, Montreal' => ['2025-03-29', 'Montreal', SolarEclipseKind::Partial, '10:39:43', 0.6144];
        yield '2025-03-29, Quebec' => ['2025-03-29', 'Quebec', SolarEclipseKind::Partial, '10:29:31', 0.8171];
        yield '2025-03-29, Paris' => ['2025-03-29', 'Paris', SolarEclipseKind::Partial, '11:01:55', 0.3467];
        yield '2025-03-29, Santiago' => ['2025-03-29', 'Santiago', null, null, null];
        yield '2020-12-14, Montreal' => ['2020-12-14', 'Montreal', null, null, null];
        yield '2020-12-14, Santiago' => ['2020-12-14', 'Santiago', SolarEclipseKind::Partial, '16:01:14', 0.8269];
        yield '2020-12-14, Sydney' => ['2020-12-14', 'Sydney', null, null, null];
        yield '2020-12-14, Cape Town' => ['2020-12-14', 'Cape Town', SolarEclipseKind::Partial, '17:43:32', 0.6735];
    }

    #[DataProvider('solarEclipses')]
    public function testASolarEclipseFromAPlace(string $day, string $place, ?SolarEclipseKind $kind, ?string $at, ?float $magnitude): void
    {
        $view = EclipseViews::of($this->solar($day), $this->place($place));

        self::assertSame($kind, $view?->kind);

        if ($view instanceof EclipseView) {
            self::assertEqualsWithDelta(new DateTimeImmutable($day.' '.$at.' UTC')->getTimestamp(), $view->at->getTimestamp(), 60);
            self::assertEqualsWithDelta($magnitude, $view->magnitude, 0.01);
        }
    }

    /**
     * What each place sees, computed from the elements of NASA's Lunar Eclipse Explorer — the instants of the phases,
     * the Moon's position and parallax —: the deepest phase with the Moon up, and when.
     *
     * @see https://eclipse.gsfc.nasa.gov/JLEX/JLEX-index.html, its elements in https://eclipse.gsfc.nasa.gov/JLEX/LE2001.js
     *
     * @return iterable<string, array{string, string, LunarEclipseKind|null, string|null}>
     */
    public static function lunarEclipses(): iterable
    {
        yield '2025-03-14, Montreal' => ['2025-03-14', 'Montreal', LunarEclipseKind::Total, '06:58:42'];
        yield '2025-03-14, Paris' => ['2025-03-14', 'Paris', LunarEclipseKind::Partial, '06:11:12'];
        yield '2025-03-14, Sydney' => ['2025-03-14', 'Sydney', LunarEclipseKind::Partial, '08:14:12'];
        yield '2025-03-14, Cape Town' => ['2025-03-14', 'Cape Town', LunarEclipseKind::Penumbral, '04:43:12'];
        yield '2025-03-14, Tokyo' => ['2025-03-14', 'Tokyo', LunarEclipseKind::Penumbral, '08:48:12'];
        yield '2025-03-14, Tromso' => ['2025-03-14', 'Tromso', LunarEclipseKind::Partial, '05:23:12'];
        yield '2025-09-07, Montreal' => ['2025-09-07', 'Montreal', null, null];
        yield '2025-09-07, Sydney' => ['2025-09-07', 'Sydney', LunarEclipseKind::Total, '18:11:43'];
        yield '2025-09-07, Santiago' => ['2025-09-07', 'Santiago', null, null];
        yield '2025-09-07, Tromso' => ['2025-09-07', 'Tromso', LunarEclipseKind::Total, '18:11:43'];
        yield '2026-03-03, Montreal' => ['2026-03-03', 'Montreal', LunarEclipseKind::Total, '11:30:37'];
        yield '2026-03-03, Paris' => ['2026-03-03', 'Paris', null, null];
        yield '2026-03-03, Sydney' => ['2026-03-03', 'Sydney', LunarEclipseKind::Total, '11:33:37'];
        yield '2026-03-03, Santiago' => ['2026-03-03', 'Santiago', LunarEclipseKind::Partial, '10:33:37'];
        yield '2027-07-18, Montreal' => ['2027-07-18', 'Montreal', null, null];
        yield '2027-07-18, Paris' => ['2027-07-18', 'Paris', null, null];
        yield '2027-07-18, Sydney' => ['2027-07-18', 'Sydney', LunarEclipseKind::Penumbral, '16:02:53'];
        yield '2027-07-18, Cape Town' => ['2027-07-18', 'Cape Town', LunarEclipseKind::Penumbral, '16:02:53'];
        yield '2027-08-17, Montreal' => ['2027-08-17', 'Montreal', LunarEclipseKind::Penumbral, '07:13:43'];
        yield '2027-08-17, Paris' => ['2027-08-17', 'Paris', null, null];
        yield '2027-08-17, Sydney' => ['2027-08-17', 'Sydney', LunarEclipseKind::Penumbral, '07:24:43'];
        yield '2027-08-17, Santiago' => ['2027-08-17', 'Santiago', LunarEclipseKind::Penumbral, '07:13:43'];
    }

    #[DataProvider('lunarEclipses')]
    public function testALunarEclipseFromAPlace(string $day, string $place, ?LunarEclipseKind $kind, ?string $at): void
    {
        $view = EclipseViews::of($this->lunar($day), $this->place($place));

        self::assertSame($kind, $view?->kind);
        self::assertNull($view?->magnitude);

        if ($view instanceof EclipseView) {
            self::assertEqualsWithDelta(new DateTimeImmutable($day.' '.$at.' UTC')->getTimestamp(), $view->at->getTimestamp(), 120);
        }
    }

    /**
     * A region sees an eclipse as soon as one of its places does, and as the one that sees it best: total before
     * partial, then the greater magnitude, then the first given.
     */
    public function testARegion(): void
    {
        $total = $this->solar('2024-04-08');
        [$montreal, $quebec, $toronto, $paris] = array_map($this->place(...), ['Montreal', 'Quebec', 'Toronto', 'Paris']);

        self::assertNull(EclipseViews::of($total));
        self::assertNull(EclipseViews::of($total, $paris));
        self::assertSame($quebec, EclipseViews::of($total, $paris, $quebec)?->place);
        self::assertSame($montreal, EclipseViews::of($total, $quebec, $montreal, $toronto)?->place);
        self::assertSame($toronto, EclipseViews::of($total, $quebec, $toronto)?->place);
        self::assertSame($toronto, EclipseViews::of($total, $toronto, $quebec)?->place);

        // An annular eclipse, magnitude 0.943 where its path begins, before a partial one of 0.950 beside its middle.
        $annular = EclipseViews::of($this->solar('2023-10-14'), new Place(19.1, -88.3, new DateTimeZone('UTC')), new Place(43.4, -124.2, new DateTimeZone('UTC')));
        self::assertSame(SolarEclipseKind::Annular, $annular?->kind);
        self::assertLessThan(0.945, $annular->magnitude);

        // The Moon sets on Paris before the totality of 2025 March 14, and on Cape Town before the partial phase.
        $moon = $this->lunar('2025-03-14');
        $capeTown = $this->place('Cape Town');
        self::assertSame($montreal, EclipseViews::of($moon, $capeTown, $paris, $montreal, $quebec)?->place);
        self::assertSame($paris, EclipseViews::of($moon, $capeTown, $paris)?->place);
        self::assertSame($paris, EclipseViews::of($moon, $paris, $capeTown)?->place);
    }

    /**
     * A phase holds its first and its last instant, and an eclipse is looked at up to its last.
     */
    public function testTheInstantsThatBoundAPhase(): void
    {
        $at = new DateTimeImmutable('2025-03-14 06:58:42 UTC');
        $view = fn (?array $partial, ?array $total): ?EclipseView => EclipseViews::of(new LunarEclipse($at, LunarEclipseKind::Total, 0.0, 2.5, 1.5, [$at, $at], $partial, $total), $this->place('Montreal'));

        self::assertSame(LunarEclipseKind::Penumbral, $view(null, null)?->kind);
        self::assertSame(LunarEclipseKind::Partial, $view([$at, $at], null)?->kind);
        self::assertSame(LunarEclipseKind::Total, $view([$at, $at], [$at, $at])?->kind);
    }

    public function testTheInstantIsInTheTimeZoneOfThePlace(): void
    {
        $montreal = new Place(45.5017, -73.5673, new DateTimeZone('America/Toronto'));

        self::assertSame('2024-04-08 15 America/Toronto', EclipseViews::of($this->solar('2024-04-08'), $montreal)?->at->format('Y-m-d H e'));
        self::assertSame('2025-03-14 02 America/Toronto', EclipseViews::of($this->lunar('2025-03-14'), $montreal)?->at->format('Y-m-d H e'));
    }

    private function solar(string $day): SolarEclipse
    {
        $from = new DateTimeImmutable($day.' UTC');

        return Eclipses::solar($from, $from->modify('+1 day'))[0];
    }

    private function lunar(string $day): LunarEclipse
    {
        $from = new DateTimeImmutable($day.' UTC');

        return Eclipses::lunar($from, $from->modify('+1 day'))[0];
    }

    private function place(string $name): Place
    {
        return new Place(self::PLACES[$name][0], self::PLACES[$name][1], new DateTimeZone('UTC'));
    }
}
