<?php

declare(strict_types=1);

namespace Phil\OpenBadgesBundle\Tests\Unit;

use Phil\OpenBadgesBundle\Infrastructure\Routing\PublicOrigin;
use Phil\OpenBadgesBundle\Infrastructure\Routing\StatusListUrls;
use Phil\Url\Exception\InvalidUrl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(PublicOrigin::class)]
#[CoversClass(StatusListUrls::class)]
final class PublicOriginTest extends TestCase
{
    private const string ISSUER = 'https://example.org/open-badges/issuer';

    /**
     * @return iterable<string, array{string, string|null, string}>
     */
    public static function origins(): iterable
    {
        yield "the issuer's" => [self::ISSUER, null, 'https://example.org/app/fr/status/main'];
        yield "the issuer's, for an empty variable" => [self::ISSUER, '', 'https://example.org/app/fr/status/main'];
        yield "the issuer's port" => ['https://example.org:8443/issuer', null, 'https://example.org:8443/app/fr/status/main'];
        yield 'the one configured' => [self::ISSUER, 'https://badges.example.org', 'https://badges.example.org/app/fr/status/main'];
        yield 'a trailing slash' => [self::ISSUER, 'https://badges.example.org/', 'https://badges.example.org/app/fr/status/main'];
        yield 'http' => [self::ISSUER, 'http://badges.example.org', 'http://badges.example.org/app/fr/status/main'];
        yield 'http with a port' => [self::ISSUER, 'http://badges.example.org:8080', 'http://badges.example.org:8080/app/fr/status/main'];
    }

    #[DataProvider('origins')]
    public function testTheAddressIsOnTheCanonicalOriginWhateverTheHostOfTheRequest(string $issuer, ?string $origin, string $expected): void
    {
        $context = $this->foreign();
        $router = $this->router($context);

        self::assertSame($expected, new PublicOrigin($router, $issuer, $origin)->url(StatusListUrls::ROUTE, ['list' => 'main']));
        self::assertSame($context, $router->getContext());
    }

    public function testTheContextOfTheRequestIsGivenBackWhenTheAddressCannotBeGenerated(): void
    {
        $context = $this->foreign();
        $router = $this->router($context);

        try {
            new PublicOrigin($router, self::ISSUER)->url(StatusListUrls::ROUTE, ['list' => '-bad']);
            self::fail('The list is not one of the route.');
        } catch (InvalidParameterException) {
            self::assertSame($context, $router->getContext());
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        $shape = 'phil_open_badges.public_origin: an origin is a scheme, a host and a port, without path, query or fragment, such as https://example.org.';

        yield 'a path' => ['https://example.org/badges', $shape];
        yield 'a query' => ['https://example.org/?a=1', $shape];
        yield 'a fragment' => ['https://example.org/#top', $shape];
        yield 'no web address' => ['example.org', 'phil_open_badges.public_origin: '];
        yield 'localhost' => ['https://localhost', 'phil_open_badges.public_origin: '];
    }

    #[DataProvider('refused')]
    public function testWhatIsNoOriginIsRefused(string $origin, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        new PublicOrigin($this->router($this->foreign()), self::ISSUER, $origin)->url(StatusListUrls::ROUTE, ['list' => 'main']);
    }

    public function testLocalhostIsAnOriginWhenAllowed(): void
    {
        $router = $this->router($this->foreign());

        self::assertSame('http://localhost:8000/app/fr/status/main', new PublicOrigin($router, self::ISSUER, 'http://localhost:8000', true)->url(StatusListUrls::ROUTE, ['list' => 'main']));
        self::assertSame('https://localhost/app/fr/status/main', new PublicOrigin($router, 'https://localhost/issuer', null, true)->url(StatusListUrls::ROUTE, ['list' => 'main']));
    }

    public function testAListIsWrittenAtTheCanonicalAddressAndReadAtTheAddressOfTheRequestToo(): void
    {
        $router = $this->router($this->foreign());
        $urls = new StatusListUrls($router, origin: new PublicOrigin($router, self::ISSUER));

        self::assertSame('https://example.org/app/fr/status/main', $urls->url('main'));
        self::assertSame('https://example.org/app/fr/status/main', $urls->entry('main', 3)->statusListCredential);
        self::assertSame('main', $urls->listOf('https://example.org/app/fr/status/main'));
        self::assertSame('main', $urls->listOf('http://attacker.example:81/app/fr/status/main'));
        self::assertNull($urls->listOf('https://other.example/app/fr/status/main'));
    }

    public function testARouteBoundToTheOtherSchemeTakesItsStandardPort(): void
    {
        $router = $this->router($this->foreign());

        self::assertSame('https://badges.example.org/app/secure', new PublicOrigin($router, self::ISSUER, 'http://badges.example.org:8080')->url('secure', []));
        self::assertSame('http://badges.example.org/app/plain', new PublicOrigin($router, self::ISSUER, 'https://badges.example.org:8443')->url('plain', []));
    }

    public function testAnOriginIsReadBeforeTheFirstAddress(): void
    {
        self::assertNull(PublicOrigin::read(null, false));
        self::assertNull(PublicOrigin::read('', false));
        self::assertSame('localhost', PublicOrigin::read('http://localhost:8000', true)?->host);

        try {
            PublicOrigin::read('http://localhost:8000', false);
            self::fail('Localhost is refused.');
        } catch (InvalidConfigurationException $invalidConfigurationException) {
            self::assertSame(0, $invalidConfigurationException->getCode());
            self::assertInstanceOf(InvalidUrl::class, $invalidConfigurationException->getPrevious());
        }
    }

    private function foreign(): RequestContext
    {
        return new RequestContext('/app', 'POST', 'attacker.example', 'http', 81, 444)->setParameters(['_locale' => 'fr']);
    }

    private function router(RequestContext $context): UrlGenerator
    {
        $routes = new RouteCollection();
        $routes->add(StatusListUrls::ROUTE, new Route('/{_locale}/status/{list}', requirements: ['list' => StatusListUrls::LIST]));
        $routes->add('secure', new Route('/secure', schemes: ['https']));
        $routes->add('plain', new Route('/plain', schemes: ['http']));

        return new UrlGenerator($routes, $context);
    }
}
