<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Tests\Unit;

use Phil\SitemapBundle\Infrastructure\Http\RobotsController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[CoversClass(RobotsController::class)]
final class RobotsControllerTest extends TestCase
{
    public function testTheGroupsThenTheSitemapOfTheHostAsked(): void
    {
        $router = self::createMock(UrlGeneratorInterface::class);
        $router->expects($this->once())->method('generate')->with('phil_sitemap_index', [], UrlGeneratorInterface::ABSOLUTE_URL)->willReturn('https://boutique.example.ca/sitemap.xml');
        $groups = [
            ['user_agents' => ['*', 'Googlebot-Image'], 'allow' => ['/admin/public'], 'disallow' => ['/admin', '*.pdf$']],
            ['user_agents' => ['GPTBot'], 'allow' => [], 'disallow' => []],
            ['user_agents' => ['Bingbot'], 'allow' => ['/'], 'disallow' => []],
        ];

        $response = new RobotsController($router, $groups, 3600)(Request::create('https://boutique.example.ca/robots.txt'));

        self::assertSame(<<<'TXT'
            User-agent: *
            User-agent: Googlebot-Image
            Allow: /admin/public
            Disallow: /admin
            Disallow: *.pdf$

            User-agent: GPTBot
            Disallow:

            User-agent: Bingbot
            Allow: /

            Sitemap: https://boutique.example.ca/sitemap.xml

            TXT, $response->getContent());
        self::assertSame('phil_sitemap_robots', RobotsController::ROUTE);
        self::assertSame(['text/plain; charset=UTF-8', true, 3600], [$response->headers->get('Content-Type'), $response->headers->hasCacheControlDirective('public'), $response->getMaxAge()]);
    }

    /**
     * Without the routes of the sitemap, the line names the dumped index at the root of the host asked.
     */
    public function testWithoutTheServedSitemapTheDumpedOneIsAnnounced(): void
    {
        $router = self::createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willThrowException(new RouteNotFoundException('No route.'));

        $response = new RobotsController($router, [], 0)(Request::create('http://shop.example.com:8080/robots.txt'));

        self::assertSame("Sitemap: http://shop.example.com:8080/sitemap.xml\n", $response->getContent());
        self::assertSame([false, null], [$response->headers->hasCacheControlDirective('public'), $response->getMaxAge()]);
    }

    public function testTheBasePathOfTheApplicationIsKept(): void
    {
        $router = self::createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willThrowException(new RouteNotFoundException('No route.'));
        $request = Request::create('https://example.com/shop/robots.txt', server: ['SCRIPT_FILENAME' => '/var/www/shop/index.php', 'SCRIPT_NAME' => '/shop/index.php', 'PHP_SELF' => '/shop/index.php']);

        self::assertSame("Sitemap: https://example.com/shop/sitemap.xml\n", new RobotsController($router, [], 0)($request)->getContent());
    }
}
