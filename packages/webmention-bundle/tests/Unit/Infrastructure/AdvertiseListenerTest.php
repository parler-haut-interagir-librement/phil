<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Infrastructure;

use Phil\WebmentionBundle\Application\HostTargetPolicy;
use Phil\WebmentionBundle\Infrastructure\Http\AdvertiseListener;
use Phil\WebmentionBundle\Infrastructure\Http\ReceiveController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(AdvertiseListener::class)]
final class AdvertiseListenerTest extends TestCase
{
    private function respond(Response $response, string $uri = 'https://example.com/post', int $type = HttpKernelInterface::MAIN_REQUEST): Response
    {
        $routes = new RouteCollection();
        $routes->add(ReceiveController::ROUTE, new Route('/webmention/'));

        $listener = new AdvertiseListener(new HostTargetPolicy(['example.com', 'localhost']), new UrlGenerator($routes, RequestContext::fromUri('https://example.com/')));

        $kernel = self::createStub(HttpKernelInterface::class);
        $listener(new ResponseEvent($kernel, Request::create($uri), $type, $response));

        return $response;
    }

    /**
     * @param array<string, string> $headers
     */
    private function html(int $status = 200, array $headers = []): Response
    {
        return new Response('<p>x</p>', $status, ['Content-Type' => 'text/html; charset=UTF-8', ...$headers]);
    }

    public function testAnHtmlPageNamesTheEndpoint(): void
    {
        self::assertSame(['<https://example.com/webmention/>; rel="webmention"'], $this->respond($this->html())->headers->all('link'));
    }

    public function testALocalPageNamesTheEndpoint(): void
    {
        self::assertCount(1, $this->respond(self::html(), 'http://localhost:8000/post')->headers->all('link'));
    }

    public function testAnotherLinkIsKept(): void
    {
        self::assertSame(['</style.css>; rel="preload"', '<https://example.com/webmention/>; rel="webmention"'], $this->respond($this->html(headers: ['Link' => '</style.css>; rel="preload"']))->headers->all('link'));
    }

    #[TestWith(['<https://elsewhere.example/>; rel="webmention"'])]
    #[TestWith(['<https://elsewhere.example/>; rel="me WebMention"'])]
    #[TestWith(['<https://elsewhere.example/>; rel=webmention'])]
    public function testAnEndpointAlreadyNamedIsKept(string $link): void
    {
        self::assertSame([$link], $this->respond($this->html(headers: ['Link' => $link]))->headers->all('link'));
    }

    public function testAnEndpointLikeWordIsNotAnEndpoint(): void
    {
        self::assertCount(2, $this->respond($this->html(headers: ['Link' => '<https://elsewhere.example/>; rel="webmentions"']))->headers->all('link'));
        self::assertCount(2, $this->respond($this->html(headers: ['Link' => '<https://elsewhere.example/webmention>; rel="me"']))->headers->all('link'));
    }

    public function testOnlyTheMainSuccessfulHtmlPagesOfTheHostsAreAdvertised(): void
    {
        self::assertSame([], $this->respond($this->html(404))->headers->all('link'));
        self::assertSame([], $this->respond(new Response('{}', Response::HTTP_OK, ['Content-Type' => 'application/json']))->headers->all('link'));
        self::assertSame([], $this->respond(new Response('x'))->headers->all('link'));
        self::assertSame([], $this->respond($this->html(), type: HttpKernelInterface::SUB_REQUEST)->headers->all('link'));
        self::assertSame([], $this->respond($this->html(), 'https://other.example/post')->headers->all('link'));
        self::assertSame([], $this->respond($this->html(), 'http://10.0.0.1/post')->headers->all('link'));
    }
}
