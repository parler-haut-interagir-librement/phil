<?php

declare(strict_types=1);

namespace Phil\GeoBundle\Tests\Unit\Infrastructure;

use Locale;
use Override;
use Phil\Geo\Coordinates;
use Phil\Geo\Distance;
use Phil\Geo\Geocoding\IpLocator;
use Phil\Geo\Geocoding\Place;
use Phil\Geo\Privacy\CellGrid;
use Phil\GeoBundle\Infrastructure\Http\VisitorCountry;
use Phil\GeoBundle\Infrastructure\Twig\GeoExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\LocaleSwitcher;

#[CoversClass(GeoExtension::class)]
#[UsesClass(VisitorCountry::class)]
final class GeoExtensionTest extends TestCase
{
    private string $locale;

    #[Override]
    protected function setUp(): void
    {
        $this->locale = Locale::getDefault();
        Locale::setDefault('fr_CA');
    }

    #[Override]
    protected function tearDown(): void
    {
        Locale::setDefault($this->locale);
    }

    public function testADistanceIsComputedBetweenTwoPositions(): void
    {
        $extension = new GeoExtension();
        $montreal = Coordinates::of(45.5017, -73.5673);
        $quebec = Coordinates::of(46.8139, -71.208);

        self::assertEqualsWithDelta(233_029.3, $extension->distance($montreal, $quebec)?->meters, 0.1);
        self::assertNull($extension->distance(null, $quebec));
        self::assertNull($extension->distance($montreal, null));
    }

    public function testADistanceIsWrittenForPeople(): void
    {
        $extension = new GeoExtension();

        self::assertSame('850 m', $extension->formatDistance(Distance::meters(849.6)));
        self::assertSame('999 m', $extension->formatDistance(Distance::meters(999.4)));
        self::assertSame('1 km', $extension->formatDistance(Distance::meters(1_000)));
        self::assertSame('1 km', $extension->formatDistance(Distance::meters(999.6), 'en'));
        self::assertSame('1 km', $extension->formatDistance(Distance::meters(999.5), 'en'));
        self::assertSame('12,3 km', $extension->formatDistance(Distance::meters(12_345)));
        self::assertSame('12.3 km', $extension->formatDistance(Distance::meters(12_345), 'en'));
        self::assertSame('0.5 mi', $extension->formatDistance(Distance::miles(0.5), 'en', 'imperial'));
        self::assertSame('7.7 mi', $extension->formatDistance(Distance::kilometers(12.345), 'en', 'imperial'));
        self::assertSame('', $extension->formatDistance(null));
    }

    /**
     * The formatter of a locale is kept, and the default locale is the one of the moment.
     */
    public function testEachLocaleKeepsItsOwnFormatter(): void
    {
        $extension = new GeoExtension();

        self::assertSame('12,3 km', $extension->formatDistance(Distance::meters(12_345)));
        Locale::setDefault('en_US');
        self::assertSame('12.3 km', $extension->formatDistance(Distance::meters(12_345)));
        self::assertSame('1,234.6 km', $extension->formatDistance(Distance::meters(1_234_567)));
        self::assertSame('12,3 km', $extension->formatDistance(Distance::meters(12_345), 'fr_CA'));
        self::assertSame('12.3 km', $extension->formatDistance(Distance::meters(12_345)));
    }

    public function testAPlaceCarriesItsTargetAndItsPosition(): void
    {
        $extension = new GeoExtension();
        $place = Coordinates::of(45.5016891, -73.5672562);

        self::assertSame('data-phil--geo-bundle--distance-sort-target="item" data-latitude="45.5016891" data-longitude="-73.5672562"', $extension->attributes($place));
        self::assertSame('data-phil--geo-bundle--distance-sort-target="item" data-latitude="45.5" data-longitude="-73.57"', $extension->attributes($place, 2));
        self::assertSame('data-phil--geo-bundle--distance-sort-target="item"', $extension->attributes(null));
        self::assertSame('phil--geo-bundle--distance-sort', GeoExtension::CONTROLLER);
    }

    public function testAPositionIsBlurredToTheMiddleOfItsCell(): void
    {
        $extension = new GeoExtension();
        $home = Coordinates::of(45.5017, -73.5673);
        $blurred = $extension->blur($home, 1000);

        self::assertInstanceOf(Coordinates::class, $blurred);
        self::assertTrue($blurred->equals(CellGrid::of(Distance::kilometers(1))->blur($home)));
        self::assertEquals($blurred, $extension->blur(Coordinates::of(45.5018, -73.5672), 1000));
        self::assertFalse($blurred->equals($home));
        self::assertNull($extension->blur(null, 1000));
    }

    public function testTheVisitorsCountryNeedsALocator(): void
    {
        self::assertNull(new GeoExtension()->visitorCountry());

        $requests = new RequestStack([Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.7'])]);
        $locator = new class implements IpLocator {
            public function locate(string $ip): Place
            {
                return new Place(Coordinates::of(48.85, 2.35), 'test', countryCode: 'FR');
            }
        };

        self::assertSame('FR', new GeoExtension(null, new VisitorCountry($locator, $requests))->visitorCountry());
    }

    public function testAPositionIsGeoCoordinates(): void
    {
        self::assertSame(['@type' => 'GeoCoordinates', 'latitude' => 45.5, 'longitude' => -73.5], new GeoExtension()->schema(Coordinates::of(45.5, -73.5)));
        self::assertNull(new GeoExtension()->schema(null));
    }

    public function testTheFormattersOfSixtyFourLocalesAreKeptThenBuiltAgain(): void
    {
        $extension = new GeoExtension();
        $distance = Distance::meters(850);
        $formatters = new ReflectionProperty(GeoExtension::class, 'formatters');
        $locales = array_map(static fn (int $number): string => 'en_'.$number, range(1, 64));

        foreach ($locales as $locale) {
            $extension->formatDistance($distance, $locale);
        }

        self::assertSame($locales, array_keys((array) $formatters->getValue($extension)));

        $first = ((array) $formatters->getValue($extension))['en_1'];
        self::assertSame('850 m', $extension->formatDistance($distance, 'en_1'));
        self::assertSame($first, ((array) $formatters->getValue($extension))['en_1']);
        self::assertCount(64, (array) $formatters->getValue($extension));

        self::assertSame('850 m', $extension->formatDistance($distance, 'en_65'));
        self::assertSame(['en_65'], array_keys((array) $formatters->getValue($extension)));
    }

    /**
     * A page in `fr`, then a sub-request in `de`: the sub-request sets PHP's default locale and leaves it there, while
     * the `LocaleSwitcher` is back to the page's locale.
     */
    public function testThePageKeepsItsLocaleAfterASubRequestInAnother(): void
    {
        $page = new LocaleSwitcher('fr', []);
        Request::create('/fragment')->setLocale('de');
        self::assertSame('de', Locale::getDefault());

        $extension = new GeoExtension($page);

        self::assertSame("1\u{202F}234,6 km", $extension->formatDistance(Distance::meters(1_234_567)));
        self::assertSame('1,234.6 km', $extension->formatDistance(Distance::meters(1_234_567), 'en'));
    }
}
