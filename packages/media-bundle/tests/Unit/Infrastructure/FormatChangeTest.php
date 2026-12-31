<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use FilesystemIterator;
use Phil\MediaBundle\Application\ImageFormat;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Application\Transform\Expand;
use Phil\MediaBundle\Application\Transform\Geometry;
use Phil\MediaBundle\Application\UrlSigner;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Infrastructure\Doctrine\DoctrineMediaRepository;
use Phil\MediaBundle\Infrastructure\Http\MediaController;
use Phil\MediaBundle\Infrastructure\Image\GdImageProcessor;
use Phil\MediaBundle\Infrastructure\Storage\FilesystemStorage;
use Phil\MediaBundle\Infrastructure\Twig\MediaExtension;
use Phil\MediaBundle\Infrastructure\UxImage\MediaImageProvider;
use Phil\MediaBundle\Tests\Unit\Fixtures\Database;
use Phil\MediaBundle\Tests\Unit\Fixtures\Images;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SplFileInfo;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\UX\Image\ImageTransformation;

/**
 * A format configured otherwise renders its images anew, at another address; the addresses handed out still work.
 */
#[CoversClass(ImageFormat::class)]
#[CoversClass(MediaLibrary::class)]
#[CoversClass(MediaController::class)]
#[CoversClass(MediaExtension::class)]
#[CoversClass(MediaImageProvider::class)]
final class FormatChangeTest extends TestCase
{
    private string $directory;

    private DoctrineMediaRepository $repository;

    private MockClock $clock;

    private UrlSigner $signer;

    private Media $media;

    protected function setUp(): void
    {
        $this->directory = Images::directory();
        $this->repository = new DoctrineMediaRepository(Database::entityManager());
        $this->clock = new MockClock(new DateTimeImmutable('2026-11-04 12:00 UTC'));
        $this->signer = new UrlSigner('secret');
        $this->media = $this->library(ImageFormat::of('thumb', 320, 100))->upload(Images::file(Images::png(800, 400)), 'a.png');
    }

    /**
     * @return iterable<string, array{ImageFormat, ImageFormat}>
     */
    public static function changes(): iterable
    {
        yield 'the size' => [ImageFormat::of('thumb', 320, 100), ImageFormat::of('thumb', 480, 100)];
        yield 'the mode' => [ImageFormat::of('thumb', 320, 100), ImageFormat::of('thumb', 320, 100, 'fit')];
        yield 'the quality' => [ImageFormat::of('thumb', 320, 100), ImageFormat::of('thumb', 320, 100, quality: 40)];
        yield 'the background' => [ImageFormat::transforming('thumb', [Expand::of(900, 500, background: '#ffffff')]), ImageFormat::transforming('thumb', [Expand::of(900, 500, background: '#000000')])];
    }

    #[DataProvider('changes')]
    public function testAFormatConfiguredOtherwiseRendersAnewAtAnotherAddress(ImageFormat $before, ImageFormat $after): void
    {
        $old = $this->library($before);
        $new = $this->library($after);
        $address = $this->urls($old)->url($this->media, 'thumb', 'jpeg');
        $served = $this->get($old, $address);
        $tag = (string) $served->getEtag();

        self::assertNotSame($address, $this->urls($new)->url($this->media, 'thumb', 'jpeg'));
        self::assertSame(Response::HTTP_NOT_MODIFIED, $this->get($old, $address, $tag)->getStatusCode());

        $renewed = $this->get($new, $address, $tag);
        self::assertSame(Response::HTTP_OK, $renewed->getStatusCode(), 'the address handed out before gives the new image');
        self::assertNotSame($served->getContent(), $renewed->getContent());
        self::assertSame($after->apply(Geometry::of(800, 400))->width, getimagesizefromstring((string) $renewed->getContent())[0] ?? null);
    }

    public function testOneMoreWidthRendersNothingAnew(): void
    {
        $old = $this->library(ImageFormat::of('thumb', 320, 100, widths: [160]));
        $new = $this->library(ImageFormat::of('thumb', 320, 100, widths: [80, 160]));

        foreach ([null, 160] as $width) {
            $old->rendered($this->media, 'thumb', 'png', $width);
            self::assertSame($this->urls($old)->url($this->media, 'thumb', 'png', $width), $this->urls($new)->url($this->media, 'thumb', 'png', $width));
        }

        $files = $this->files();
        self::assertCount(2, $files);
        $new->rendered($this->media, 'thumb', 'png');
        $new->rendered($this->media, 'thumb', 'png', 160);
        self::assertSame($files, $this->files());
        self::assertNotSame($this->mark($new, 80), $this->mark($new, 160));
    }

    public function testAnotherFocalPointIsAnotherAddress(): void
    {
        $library = $this->library(ImageFormat::of('thumb', 320, 100));
        $address = $this->urls($library)->url($this->media, 'thumb', 'png');
        $original = $this->urls($library)->url($this->media);
        $library->focus($this->media, 0.1, 0.1);

        self::assertNotSame($address, $this->urls($library)->url($this->media, 'thumb', 'png'));
        self::assertSame($original, $this->urls($library)->url($this->media));
        self::assertSame([Response::HTTP_OK, $library->rendered($this->media, 'thumb', 'png')], [$this->get($library, $address)->getStatusCode(), $this->get($library, $address)->getContent()]);
    }

    public function testTheMarkEndsTheAddressOfAFormatOnly(): void
    {
        $library = $this->library(ImageFormat::of('thumb', 320, 100, widths: [160]));
        $urls = $this->urls($library);

        self::assertMatchesRegularExpression('/\?expires=\d+&signature=[\w-]+&r=[0-9a-f]{8}$/D', $urls->url($this->media, 'thumb', 'png', 160));
        self::assertMatchesRegularExpression('/&r=[0-9a-f]{8}$/D', $urls->url($this->media, 'original', 'webp'));

        foreach (['the file itself' => $urls->url($this->media), 'a format not declared' => $urls->url($this->media, 'poster'), 'a width not declared' => $urls->url($this->media, 'thumb', 'png', 7), 'without the library' => $this->urls(null)->url($this->media, 'thumb')] as $case => $address) {
            self::assertStringNotContainsString('r=', explode('signature=', $address)[1], $case);
            self::assertStringNotContainsString('&r=', $address, $case);
        }
    }

    /**
     * Every address changes when the way to compute the mark does, and every browser asks for every image again.
     */
    public function testTheMarkIsKeptFromOneVersionToTheNext(): void
    {
        $library = $this->library(ImageFormat::of('thumb', 320, 100));
        $fingerprint = $library->format('thumb')->fingerprint();
        $library->focus($this->media, 0.1, 0.9);

        self::assertSame(substr(hash('xxh3', $fingerprint.'-10-90'), 0, 8), $library->addressMark('thumb', null, $this->media));
        self::assertSame(substr(hash('xxh3', $fingerprint), 0, 8), $library->addressMark('thumb'));
    }

    public function testTheImageOfSymfonyUxFollowsTheFormat(): void
    {
        if (!class_exists(ImageTransformation::class)) {
            self::markTestSkipped('symfony/ux-image is not installed.');
        }

        $addresses = [];

        foreach ([320, 480] as $width) {
            $library = $this->library(ImageFormat::of('thumb', $width, 100));
            $address = new MediaImageProvider($library, $this->urls($library))->generateUrl(new ImageTransformation($this->media->id.'/1/thumb', null, format: 'webp'));
            self::assertStringEndsWith('&r='.$library->addressMark('thumb'), $address);
            $addresses[] = $address;
        }

        self::assertNotSame($addresses[0], $addresses[1]);
    }

    public function testTheRenderingOfAnEarlierVersionIsDeletedAndNothingElse(): void
    {
        $storage = new FilesystemStorage($this->directory);
        $folder = \sprintf('formats/%s/1/', $this->media->id);
        $kept = ['original-stripped', 'purified.svg', 'thumb-50-50.webp', 'thumb-50-50@160.png', 'poster-50-50.png'];

        foreach (['thumb-50-50.png', ...$kept] as $name) {
            $storage->write($folder.$name, 'before');
        }

        $rendered = $this->library(ImageFormat::of('thumb', 320, 100))->rendered($this->media, 'thumb', 'png');

        self::assertNotSame('before', $rendered);
        self::assertNull($storage->read($folder.'thumb-50-50.png'));

        foreach ($kept as $name) {
            self::assertSame('before', $storage->read($folder.$name), $name);
        }
    }

    private function mark(MediaLibrary $library, int $width): string
    {
        $mark = $library->addressMark('thumb', $width, $this->media);
        self::assertNotNull($mark);

        return $mark;
    }

    private function library(ImageFormat $format): MediaLibrary
    {
        return new MediaLibrary($this->repository, new FilesystemStorage($this->directory), new GdImageProcessor(), $this->clock, ['thumb' => $format]);
    }

    private function urls(?MediaLibrary $library): MediaExtension
    {
        $routes = new PhpFileLoader(new FileLocator(\dirname(__DIR__, 3).'/config'))->load('routes.php');

        return new MediaExtension(new UrlGenerator($routes, new RequestContext()), $this->signer, $this->clock, 3600, $library);
    }

    private function get(MediaLibrary $library, string $address, ?string $tag = null): Response
    {
        $request = Request::create($address, server: null === $tag ? [] : ['HTTP_IF_NONE_MATCH' => $tag]);
        $type = pathinfo($request->getPathInfo(), \PATHINFO_EXTENSION);

        return new MediaController($this->repository, $library, $this->signer, $this->clock)->format($request, $this->media->id, 1, 'thumb', $type);
    }

    /**
     * @return array<string, int> the inode of each rendering, by name: another one is another file
     */
    private function files(): array
    {
        $files = [];

        foreach (new FilesystemIterator(\sprintf('%s/formats/%s/1', $this->directory, $this->media->id)) as $file) {
            $this->assertInstanceOf(SplFileInfo::class, $file);
            $files[$file->getFilename()] = (int) $file->getInode();
        }

        ksort($files);

        return $files;
    }
}
