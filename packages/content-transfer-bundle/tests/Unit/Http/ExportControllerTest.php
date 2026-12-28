<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Tests\Unit\Http;

use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\MediaFile;
use Phil\ContentTransfer\PackageJson;
use Phil\ContentTransferBundle\Infrastructure\Http\ExportController;
use Phil\ContentTransferBundle\Tests\Fixture\MemorySite;
use Phil\ContentTransferBundle\Tests\Fixture\Packages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[CoversClass(ExportController::class)]
final class ExportControllerTest extends TestCase
{
    private const string TOKEN = 'the-token-of-site-b-of-at-least-32-bytes';

    private const string OTHER = 'the-token-of-site-c-of-at-least-32-bytes';

    private const string SHORTEST = 'a-token-of-exactly-thirty-two-by';

    public function testThePackageOfTheRootsIsAnsweredToAKnownToken(): void
    {
        $response = $this->export('/export?root[]=page:42&depth=1', self::TOKEN);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));

        $package = PackageJson::decode((string) $response->getContent());

        self::assertSame('site-a.example', $package->origin->id);
        self::assertSame(['page:42', 'page:43', 'author:ada'], array_map(static fn (ItemRef $ref): string => $ref->key(), array_map(static fn (Item $item): ItemRef => $item->ref, $package->items())));
        self::assertSame('2026-06-01 10:00:00', $package->exportedAt->format('Y-m-d H:i:s'));
    }

    public function testEveryTokenListedIsKnown(): void
    {
        self::assertSame(200, $this->export('/export?root[]=page:43', self::OTHER)->getStatusCode());
    }

    public function testATokenOfThirtyTwoBytesIsLongEnough(): void
    {
        self::assertSame(32, \strlen(self::SHORTEST));
        self::assertSame(200, $this->export('/export?root[]=page:42', self::SHORTEST)->getStatusCode());
    }

    public function testTheDepthIsTheDeepestAllowedUnlessAsked(): void
    {
        $package = PackageJson::decode((string) $this->export('/export?root[]=page:42&root[]=page:43', self::TOKEN, maxDepth: 0)->getContent());

        self::assertCount(2, $package->items());
        self::assertTrue($package->isRoot(new ItemRef('page', '43')));
        self::assertCount(1, PackageJson::decode((string) $this->export('/export?root[]=page:42&depth=0', self::TOKEN)->getContent())->items());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unauthorized(): iterable
    {
        yield 'no header' => [''];
        yield 'another scheme' => ['Basic '.self::TOKEN];
        yield 'an unknown token' => ['Bearer the-token-of-nobody-of-at-least-32-bytes-too'];
        yield 'the token and more' => ['Bearer '.self::TOKEN.'x'];
        yield 'a space before the token' => ['Bearer  '.self::TOKEN];
        yield 'a token over two lines' => ['Bearer '.self::TOKEN."\nx"];
        yield 'a token before a line break' => ['Bearer '.self::TOKEN."\n"];
        yield 'another scheme before' => ['Basic Bearer '.self::TOKEN];
        yield 'a token listed but too short' => ['Bearer short-token'];
    }

    #[DataProvider('unauthorized')]
    public function testAnUnknownTokenIsAnsweredUnauthorized(string $authorization): void
    {
        $request = Request::create('/export?root[]=page:42');

        if ('' !== $authorization) {
            $request->headers->set('Authorization', $authorization);
        }

        $response = $this->controller()($request);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('Bearer', $response->headers->get('WWW-Authenticate'));
        self::assertSame('', $response->getContent());
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        yield 'no root' => ['/export', 'Name the items to export: root[]=kind:id.'];
        yield 'a root that is not a list' => ['/export?root=page:42', 'Unexpected value for parameter "root": expecting "array", got "string".'];
        yield 'a root that is not a key' => ['/export?root[]=page', 'The key of an item is its kind and its identifier, joined by ":".'];
        yield 'a root that is a list' => ['/export?root[][]=page:42', 'The key of an item is its kind and its identifier, joined by ":".'];
        yield 'a root the site does not give' => ['/export?root[]=page:44', 'The source site has no item "page:44" to export.'];
        yield 'a depth past the deepest allowed' => ['/export?root[]=page:42&depth=4', 'The depth is a whole number from 0 to 3.'];
        yield 'a negative depth' => ['/export?root[]=page:42&depth=-1', 'The depth is a whole number from 0 to 3.'];
        yield 'a depth that is not a number' => ['/export?root[]=page:42&depth=two', 'The depth is a whole number from 0 to 3.'];
        yield 'a depth of three digits' => ['/export?root[]=page:42&depth=001', 'The depth is a whole number from 0 to 3.'];
        yield 'a depth with a line after it' => ['/export?root[]=page:42&depth=1%0A', 'The depth is a whole number from 0 to 3.'];
    }

    #[DataProvider('refused')]
    public function testWhatTheExportRefusesIsAnsweredAsABadRequest(string $uri, string $message): void
    {
        $response = $this->export($uri, self::TOKEN);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame($message, $response->getContent());
        self::assertSame('text/plain; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    public function testADepthOfTwoDigitsIsReadWhenAllowed(): void
    {
        self::assertSame(200, $this->export('/export?root[]=page:42&depth=10', self::TOKEN, maxDepth: 10)->getStatusCode());
    }

    public function testAnExportPastItsByteBudgetIsRefused(): void
    {
        $bytes = str_repeat('x', 100);
        $site = new MemorySite();
        $site->give(new Item(new ItemRef('media', '1'), ['alt' => 'x'], file: new MediaFile('image.png', 'image/png', 100, hash('sha256', $bytes))), $bytes);

        $request = Request::create('/export?root[]=media:1');
        $request->headers->set('Authorization', 'Bearer '.self::TOKEN);

        $controller = static fn (int $maxBytes): ExportController => new ExportController($site, Packages::origin(), new MockClock(Packages::EXPORTED_AT), [self::TOKEN], 3, $maxBytes);

        self::assertSame(200, $controller(136)($request)->getStatusCode());

        $response = $controller(10)($request);
        self::assertSame(400, $response->getStatusCode());
        self::assertSame('The media files of the export are more than 10 bytes in base 64.', $response->getContent());
    }

    private function export(string $uri, string $token, int $maxDepth = 3): Response
    {
        $request = Request::create($uri);
        $request->headers->set('Authorization', 'Bearer '.$token);

        return $this->controller($maxDepth)($request);
    }

    private function controller(int $maxDepth = 3): ExportController
    {
        return new ExportController(Packages::site(), Packages::origin(), new MockClock(Packages::EXPORTED_AT), [self::TOKEN, 'short-token', self::OTHER, self::SHORTEST], $maxDepth);
    }
}
