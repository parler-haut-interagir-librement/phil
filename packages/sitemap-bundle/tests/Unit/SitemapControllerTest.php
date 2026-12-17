<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Tests\Unit;

use DateTimeImmutable;
use Phil\Sitemap\InvalidSitemap;
use Phil\Sitemap\Url;
use Phil\Sitemap\UrlContainer;
use Phil\Sitemap\UrlProvider;
use Phil\Sitemap\XmlWriter;
use Phil\SitemapBundle\Infrastructure\Http\SitemapController;
use Phil\SitemapBundle\Infrastructure\Sitemaps;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[CoversClass(SitemapController::class)]
final class SitemapControllerTest extends TestCase
{
    /**
     * The latest `lastmod` of the pages, wherever it is in the file, is the file's own.
     */
    public function testTheLatestLastmodIsTheFilesOwn(): void
    {
        $response = $this->file(3600);

        self::assertSame('Wed, 04 Nov 2026 12:00:00 GMT', $response->headers->get('Last-Modified'));
        self::assertSame(['public', 3600], [$response->headers->hasCacheControlDirective('public') ? 'public' : 'private', $response->getMaxAge()]);
    }

    public function testAMaxAgeOfZeroKeepsTheFileInNoCache(): void
    {
        $response = $this->file(0);

        self::assertFalse($response->headers->hasCacheControlDirective('public'));
        self::assertNull($response->getMaxAge());
    }

    public function testTheFileIsXmlWithAHashOfItsContentAsETag(): void
    {
        $response = $this->file(0);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/xml; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertSame('"'.hash('xxh128', (string) $response->getContent()).'"', $response->getEtag());
    }

    public function testARequestThatHoldsTheFileIsANotModified(): void
    {
        $etag = (string) $this->file(0)->getEtag();
        $request = Request::create('/sitemap.news.xml');
        $request->headers->set('If-None-Match', $etag);

        $response = $this->file(0, $request);

        self::assertSame(Response::HTTP_NOT_MODIFIED, $response->getStatusCode());
        self::assertSame('', $response->getContent());
    }

    public function testAnIndexOnLocalhostIsServedOnlyWhenAllowed(): void
    {
        $pages = new class implements UrlProvider {
            public function provide(UrlContainer $urls, ?string $section): void
            {
                $urls->add(new Url('https://example.com/a'), 'news');
            }
        };
        $router = self::createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => \sprintf('http://localhost/sitemap.%s.xml', \is_string($parameters['name'] ?? null) ? $parameters['name'] : ''));

        try {
            new SitemapController(new Sitemaps([$pages]), $router, 50000, 0)->index(Request::create('/sitemap.xml'));
            self::fail('An index on localhost was served.');
        } catch (InvalidSitemap) {
        }

        self::assertStringContainsString('<loc>http://localhost/sitemap.news.xml</loc>', (string) new SitemapController(new Sitemaps([$pages]), $router, 50000, 0, true)->index(Request::create('/sitemap.xml'))->getContent());
    }

    /**
     * A file served stays under the bytes given: the index names every part, and each part is served.
     */
    public function testAFileIsCutAtItsBytes(): void
    {
        $pages = new class implements UrlProvider {
            public function provide(UrlContainer $urls, ?string $section): void
            {
                foreach (range(1, 3) as $number) {
                    $urls->add(new Url('https://example.com/'.str_repeat('a', 1000).$number), 'news');
                }
            }
        };
        $router = self::createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => \sprintf('https://example.com/sitemap.%s.xml', \is_string($parameters['name'] ?? null) ? $parameters['name'] : ''));
        $maxBytes = \strlen(XmlWriter::urlset([new Url('https://example.com/'.str_repeat('a', 1000).'1')])) + 100;
        $controller = new SitemapController(new Sitemaps([$pages]), $router, 50000, 0, false, $maxBytes);

        $index = (string) $controller->index(Request::create('/sitemap.xml'))->getContent();

        foreach (['news_0', 'news_1', 'news_2'] as $part) {
            self::assertStringContainsString('<loc>https://example.com/sitemap.'.$part.'.xml</loc>', $index);
            $file = (string) $controller->file(Request::create('/sitemap.'.$part.'.xml'), $part)->getContent();
            self::assertLessThanOrEqual($maxBytes, \strlen($file));
            self::assertSame(1, substr_count($file, '<url>'));
        }
    }

    public function testAPartTheSectionDoesNotHaveIsNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('The sitemap has no file "news_3".');

        $this->file(0, name: 'news_3');
    }

    private function file(int $maxAge, ?Request $request = null, string $name = 'news'): Response
    {
        $pages = new class implements UrlProvider {
            public function provide(UrlContainer $urls, ?string $section): void
            {
                $urls->add(new Url('https://example.com/b', new DateTimeImmutable('2026-11-02 12:00 UTC')), 'news');
                $urls->add(new Url('https://example.com/c', new DateTimeImmutable('2026-11-04 08:00 -04:00')), 'news');
                $urls->add(new Url('https://example.com/d'), 'news');
                $urls->add(new Url('https://example.com/a', new DateTimeImmutable('2026-11-01 12:00 UTC')), 'news');
            }
        };

        $controller = new SitemapController(new Sitemaps([$pages]), self::createStub(UrlGeneratorInterface::class), 50000, $maxAge);

        return $controller->file($request ?? Request::create('/sitemap.news.xml'), $name);
    }
}
