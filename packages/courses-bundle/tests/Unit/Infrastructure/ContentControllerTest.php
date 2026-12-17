<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Tests\Unit\Infrastructure;

use Iterator;
use Phil\CoursesBundle\Application\ContentSignatures;
use Phil\CoursesBundle\Application\ContentUrls;
use Phil\CoursesBundle\Domain\Exception\InvalidCourse;
use Phil\CoursesBundle\Domain\ValueObject\CourseId;
use Phil\CoursesBundle\Infrastructure\Http\ContentController;
use Phil\CoursesBundle\Tests\Unit\Fixture\MemoryStorage;
use Phil\CoursesBundle\Tests\Unit\Fixture\Store;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Uri\WhatWg\Url;

#[CoversClass(ContentController::class)]
#[CoversClass(ContentSignatures::class)]
#[CoversClass(ContentUrls::class)]
final class ContentControllerTest extends TestCase
{
    private const string COURSE = '01a22254-3c30-786c-b162-dcd410db0fc2';

    private const string OTHER = '01a22254-3c30-786c-b162-dcd410db0fc3';

    private const string LAUNCH = '01a22254-3c31-72fc-9211-202859a187ce';

    private MockClock $clock;

    private ContentUrls $urls;

    private ContentController $controller;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-13 10:00:00 UTC');
        $this->urls = new ContentUrls('https://content.example.org/files', new ContentSignatures($this->clock, Store::SECRET, 600));
        $storage = new MemoryStorage();
        $storage->files = [
            self::COURSE.'/tools/index.html' => '<p>Chisels</p>',
            self::COURSE.'/tools/img/logo.png' => 'PNG',
            self::COURSE.'/style.css' => 'p{}',
            self::COURSE.'/PAGE.HTML' => '<p>Loud</p>',
            self::OTHER.'/index.html' => '<p>Answers</p>',
        ];
        $this->controller = new ContentController($storage, $this->urls, 'https://learn.example.org', 'https://learn.example.org');
    }

    public function testTheLaunchUrlServesItsFileWithAPolicyBoundToItsSignedDirectory(): void
    {
        $launch = $this->urls->url(CourseId::of(self::COURSE), self::LAUNCH, 'tools/index.html', '?page=2');
        $response = $this->get($launch);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('<p>Chisels</p>', $response->getContent());
        self::assertSame('text/html; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        self::assertNull($response->headers->get('Content-Disposition'));

        $prefix = $this->prefix($launch);
        $directory = 'https://content.example.org/files/'.$prefix.'/'.self::COURSE.'/';
        self::assertSame(implode('; ', [
            'default-src '.$directory,
            "script-src {$directory} 'unsafe-inline' 'unsafe-eval'",
            "style-src {$directory} 'unsafe-inline'",
            "img-src {$directory} data: blob:",
            "media-src {$directory} blob:",
            "font-src {$directory} data:",
            'connect-src '.$directory.' https://learn.example.org',
            "object-src 'none'",
            'base-uri '.$directory,
            'form-action '.$directory,
            "frame-ancestors 'self' https://learn.example.org",
        ]), $response->headers->get('Content-Security-Policy'));
        self::assertStringNotContainsString("'self'", explode('; frame-ancestors', $response->headers->get('Content-Security-Policy'))[0]);
    }

    public function testTheTypeOfAFileFollowsItsExtensionInAnyCase(): void
    {
        $response = $this->get($this->urls->url(CourseId::of(self::COURSE), self::LAUNCH, 'PAGE.HTML'));

        self::assertSame('text/html; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertNull($response->headers->get('Content-Disposition'));
    }

    /**
     * The types are pinned here rather than taken from the table of symfony/mime: its first type for an extension is
     * often not the one a browser plays or loads, such as `application/mp4` for `.mp4`, `application/font-woff` for
     * `.woff` or an OpenDocument formula template for `.otf`.
     */
    public static function types(): Iterator
    {
        yield 'html' => ['html', 'text/html; charset=UTF-8'];
        yield 'htm' => ['htm', 'text/html; charset=UTF-8'];
        yield 'xhtml' => ['xhtml', 'application/xhtml+xml'];
        yield 'js' => ['js', 'text/javascript; charset=UTF-8'];
        yield 'mjs' => ['mjs', 'text/javascript; charset=UTF-8'];
        yield 'css' => ['css', 'text/css; charset=UTF-8'];
        yield 'json' => ['json', 'application/json'];
        yield 'xml' => ['xml', 'application/xml'];
        yield 'txt' => ['txt', 'text/plain; charset=UTF-8'];
        yield 'vtt' => ['vtt', 'text/vtt'];
        yield 'png' => ['png', 'image/png'];
        yield 'jpg' => ['jpg', 'image/jpeg'];
        yield 'jpeg' => ['jpeg', 'image/jpeg'];
        yield 'gif' => ['gif', 'image/gif'];
        yield 'webp' => ['webp', 'image/webp'];
        yield 'svg' => ['svg', 'image/svg+xml'];
        yield 'ico' => ['ico', 'image/x-icon'];
        yield 'avif' => ['avif', 'image/avif'];
        yield 'mp4' => ['mp4', 'video/mp4'];
        yield 'webm' => ['webm', 'video/webm'];
        yield 'mp3' => ['mp3', 'audio/mpeg'];
        yield 'ogg' => ['ogg', 'audio/ogg'];
        yield 'wav' => ['wav', 'audio/wav'];
        yield 'm4a' => ['m4a', 'audio/mp4'];
        yield 'woff' => ['woff', 'font/woff'];
        yield 'woff2' => ['woff2', 'font/woff2'];
        yield 'ttf' => ['ttf', 'font/ttf'];
        yield 'otf' => ['otf', 'font/otf'];
        yield 'pdf' => ['pdf', 'application/pdf'];
    }

    #[DataProvider('types')]
    public function testEachKnownExtensionIsServedInlineWithItsPinnedType(string $extension, string $type): void
    {
        $storage = new MemoryStorage();
        $storage->files = [self::COURSE.'/file.'.$extension => 'x'];

        $this->controller = new ContentController($storage, $this->urls, 'https://learn.example.org', 'https://learn.example.org');
        $response = $this->get($this->urls->url(CourseId::of(self::COURSE), self::LAUNCH, 'file.'.$extension));

        self::assertSame($type, $response->headers->get('Content-Type'));
        self::assertNull($response->headers->get('Content-Disposition'));
    }

    /**
     * Left out of the table on purpose: a table or subtitles to read are downloaded, a WebAssembly module is a program
     * of its own, and a QuickTime video is not one every browser plays.
     */
    public static function downloads(): Iterator
    {
        yield 'wasm' => ['wasm'];
        yield 'mov' => ['mov'];
        yield 'csv' => ['csv'];
        yield 'srt' => ['srt'];
        yield 'SRT' => ['SRT'];
    }

    #[DataProvider('downloads')]
    public function testAnExtensionLeftOutOfTheTableIsServedAsAnAttachment(string $extension): void
    {
        $storage = new MemoryStorage();
        $storage->files = [self::COURSE.'/file.'.$extension => 'x'];

        $this->controller = new ContentController($storage, $this->urls, 'https://learn.example.org', 'https://learn.example.org');
        $response = $this->get($this->urls->url(CourseId::of(self::COURSE), self::LAUNCH, 'file.'.$extension));

        self::assertSame(['application/octet-stream', 'attachment', 'nosniff'], [$response->headers->get('Content-Type'), $response->headers->get('Content-Disposition'), $response->headers->get('X-Content-Type-Options')]);
    }

    public function testTheRelativeAddressesOfThePackageInheritTheSignedPrefix(): void
    {
        $launch = $this->urls->url(CourseId::of(self::COURSE), self::LAUNCH, 'tools/index.html');

        foreach (['img/logo.png' => 'PNG', '../style.css' => 'p{}', './img/logo.png?v=3#x' => 'PNG'] as $relative => $contents) {
            $asset = new Url($relative, new Url($launch))->toAsciiString();

            self::assertStringStartsWith('https://content.example.org/files/'.$this->prefix($launch).'/'.self::COURSE.'/', $asset);
            self::assertSame($contents, $this->get($asset)->getContent());
        }

        $this->refused(new Url('/files/'.self::COURSE.'/style.css', new Url($launch))->toAsciiString(), false);
    }

    public function testAForgedPrefixIsNotFound(): void
    {
        $launch = $this->urls->url(CourseId::of(self::COURSE), self::LAUNCH, 'tools/index.html');
        [$expiry, $signature, $id] = explode('.', $this->prefix($launch), 3);
        $flipped = ('A' === $signature[0] ? 'B' : 'A').substr($signature, 1);

        foreach ([
            $expiry.'.'.$flipped.'.'.$id,
            ((int) $expiry + 3_600).'.'.$signature.'.'.$id,
            $expiry.'.'.$signature.'.'.self::OTHER,
            new ContentSignatures($this->clock, 'another secret', 600)->prefix(CourseId::of(self::COURSE), self::LAUNCH),
        ] as $forged) {
            $this->refused(str_replace($this->prefix($launch), $forged, $launch));
        }

        $this->refused(str_replace($this->prefix($launch), '1.'.str_repeat('A', 43).'.x', $launch));
    }

    public function testAnExpiredPrefixIsNotFoundAlike(): void
    {
        $launch = $this->urls->url(CourseId::of(self::COURSE), self::LAUNCH, 'tools/index.html');

        $this->clock->sleep(600);
        self::assertSame(Response::HTTP_OK, $this->get($launch)->getStatusCode());

        $this->clock->sleep(1);
        $this->refused($launch);
    }

    public function testAPrefixOfOneCourseOpensNoOtherCourse(): void
    {
        $launch = $this->urls->url(CourseId::of(self::COURSE), self::LAUNCH, 'tools/index.html');
        $other = str_replace(self::COURSE.'/tools/index.html', self::OTHER.'/index.html', $launch);

        $this->refused($other);
        self::assertSame('<p>Answers</p>', $this->get($this->urls->url(CourseId::of(self::OTHER), self::LAUNCH, 'index.html'))->getContent());
    }

    public function testAMissingFileAndAnotherHostAreNotFound(): void
    {
        $this->refused($this->urls->url(CourseId::of(self::COURSE), self::LAUNCH, 'tools/none.html'));

        foreach (['00000000-0000-0000-0000-000000000000', '01a22254-3c30-786c-c162-dcd410db0fc2', '01A22254-3C30-786C-B162-DCD410DB0FC2'] as $course) {
            $this->refused($this->urls->url(CourseId::of($course), self::LAUNCH, 'index.html'), false);
        }

        $launch = $this->urls->url(CourseId::of(self::COURSE), self::LAUNCH, 'tools/index.html');
        $path = substr($launch, \strlen('https://content.example.org/files/'));
        [$prefix, $file] = explode('/', $path, 2);

        try {
            $this->controller->serve(Request::create('https://learn.example.org/files/'.$path), $prefix, $file);
            self::fail('Another host is served.');
        } catch (NotFoundHttpException $notFoundHttpException) {
            self::assertSame('The content is served from the content origin only.', $notFoundHttpException->getMessage());
        }
    }

    public function testThePrefixesAreBoundedAndTheirDurationPositive(): void
    {
        $signatures = new ContentSignatures($this->clock, Store::SECRET);
        $prefix = $signatures->prefix(CourseId::of(self::COURSE), self::LAUNCH);

        self::assertStringStartsWith(($this->clock->now()->getTimestamp() + ContentSignatures::TTL).'.', $prefix);
        self::assertTrue($signatures->allows($prefix, self::COURSE));
        self::assertSame(91, \strlen($prefix));
        self::assertFalse($signatures->allows('0'.$prefix, self::COURSE));
        self::assertFalse($signatures->allows($prefix.'/', self::COURSE));
        self::assertFalse($signatures->allows(' '.$prefix, self::COURSE));

        try {
            $signatures->prefix(CourseId::of(self::COURSE), '../'.self::LAUNCH);
            self::fail('The launch is accepted.');
        } catch (InvalidCourse $invalidCourse) {
            self::assertStringStartsWith('A launch identifier is 1 to 36 ', $invalidCourse->getMessage());
        }

        $this->expectException(InvalidCourse::class);
        $this->expectExceptionMessageIsOrContains('The signed addresses of the content hold at least one second.');

        new ContentSignatures($this->clock, Store::SECRET, 0);
    }

    private function prefix(string $url): string
    {
        return explode('/', substr($url, \strlen('https://content.example.org/files/')), 2)[0];
    }

    /**
     * Routes the address through the routes of the content origin, then serves it.
     */
    private function get(string $url): Response
    {
        $request = Request::create($url);
        $parameters = $this->matcher()->match(substr($request->getPathInfo(), \strlen('/files')));
        self::assertSame(ContentController::ROUTE, $parameters['_route']);

        self::assertIsString($parameters['prefix']);
        self::assertIsString($parameters['path']);

        return $this->controller->serve($request, $parameters['prefix'], $parameters['path']);
    }

    /**
     * The address is refused as a file that does not exist: by the routes, or by the controller, with the same 404.
     */
    private function refused(string $url, bool $routed = true): void
    {
        try {
            $this->get($url);
            self::fail('The file is served: '.$url);
        } catch (NotFoundHttpException $notFound) {
            self::assertTrue($routed, 'The address is routed: '.$url);
            self::assertSame('No such file.', $notFound->getMessage());
        } catch (ResourceNotFoundException) {
            self::assertFalse($routed, 'The address is not routed: '.$url);
        }
    }

    private function matcher(): UrlMatcher
    {
        $routes = new PhpFileLoader(new FileLocator(\dirname(__DIR__, 3).'/config'))->load('content_routes.php');

        return new UrlMatcher($routes, new RequestContext());
    }
}
