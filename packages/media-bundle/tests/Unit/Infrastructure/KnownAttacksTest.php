<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\MediaBundle\Application\ImageFormat;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Application\UrlSigner;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Infrastructure\Doctrine\DoctrineMediaRepository;
use Phil\MediaBundle\Infrastructure\Http\MediaController;
use Phil\MediaBundle\Infrastructure\Image\GdImageProcessor;
use Phil\MediaBundle\Infrastructure\Storage\FilesystemStorage;
use Phil\MediaBundle\Infrastructure\Svg\SanitizingSvgPurifier;
use Phil\MediaBundle\Infrastructure\Twig\MediaExtension;
use Phil\MediaBundle\Tests\Unit\Fixtures\Database;
use Phil\MediaBundle\Tests\Unit\Fixtures\Images;
use Phil\MediaBundle\Tests\Unit\Fixtures\SpyStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;

/**
 * The attacks the advisories of WordPress 7.1.5 (2026-11-11) and of Statamic name against a media library, replayed
 * on this one. The explorer and the field of a form have theirs in `AdminTest` and `MediaPickerTypeTest`.
 */
#[CoversClass(MediaLibrary::class)]
#[CoversClass(MediaController::class)]
final class KnownAttacksTest extends TestCase
{
    private FilesystemStorage $storage;

    private MediaLibrary $library;

    private UrlGenerator $generator;

    private MediaExtension $urls;

    private MediaController $controller;

    private UrlMatcher $matcher;

    protected function setUp(): void
    {
        $repository = new DoctrineMediaRepository(Database::entityManager());
        $this->storage = new FilesystemStorage(Images::directory());
        $clock = new MockClock(new DateTimeImmutable('2026-11-04 12:00 UTC'));
        $this->library = new MediaLibrary($repository, $this->storage, new GdImageProcessor(), $clock, ['thumb' => ImageFormat::of('thumb', 100, 100, widths: [50])], svg: new SanitizingSvgPurifier());
        $routes = new PhpFileLoader(new FileLocator(\dirname(__DIR__, 3).'/config'))->load('routes.php');
        $routes->addPrefix('/media');

        $signer = new UrlSigner('secret');
        $this->generator = new UrlGenerator($routes, new RequestContext());
        $this->urls = new MediaExtension($this->generator, $signer, $clock);
        $this->controller = new MediaController($repository, $this->library, $signer, $clock);
        $this->matcher = new UrlMatcher($routes, new RequestContext());
    }

    /**
     * Statamic GHSA-mxf6-2mcv-p5f2: a signature that did not cover every part of a Glide URL let anyone draw other
     * images from a signed one. Here a signature covers its path, so its medium, version, format, width and type, and its
     * expiry, written as the signer writes it.
     */
    public function testASignatureCoversEveryPartOfWhatItServes(): void
    {
        $media = $this->library->upload(Images::file(Images::png(400, 200)), 'a.png');
        $other = $this->library->upload(Images::file(Images::png(40, 20)), 'b.png');
        $thumb = $this->urls->url($media, 'thumb');
        $expiring = new MediaExtension($this->generator, new UrlSigner('secret'), new MockClock(new DateTimeImmutable('2026-11-04 12:00 UTC')), 3600)->url($media);
        [$path, $query] = explode('?', $thumb);
        [$expiringPath, $expiringQuery] = explode('?', $expiring);
        parse_str($expiringQuery, $signed);
        \assert(\is_string($signed['expires'] ?? null) && \is_string($signed['signature'] ?? null));

        self::assertSame([Response::HTTP_OK, Response::HTTP_OK], [$this->statusOf($thumb), $this->statusOf($expiring)]);

        foreach ([
            'another type' => str_replace('thumb.webp', 'thumb.avif', $path).'?'.$query,
            'another width' => str_replace('thumb.webp', 'thumb@50.webp', $path).'?'.$query,
            'another format' => str_replace('thumb.webp', 'original.webp', $path).'?'.$query,
            'the original' => str_replace('thumb.webp', 'original', $path).'?'.$query,
            'another version' => str_replace('/1/', '/2/', $path).'?'.$query,
            'another medium' => str_replace($media->id, $other->id, $path).'?'.$query,
            'an encoded dot' => str_replace('thumb.webp', 'thumb%2Ewebp', $path).'?'.$query,
            'a later expiry' => $expiringPath.'?expires='.((int) $signed['expires'] + 86_400).'&signature='.$signed['signature'],
            'no expiry' => $expiringPath.'?signature='.$signed['signature'],
            'an expiry added' => $path.'?expires='.$signed['expires'].'&'.$query,
            'a sign before the expiry' => $expiringPath.'?expires=%2B'.$signed['expires'].'&signature='.$signed['signature'],
            'a zero before the expiry' => $expiringPath.'?expires=0'.$signed['expires'].'&signature='.$signed['signature'],
            'a letter after the expiry' => $expiringPath.'?expires='.$signed['expires'].'x&signature='.$signed['signature'],
            'a line break after the expiry' => $expiringPath.'?expires='.$signed['expires'].'%0A&signature='.$signed['signature'],
            'an expiry that is no number' => $expiringPath.'?expires=soon&signature='.$signed['signature'],
            'a signature in capitals' => $path.'?'.strtoupper($query),
        ] as $case => $url) {
            self::assertSame(Response::HTTP_NOT_FOUND, $this->statusOf($url), $case);
        }
    }

    /**
     * Statamic GHSA-cwpp-325q-2cvp, GHSA-v5c4-wcpj-x73m, GHSA-pf9c-ch8r-2958 and GHSA-j2q4-vcj5-v3h3: Glide fetched the
     * images it was given by URL, from the server's own network. The library reads files of the server only: a path
     * that names a stream wrapper is refused before the wrapper is asked anything.
     */
    public function testAPathThatNamesAStreamWrapperIsNeverOpened(): void
    {
        stream_wrapper_register('phil-media-spy', SpyStream::class);

        try {
            $media = $this->library->upload(Images::file(Images::png(40, 20)), 'a.png');

            foreach (['phil-media-spy://169.254.169.254/latest/meta-data', 'PHIL-MEDIA-SPY://localhost/', 'data:image/png;base64,'.base64_encode(Images::png(4, 4))] as $path) {
                foreach (['upload' => fn (): Media => $this->library->upload($path, 'a.png'), 'replace' => fn (): array => $this->library->replace($media, $path, 'a.png')] as $action => $call) {
                    try {
                        $call();
                        self::fail($action.' '.$path);
                    } catch (InvalidMedia $invalidMedia) {
                        self::assertSame('The file "a.png" cannot be read.', $invalidMedia->getMessage());
                    }
                }
            }

            self::assertSame([], SpyStream::$asked);
            self::assertSame(1, $media->version());
        } finally {
            stream_wrapper_unregister('phil-media-spy');
        }
    }

    /**
     * Statamic GHSA-7qmf-j24c-x6cx (an SVG image sent as `.SVG` or `.svg ` was not purified), GHSA-q2r9-975x-mq28 and
     * GHSA-7rcv-55mj-chg7 (constructs that survived the purifier), GHSA-6r5g-cq4q-327g: whatever its name, an SVG image is
     * found by its contents and purified, and kept under the extension `.bin`.
     */
    #[DataProvider('svgImages')]
    public function testAnSvgImageIsPurifiedWhateverItsNameAndItsTricks(string $name, string $svg): void
    {
        $media = $this->library->upload(Images::file($svg), $name);
        $kept = (string) $this->storage->read($media->storageKey());

        self::assertSame(['image/svg+xml', '.bin'], [$media->file()->mimeType, substr($media->storageKey(), -4)]);

        foreach (['script', 'javascript', 'onbegin', 'onmouseover', 'data:', 'foreignObject', '@import', 'evil.example', 'xml-stylesheet'] as $danger) {
            self::assertStringNotContainsStringIgnoringCase($danger, $kept, $danger);
        }

        $response = $this->serve($this->urls->url($media));
        self::assertSame(['attachment', 'sandbox', 'nosniff'], [explode(';', (string) $response->headers->get('Content-Disposition'))[0], $response->headers->get('Content-Security-Policy'), $response->headers->get('X-Content-Type-Options')]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function svgImages(): iterable
    {
        $svg = static fn (string $body, string $attributes = ''): string => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"'.$attributes.'>'.$body.'</svg>';

        yield 'an extension in capitals' => ['logo.SVG', $svg('<script>alert(1)</script>')];
        yield 'a space after the extension' => ['logo.svg ', $svg('<script>alert(1)</script>')];
        yield 'a dot after the extension' => ['logo.svg.', $svg('<script>alert(1)</script>')];
        yield 'another extension' => ['logo.png', $svg('<script>alert(1)</script>')];
        yield 'a link animated to a script' => ['a.svg', $svg('<a><animate attributeName="href" values="#;javascript:alert(1)"/><text>x</text></a>')];
        yield 'a link set to a script' => ['a.svg', $svg('<a><set attributeName="xlink:href" to="javascript:alert(1)"/><text>x</text></a>')];
        yield 'an attribute set to a handler' => ['a.svg', $svg('<set attributeName="onmouseover" to="alert(1)"/>')];
        yield 'a scheme written with entities' => ['a.svg', $svg('<a href="&#106;ava&#9;script:alert(1)"><text>x</text></a>')];
        yield 'a use of a data URL' => ['a.svg', $svg('<use href="data:image/svg+xml;base64,PHN2ZyB4bWxucz0naHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmcnPjxzY3JpcHQ+YWxlcnQoMSk8L3NjcmlwdD48L3N2Zz4=#x"/>')];
        yield 'a foreign object' => ['a.svg', $svg('<foreignObject><iframe xmlns="http://www.w3.org/1999/xhtml" src="javascript:alert(1)"/></foreignObject>')];
        yield 'a handler in capitals' => ['a.svg', $svg('', ' ONLOAD="alert(1)"')];
        yield 'a discard element' => ['a.svg', $svg('<discard onbegin="alert(1)"/>')];
        yield 'a style sheet imported' => ['a.svg', $svg('<style>@import url(https://evil.example/x.css);</style>')];
    }

    /**
     * The same images when the type of the file is not found to be SVG — a comment, blank lines or a processing
     * instruction before the root —: never purified, never shown, downloaded as bytes in a sandbox.
     */
    public function testAnSvgImageNotFoundToBeOneIsNeverShown(): void
    {
        foreach ([
            '<!-- logo --><svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
            "\n\n  <svg xmlns=\"http://www.w3.org/2000/svg\" onload=\"alert(1)\"/>",
            '<?xml-stylesheet href="https://evil.example/x.xsl"?><svg xmlns="http://www.w3.org/2000/svg"/>',
        ] as $svg) {
            $media = $this->library->upload(Images::file($svg), 'logo.svg');
            $response = $this->serve($this->urls->url($media));

            self::assertNotSame('image/svg+xml', $media->file()->mimeType);
            self::assertMatchesRegularExpression('{\.(bin|txt)$}D', $media->storageKey());
            self::assertSame(['application/octet-stream', 'attachment', 'sandbox'], [$response->headers->get('Content-Type'), explode(';', (string) $response->headers->get('Content-Disposition'))[0], $response->headers->get('Content-Security-Policy')]);
        }
    }

    /**
     * Statamic GHSA-p7f6-8mcm-fwv3 (a path in the name of an upload), GHSA-2r53-9295-3m86 and GHSA-72hg-5wr5-rmfc (a script
     * uploaded and run), GHSA-8jjh-j3c2-cjcv (a page uploaded and shown): the name never reaches the storage key but as
     * a slug, and nothing a server or a browser runs is kept under its own extension or shown.
     */
    public function testANameNeverPlacesNorRunsAFile(): void
    {
        foreach (['../../../../public/evil.php', '..\\..\\evil.php'] as $name) {
            try {
                $this->library->upload(Images::file('<?php echo 1;'), $name);
                self::fail('A name with a slash is refused: '.$name);
            } catch (InvalidMedia $invalidMedia) {
                self::assertStringContainsString('without a slash', $invalidMedia->getMessage());
            }
        }

        foreach (['evil.php' => '<?php echo 1;', 'evil.phtml' => '<?php echo 1;', 'evil.php.jpg' => '<?php echo 1;', '.htaccess' => 'AddType application/x-httpd-php .jpg', 'page.html' => '<!DOCTYPE html><script>alert(1)</script>'] as $name => $contents) {
            $media = $this->library->upload(Images::file($contents), $name);
            $response = $this->serve($this->urls->url($media));

            self::assertMatchesRegularExpression('{^originals/'.$media->id.'/1/[a-z0-9-]+\.(bin|txt)$}D', $media->storageKey(), $name);
            self::assertSame(['application/octet-stream', 'attachment', 'sandbox'], [$response->headers->get('Content-Type'), explode(';', (string) $response->headers->get('Content-Disposition'))[0], $response->headers->get('Content-Security-Policy')], $name);
        }
    }

    /**
     * Statamic GHSA-9jw5-x4cm-8x3h: the right to upload let a user overwrite an existing asset, which kept its URL. Here an
     * upload under the name of another medium is a medium of its own: the other keeps its file, its version and its URLs.
     */
    public function testAnUploadNeverOverwritesAnotherMedium(): void
    {
        $first = $this->library->upload(Images::file(Images::png(40, 20)), 'cover.png');
        $url = $this->urls->url($first);
        $second = $this->library->upload(Images::file(Images::png(80, 80)), 'cover.png');

        self::assertNotSame($first->id, $second->id);
        self::assertNotSame($first->storageKey(), $second->storageKey());
        self::assertSame([1, Images::png(40, 20)], [$first->version(), $this->storage->read($first->storageKey())]);
        self::assertSame(Images::png(40, 20), $this->serve($url)->getContent());
    }

    /**
     * WordPress 7.1.5, stored XSS by the name of a medium: the name is sent in the `Content-Disposition` of its file,
     * quoted, never as markup.
     */
    public function testANameIsSentAsAHeaderValueOnly(): void
    {
        $media = $this->library->upload(Images::file(Images::png(10, 10)), '"><img src=x onerror=alert(1)>.png');
        $disposition = (string) $this->serve($this->urls->url($media))->headers->get('Content-Disposition');

        self::assertSame("inline; filename=img-src-x-onerror-alert-1.png; filename*=utf-8''%22%3E%3Cimg%20src%3Dx%20onerror%3Dalert%281%29%3E.png", $disposition);
    }

    private function statusOf(string $url): int
    {
        try {
            return $this->serve($url)->getStatusCode();
        } catch (HttpExceptionInterface $httpException) {
            return $httpException->getStatusCode();
        } catch (ResourceNotFoundException) {
            return Response::HTTP_NOT_FOUND;
        }
    }

    private function serve(string $url): Response
    {
        $request = Request::create('http://localhost'.$url);
        $request->attributes->add($this->matcher->match($request->getPathInfo()));

        $attributes = $request->attributes;
        $id = $attributes->getString('id');
        $version = $attributes->getInt('version');

        return str_ends_with($request->getPathInfo(), '/original')
            ? $this->controller->original($request, $id, $version)
            : $this->controller->format($request, $id, $version, $attributes->getString('format'), $attributes->getString('type'), $attributes->has('width') ? $attributes->getInt('width') : null);
    }
}
