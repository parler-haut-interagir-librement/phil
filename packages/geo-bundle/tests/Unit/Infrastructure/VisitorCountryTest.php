<?php

declare(strict_types=1);

namespace Phil\GeoBundle\Tests\Unit\Infrastructure;

use Phil\Geo\Coordinates;
use Phil\Geo\Exception\GeocodingFailed;
use Phil\Geo\Geocoding\IpLocator;
use Phil\Geo\Geocoding\Place;
use Phil\GeoBundle\Infrastructure\Http\VisitorCountry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

#[CoversClass(VisitorCountry::class)]
final class VisitorCountryTest extends TestCase
{
    public function testTheCountryOfTheAddressIsAskedOncePerRequest(): void
    {
        $locator = new class implements IpLocator {
            /** @var list<string> */
            public array $asked = [];

            public function locate(string $ip): Place
            {
                $this->asked[] = $ip;

                return new Place(Coordinates::of(45.5, -73.6), 'test', countryCode: 'ca');
            }
        };
        $request = Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.7']);
        $requests = new RequestStack([$request]);
        $country = new VisitorCountry($locator, $requests);

        self::assertSame('CA', $country->current());
        self::assertSame('CA', $country->of($request));
        self::assertSame(['203.0.113.7'], $locator->asked);
        self::assertSame('CA', $request->attributes->get(VisitorCountry::ATTRIBUTE));
        self::assertSame('_phil_geo_visitor_country', VisitorCountry::ATTRIBUTE);
    }

    public function testAnUnknownAddressOrAFailingLocatorGivesNoCountryAndIsNotAskedAgain(): void
    {
        $locator = new class implements IpLocator {
            public int $calls = 0;

            public function locate(string $ip): ?Place
            {
                ++$this->calls;

                if ('192.0.2.1' === $ip) {
                    throw GeocodingFailed::because('test', 'The locator is down.');
                }

                return null;
            }
        };
        $country = new VisitorCountry($locator, new RequestStack());
        $failing = Request::create('/', server: ['REMOTE_ADDR' => '192.0.2.1']);
        $unknown = Request::create('/', server: ['REMOTE_ADDR' => '198.51.100.1']);
        $noAddress = Request::create('/');
        $noAddress->server->remove('REMOTE_ADDR');

        self::assertNull($country->of($failing));
        self::assertNull($country->of($failing));
        self::assertNull($country->of($unknown));
        self::assertNull($country->of($noAddress));
        self::assertSame(2, $locator->calls);
        self::assertTrue($failing->attributes->has(VisitorCountry::ATTRIBUTE));
        self::assertNull($country->current(), 'Outside a request.');
    }

    public function testAKeptValueThatIsNotACodeIsNull(): void
    {
        $request = Request::create('/');
        $request->attributes->set(VisitorCountry::ATTRIBUTE, 42);

        $locator = new class implements IpLocator {
            public function locate(string $ip): ?Place
            {
                throw GeocodingFailed::because('test', 'Never asked.');
            }
        };

        self::assertNull(new VisitorCountry($locator, new RequestStack())->of($request));
    }
}
