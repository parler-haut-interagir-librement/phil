<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Infrastructure;

use Phil\ShareLinksBundle\Infrastructure\Http\SharedPageHeaders;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

#[CoversClass(SharedPageHeaders::class)]
final class SharedPageHeadersTest extends TestCase
{
    public function testTheBundlesRoutesAreKeptOutOfCachesAndSearchEngines(): void
    {
        $response = new Response('page', headers: ['Cache-Control' => 'public, max-age=3600']);

        new SharedPageHeaders()->onResponse($this->event('phil_share_links_open', $response));

        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        self::assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
    }

    #[TestWith(['app_page'])]
    #[TestWith(['app_phil_share_links_open'])]
    #[TestWith([null])]
    #[TestWith([42])]
    public function testOtherRoutesAreLeftAlone(mixed $route): void
    {
        $response = new Response('page');

        new SharedPageHeaders()->onResponse($this->event($route, $response));

        self::assertFalse($response->headers->has('Referrer-Policy'));
        self::assertFalse($response->headers->has('X-Robots-Tag'));
    }

    private function event(mixed $route, Response $response): ResponseEvent
    {
        $request = new Request();
        $request->attributes->set('_route', $route);

        return new ResponseEvent(self::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $response);
    }
}
