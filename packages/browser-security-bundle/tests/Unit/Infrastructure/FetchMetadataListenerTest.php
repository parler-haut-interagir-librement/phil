<?php

declare(strict_types=1);

namespace Phil\BrowserSecurityBundle\Tests\Unit\Infrastructure;

use Phil\BrowserSecurityBundle\Application\FetchMetadataPolicy;
use Phil\BrowserSecurityBundle\Application\ProtectionOverride;
use Phil\BrowserSecurityBundle\Application\RequestState;
use Phil\BrowserSecurityBundle\Domain\Enum\FetchMetadataMode;
use Phil\BrowserSecurityBundle\Infrastructure\Http\FetchMetadataListener;
use Phil\BrowserSecurityBundle\Tests\Unit\Fixture\NullKernel;
use Phil\BrowserSecurityBundle\Tests\Unit\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

#[CoversClass(FetchMetadataListener::class)]
final class FetchMetadataListenerTest extends TestCase
{
    public function testAFormPostedFromAnotherSiteIsRefused(): void
    {
        $response = $this->handle(new FetchMetadataListener(), $this->crossSitePost());

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(403, $response->getStatusCode());
        self::assertSame('', $response->getContent());
    }

    public function testALinkFromAnotherSitePasses(): void
    {
        $request = Request::create('https://example.com/article', server: ['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_SEC_FETCH_DEST' => 'document']);

        self::assertNull($this->handle(new FetchMetadataListener(), $request));
    }

    public function testObservingLogsAndLetsThrough(): void
    {
        $logger = new RecordingLogger();
        $request = $this->crossSitePost();
        $request->attributes->set('_route', 'account_delete');

        self::assertNull($this->handle(new FetchMetadataListener(mode: FetchMetadataMode::Observe, logger: $logger), $request));
        self::assertSame([[LogLevel::WARNING, 'A request from another site is not a navigation.', [
            'route' => 'account_delete',
            'method' => 'POST',
            'site' => 'cross-site',
            'mode' => 'navigate',
            'destination' => 'document',
            'action' => 'observe',
        ]]], $logger->records);
    }

    public function testEnforcingLogsToo(): void
    {
        $logger = new RecordingLogger();

        $this->handle(new FetchMetadataListener(logger: $logger), $this->crossSitePost());

        self::assertCount(1, $logger->records);
        self::assertSame('enforce', $logger->records[0][2]['action']);
    }

    public function testAnAllowedRequestLogsNothing(): void
    {
        $logger = new RecordingLogger();

        $this->handle(new FetchMetadataListener(logger: $logger), Request::create('https://example.com/', 'POST', server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']));

        self::assertSame([], $logger->records);
    }

    public function testASubRequestIsLeftAlone(): void
    {
        self::assertNull($this->handle(new FetchMetadataListener(), $this->crossSitePost(), HttpKernelInterface::SUB_REQUEST));
    }

    public function testAnExcludedPathIsLeftAlone(): void
    {
        $listener = new FetchMetadataListener(excludedPaths: ['/api']);

        self::assertNull($this->handle($listener, $this->crossSitePost(path: '/api/items')));
        self::assertNotNull($this->handle($listener, $this->crossSitePost(path: '/account/api')));
    }

    public function testTheSameSiteSettingReachesThePolicy(): void
    {
        $request = Request::create('https://example.com/form', 'POST', server: ['HTTP_SEC_FETCH_SITE' => 'same-site', 'HTTP_SEC_FETCH_MODE' => 'navigate']);

        self::assertNull($this->handle(new FetchMetadataListener(), $request));
        self::assertNotNull($this->handle(new FetchMetadataListener(new FetchMetadataPolicy(false)), $request));
    }

    public function testARouteRemovesItOrChangesItsMode(): void
    {
        $removed = $this->crossSitePost();
        RequestState::of($removed)->addProtectionOverride(new ProtectionOverride(remove: ['fetch-metadata']));
        $observed = $this->crossSitePost();
        RequestState::of($observed)->addProtectionOverride(new ProtectionOverride(replace: ['fetch-metadata' => 'observe']));
        $enforced = $this->crossSitePost();
        RequestState::of($enforced)->addProtectionOverride(new ProtectionOverride(replace: ['fetch-metadata' => 'enforce']));

        self::assertNull($this->handle(new FetchMetadataListener(), $removed));
        self::assertNull($this->handle(new FetchMetadataListener(), $observed));
        self::assertNotNull($this->handle(new FetchMetadataListener(mode: FetchMetadataMode::Observe), $enforced));
    }

    private function crossSitePost(string $path = '/account/delete'): Request
    {
        return Request::create('https://example.com'.$path, 'POST', server: ['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_SEC_FETCH_DEST' => 'document']);
    }

    private function handle(FetchMetadataListener $listener, Request $request, int $type = HttpKernelInterface::MAIN_REQUEST): ?Response
    {
        $event = new RequestEvent(new NullKernel(), $request, $type);
        $listener->onKernelRequest($event);

        return $event->getResponse();
    }
}
