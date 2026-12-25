<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Tests\Unit\Infrastructure\Routing;

use Phil\DigitalDownloadsBundle\Infrastructure\Routing\PublicOrigin;
use Phil\Url\Exception\InvalidUrl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(PublicOrigin::class)]
final class PublicOriginTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null, string}>
     */
    public static function origins(): iterable
    {
        yield 'none' => [null, 'http://attacker.example:81/app/fr/page/abc'];
        yield 'an empty variable' => ['', 'http://attacker.example:81/app/fr/page/abc'];
        yield 'https' => ['https://shop.example.org', 'https://shop.example.org/app/fr/page/abc'];
        yield 'a trailing slash' => ['https://shop.example.org/', 'https://shop.example.org/app/fr/page/abc'];
        yield 'https with a port' => ['https://shop.example.org:8443', 'https://shop.example.org:8443/app/fr/page/abc'];
        yield 'http' => ['http://shop.example.org', 'http://shop.example.org/app/fr/page/abc'];
        yield 'http with a port' => ['http://shop.example.org:8080', 'http://shop.example.org:8080/app/fr/page/abc'];
    }

    #[DataProvider('origins')]
    public function testTheLinkIsOnTheOriginConfigured(?string $origin, string $expected): void
    {
        $context = $this->foreign();
        $router = $this->router($context);

        self::assertSame($expected, new PublicOrigin($router, $origin)->url('page', ['secret' => 'abc']));
        self::assertSame($context, $router->getContext());
    }

    public function testTheContextOfTheRequestIsGivenBackWhenTheLinkCannotBeGenerated(): void
    {
        $context = $this->foreign();
        $router = $this->router($context);

        try {
            new PublicOrigin($router, 'https://shop.example.org')->url('missing', []);
            self::fail('There is no such route.');
        } catch (RouteNotFoundException) {
            self::assertSame($context, $router->getContext());
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        $shape = 'phil_digital_downloads.pages.public_origin: an origin is a scheme, a host and a port, without path, query or fragment, such as https://example.org.';

        yield 'a path' => ['https://example.org/shop', $shape];
        yield 'a query' => ['https://example.org/?a=1', $shape];
        yield 'a fragment' => ['https://example.org/#top', $shape];
        yield 'no web address' => ['example.org', 'phil_digital_downloads.pages.public_origin: '];
        yield 'localhost' => ['https://localhost', 'phil_digital_downloads.pages.public_origin: '];
    }

    #[DataProvider('refused')]
    public function testWhatIsNoOriginIsRefused(string $origin, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        new PublicOrigin($this->router($this->foreign()), $origin)->url('page', ['secret' => 'abc']);
    }

    public function testLocalhostIsAnOriginWhenAllowed(): void
    {
        self::assertSame('http://localhost:8000/app/fr/page/abc', new PublicOrigin($this->router($this->foreign()), 'http://localhost:8000', true)->url('page', ['secret' => 'abc']));
    }

    public function testARouteBoundToTheOtherSchemeTakesItsStandardPort(): void
    {
        $router = $this->router($this->foreign());

        self::assertSame('https://shop.example.org/app/secure', new PublicOrigin($router, 'http://shop.example.org:8080')->url('secure', []));
        self::assertSame('http://shop.example.org/app/plain', new PublicOrigin($router, 'https://shop.example.org:8443')->url('plain', []));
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
        $routes->add('page', new Route('/{_locale}/page/{secret}'));
        $routes->add('secure', new Route('/secure', schemes: ['https']));
        $routes->add('plain', new Route('/plain', schemes: ['http']));

        return new UrlGenerator($routes, $context);
    }
}
