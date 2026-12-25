<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Tests\Unit\Infrastructure\Http;

use Override;
use Phil\DigitalDownloads\Entitlement;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\FileController;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\Pages;
use Phil\DigitalDownloadsBundle\Infrastructure\Storage\DirectoryFiles;
use Phil\DigitalDownloadsBundle\Tests\Unit\Fixture\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[CoversClass(FileController::class)]
#[CoversClass(Pages::class)]
#[CoversClass(DirectoryFiles::class)]
final class FileControllerTest extends TestCase
{
    private const string FILES = __DIR__.'/../../Fixture/files';

    private Web $web;

    #[Override]
    protected function setUp(): void
    {
        $this->web = new Web();
    }

    public function testAFileWithoutAMarkIsHandedToTheServerFromTheDirectory(): void
    {
        $right = $this->web->downloads->grant('A-1', 'zoe@example.org', 'guide');

        $response = $this->controller(new DirectoryFiles(self::FILES))($this->request($right, 'book', 'epub'));

        self::assertInstanceOf(BinaryFileResponse::class, $response);
        self::assertSame(realpath(self::FILES.'/books/guide.epub'), $response->getFile()->getRealPath());
        self::assertSame('application/epub+zip', $response->headers->get('Content-Type'));
        self::assertSame('attachment; filename="Guide __t__.epub"; filename*=utf-8\'\'Guide%20%C2%AB%C3%A9t%C3%A9%C2%BB.epub', $response->headers->get('Content-Disposition'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
    }

    public function testAFileWithoutAMarkIsReadWhenThereIsNoDirectory(): void
    {
        $right = $this->web->downloads->grant('A-1', 'zoe@example.org', 'guide');

        $response = $this->controller()($this->request($right, 'book', 'pdf'));

        self::assertNotInstanceOf(BinaryFileResponse::class, $response);
        self::assertSame((string) file_get_contents(self::FILES.'/books/guide.pdf'), $response->getContent());
        self::assertSame('application/pdf', $response->headers->get('Content-Type'));
        self::assertSame('attachment; filename=guide.pdf', $response->headers->get('Content-Disposition'));
    }

    public function testAFreePdfIsStampedWithItsHolder(): void
    {
        $right = $this->confirmed();

        $response = $this->controller(new DirectoryFiles(self::FILES))($this->request($right, 'chapter', 'pdf'));
        $bytes = (string) $response->getContent();

        self::assertNotInstanceOf(BinaryFileResponse::class, $response);
        $original = (string) file_get_contents(self::FILES.'/books/sample.pdf');

        self::assertSame($original, substr($bytes, 0, \strlen($original)));
        self::assertStringContainsString('/Watermark', substr($bytes, \strlen($original)));
    }

    public function testAStampedPdfIsKeptInTheCache(): void
    {
        $right = $this->confirmed();
        $cache = new ArrayAdapter(clock: $this->web->clock);
        $controller = $this->controller(null, $cache);
        $key = 'phil_digital_downloads.stamp.'.$this->web->downloads->deliver($this->request($right, 'chapter', 'pdf'))->cacheKey();

        $stamped = (string) $controller($this->request($right, 'chapter', 'pdf'))->getContent();

        self::assertSame([$key], array_keys($cache->getValues()));
        self::assertSame($stamped, $cache->getItem($key)->get());

        $item = $cache->getItem($key)->set('cached bytes');
        $cache->save($item);

        self::assertSame('cached bytes', $controller($this->request($right, 'chapter', 'pdf'))->getContent());
    }

    public function testAStampedPdfLeavesTheCacheAfterItsTime(): void
    {
        $right = $this->confirmed();
        $cache = new ArrayAdapter(clock: $this->web->clock);
        $request = fn (): Request => $this->request($right, 'chapter', 'pdf');
        $key = 'phil_digital_downloads.stamp.'.$this->web->downloads->deliver($request())->cacheKey();

        $this->controller(null, $cache)($request());
        $this->web->clock->sleep(FileController::STAMP_TTL - 1);
        self::assertTrue($cache->hasItem($key));
        $this->web->clock->sleep(2);
        self::assertFalse($cache->hasItem($key));

        new FileController($this->web->downloads, $this->web->contents(self::FILES), $this->web->pages, null, $cache, 60)($request());
        $this->web->clock->sleep(61);
        self::assertFalse($cache->hasItem($key));
    }

    public function testAnUnmarkedFileIsNotCached(): void
    {
        $right = $this->web->downloads->grant('A-1', 'zoe@example.org', 'guide');
        $cache = new ArrayAdapter();

        $this->controller(null, $cache)($this->request($right, 'book', 'pdf'));

        self::assertSame([], $cache->getValues());
    }

    public function testARefusedLinkSendsBackToThePage(): void
    {
        $right = $this->web->downloads->grant('A-1', 'zoe@example.org', 'guide');
        $request = $this->request($right, 'book', 'pdf');
        $this->web->clock->sleep(901);

        $response = $this->controller()($request);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertStringContainsString('This download link no longer works.', (string) $response->getContent());
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    public function testAFileNameWithoutPrintableAsciiFallsBackToDownload(): void
    {
        $reflection = new ReflectionMethod(FileController::class, 'fallback');

        self::assertSame('download', $reflection->invoke($this->controller(), '«».'));
        self::assertSame('_t_', $reflection->invoke($this->controller(), 'été'));
        self::assertSame('a_b_c_d.pdf', $reflection->invoke($this->controller(), 'a%b"c\\d.pdf'));
        self::assertSame('_.pdf', $reflection->invoke($this->controller(), 'é.pdf'));
        self::assertSame('download', $reflection->invoke($this->controller(), "\xFF.pdf"));
    }

    private function controller(?DirectoryFiles $directory = null, ?ArrayAdapter $cache = null): FileController
    {
        return new FileController($this->web->downloads, $this->web->contents(self::FILES), $this->web->pages, $directory, $cache);
    }

    private function confirmed(): Entitlement
    {
        $right = $this->web->giveaways->confirm((string) $this->web->giveaways->request('zoe@example.org', 'sample'));
        self::assertInstanceOf(Entitlement::class, $right);

        return $right;
    }

    private function request(Entitlement $right, string $file, string $format): Request
    {
        return Request::create($this->web->downloads->link($this->web->downloads->issuePage($right->email), $right->id, $file, $format, 'https://shop.example/downloads/file'));
    }
}
