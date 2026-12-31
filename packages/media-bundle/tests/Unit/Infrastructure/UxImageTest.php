<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\MediaBundle\Application\ImageFormat;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Application\Transform\Crop;
use Phil\MediaBundle\Application\UrlSigner;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Infrastructure\Doctrine\DoctrineMediaRepository;
use Phil\MediaBundle\Infrastructure\Image\GdImageProcessor;
use Phil\MediaBundle\Infrastructure\Storage\FilesystemStorage;
use Phil\MediaBundle\Infrastructure\Twig\MediaExtension;
use Phil\MediaBundle\Infrastructure\UxImage\MediaImageProvider;
use Phil\MediaBundle\Infrastructure\UxImage\MediaImageProviderFactory;
use Phil\MediaBundle\Tests\Unit\Fixtures\Database;
use Phil\MediaBundle\Tests\Unit\Fixtures\Images;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\UX\Image\Exception\InvalidArgumentException;
use Symfony\UX\Image\ImageTransformation;
use Symfony\UX\Image\ImageUrlGenerator;
use Symfony\UX\Image\Provider\Dsn;

#[CoversClass(MediaImageProvider::class)]
#[CoversClass(MediaImageProviderFactory::class)]
#[CoversClass(MediaExtension::class)]
final class UxImageTest extends TestCase
{
    private MediaLibrary $library;

    private UrlSigner $signer;

    private MediaExtension $urls;

    private MediaImageProvider $provider;

    protected function setUp(): void
    {
        $repository = new DoctrineMediaRepository(Database::entityManager());
        $clock = new MockClock(new DateTimeImmutable('2026-12-04 12:00 UTC'));
        $this->library = new MediaLibrary($repository, new FilesystemStorage(Images::directory()), new GdImageProcessor(), $clock, [
            'card' => ImageFormat::transforming('card', [Crop::of(300, 200)], widths: [100, 150, 300, 600]),
            'plain' => ImageFormat::of('plain', 100, 100),
        ], ImageFormat::original(widths: [200]));
        $routes = new PhpFileLoader(new FileLocator(\dirname(__DIR__, 3).'/config'))->load('routes.php');
        $routes->addPrefix('/media');

        $this->signer = new UrlSigner('secret');
        $this->urls = new MediaExtension(new UrlGenerator($routes, new RequestContext()), $this->signer, $clock);
        $this->provider = new MediaImageProvider($this->library, $this->urls);
    }

    public function testTheSourceOfARasterImageNamesItsVersionAndItsFormat(): void
    {
        $media = $this->library->upload(Images::file(Images::png(400, 300)), 'a.png');

        self::assertSame($media->id.'/1/card', $this->urls->source($media, 'card'));
        self::assertSame($media->id.'/1/original', $this->urls->source($media));

        $this->library->replace($media, Images::file(Images::jpeg(40, 30)), 'b.jpg');
        self::assertSame($media->id.'/2/a_9', $this->urls->source($media, 'a_9'));
        self::assertSame($media->id.'/2/'.str_repeat('a', 32), $this->urls->source($media, str_repeat('a', 32)));
    }

    public function testOnlyARasterImageHasASource(): void
    {
        $pdf = $this->library->upload(Images::file('%PDF-1.4'), 'a.pdf');

        $this->expectException(InvalidMedia::class);
        $this->expectExceptionMessageIsOrContains('Only a raster image has a source for symfony/ux-image; give media_url() of a application/pdf.');
        $this->urls->source($pdf, 'card');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notFormats(): iterable
    {
        yield 'empty' => [''];
        yield 'upper case' => ['Card'];
        yield 'a digit first' => ['9card'];
        yield 'a dash' => ['ca-rd'];
        yield 'a dot' => ['../card'];
        yield 'a new line after' => ["card\n"];
        yield 'a prefix' => ['/card'];
        yield '33 characters' => [str_repeat('a', 33)];
    }

    #[DataProvider('notFormats')]
    public function testASourceNamesAFormat(string $format): void
    {
        $media = $this->library->upload(Images::file(Images::png(4, 4)), 'a.png');

        $this->expectException(InvalidMedia::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('A format is 1 to 32 lower-case letters, digits or "_"; "%s" is not.', $format));
        $this->urls->source($media, $format);
    }

    public function testAWidthIsBroughtToTheNarrowestDeclaredOneAboveIt(): void
    {
        $media = $this->library->upload(Images::file(Images::png(400, 300)), 'a.png');
        $source = $this->urls->source($media, 'card');

        self::assertSame([
            $this->url($media->id, 1, 'card@100.avif'),
            $this->url($media->id, 1, 'card@100.avif'),
            $this->url($media->id, 1, 'card@150.webp'),
            $this->url($media->id, 1, 'card@150.jpeg'),
            $this->url($media->id, 1, 'card@600.png'),
            $this->url($media->id, 1, 'card.png'),
            $this->url($media->id, 1, 'card.webp'),
            $this->url($media->id, 1, 'card.jpeg'),
        ], [
            $this->provider->generateUrl(new ImageTransformation($source, 1, format: 'avif')),
            $this->provider->generateUrl(new ImageTransformation($source, 100, format: 'avif')),
            $this->provider->generateUrl(new ImageTransformation($source, 101, 999, format: 'webp', quality: 10)),
            $this->provider->generateUrl(new ImageTransformation($source, 150, format: 'jpeg')),
            $this->provider->generateUrl(new ImageTransformation($source, 301, format: 'png')),
            $this->provider->generateUrl(new ImageTransformation($source, 601, format: 'png')),
            $this->provider->generateUrl(new ImageTransformation($source)),
            $this->provider->generateUrl(new ImageTransformation($source, format: 'jpeg')),
        ]);

        $plain = $this->urls->source($media, 'plain');
        self::assertSame($this->url($media->id, 1, 'plain.avif'), $this->provider->generateUrl(new ImageTransformation($plain, 50, format: 'avif')));
    }

    public function testTheOriginalKeepsItsOwnWidths(): void
    {
        $media = $this->library->upload(Images::file(Images::png(400, 300)), 'a.png');
        $this->library->replace($media, Images::file(Images::png(40, 30)), 'b.png');
        $source = $this->urls->source($media);

        self::assertSame([
            $this->url($media->id, 2, 'original'),
            $this->url($media->id, 2, 'original@200.avif'),
            $this->url($media->id, 2, 'original.avif'),
        ], [
            $this->urls->signed($media->id, 2),
            $this->provider->generateUrl(new ImageTransformation($source, 120, format: 'avif')),
            $this->provider->generateUrl(new ImageTransformation($source, 201, format: 'avif')),
        ]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notSources(): iterable
    {
        yield 'a path' => ['images/a.png'];
        yield 'no version' => ['019a5c3e-1f2b-7c4d-8e9f-0a1b2c3d4e5f/card'];
        yield 'version 0' => ['019a5c3e-1f2b-7c4d-8e9f-0a1b2c3d4e5f/0/card'];
        yield 'a version of ten digits' => ['019a5c3e-1f2b-7c4d-8e9f-0a1b2c3d4e5f/1234567890/card'];
        yield 'a version led by zero' => ['019a5c3e-1f2b-7c4d-8e9f-0a1b2c3d4e5f/01/card'];
        yield 'an upper-case identifier' => ['019A5C3E-1F2B-7C4D-8E9F-0A1B2C3D4E5F/1/card'];
        yield 'dashes moved' => ['019a5c3e1-f2b-7c4d-8e9f-0a1b2c3d4e5f/1/card'];
        yield 'a prefix' => ['x/019a5c3e-1f2b-7c4d-8e9f-0a1b2c3d4e5f/1/card'];
        yield 'a suffix' => ['019a5c3e-1f2b-7c4d-8e9f-0a1b2c3d4e5f/1/card/x'];
        yield 'a new line after' => ["019a5c3e-1f2b-7c4d-8e9f-0a1b2c3d4e5f/1/card\n"];
        yield 'an upper-case format' => ['019a5c3e-1f2b-7c4d-8e9f-0a1b2c3d4e5f/1/Card'];
        yield 'a format of 33 characters' => ['019a5c3e-1f2b-7c4d-8e9f-0a1b2c3d4e5f/1/'.str_repeat('a', 33)];
    }

    #[DataProvider('notSources')]
    public function testThePathIsTheSourceOfAMedium(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('"%s" is not the source of a medium: give media_source(medium, format) to the image.', $path));
        $this->provider->generateUrl(new ImageTransformation($path, 100, format: 'webp'));
    }

    public function testTheSourceNamesADeclaredFormat(): void
    {
        try {
            $this->provider->generateUrl(new ImageTransformation('019a5c3e-1f2b-7c4d-8e9f-0a1b2c3d4e5f/123456789/hero', 100, format: 'webp'));
            self::fail('A format that is not declared has no URL.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame('There is no format "hero".', $invalidArgumentException->getMessage());
            self::assertInstanceOf(InvalidMedia::class, $invalidArgumentException->getPrevious());
        }
    }

    public function testTheProviderTakesTheTypesOfTheLibraryAndNoOperation(): void
    {
        self::assertSame(['phil-media', ['webp', 'avif', 'jpeg', 'png'], [], false], [
            $this->provider->getName(),
            $this->provider->getSupportedFormats(),
            $this->provider->getSupportedOperations(),
            $this->provider->supportsAutoFormat(),
        ]);

        $generator = new ImageUrlGenerator($this->provider, ['phil-media']);
        $media = $this->library->upload(Images::file(Images::png(400, 300)), 'a.png');
        self::assertSame($this->url($media->id, 1, 'card@300.avif'), $generator->generate($this->urls->source($media, 'card'), 200, 200, format: 'avif', quality: 40));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The image format "gif" is not supported by the "phil-media" provider (supported: "webp", "avif", "jpeg", "png").');
        $generator->generate($this->urls->source($media, 'card'), 200, format: 'gif');
    }

    public function testTheFactoryMakesTheProviderOfTheOneLibrary(): void
    {
        $factory = new MediaImageProviderFactory($this->library, $this->urls);

        self::assertTrue($factory->supports(new Dsn('phil-media://default')));
        self::assertFalse($factory->supports(new Dsn('imgix://default')));
        self::assertEquals($this->provider, $factory->create(new Dsn(MediaImageProviderFactory::DSN)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function otherLibraries(): iterable
    {
        yield 'no host' => ['phil-media:default', 'The "phil-media" image provider has one library: write "phil-media://default".'];
        yield 'another host' => ['phil-media://cdn', 'The "phil-media" image provider has one library: write "phil-media://default".'];
        yield 'a path' => ['phil-media://default/images', 'The "phil-media" image provider has one library: write "phil-media://default".'];
        yield 'an option' => ['phil-media://default?ttl=60', 'Invalid "phil-media" image provider DSN: the provider takes no option, "ttl" given.'];
    }

    #[DataProvider('otherLibraries')]
    public function testTheFactoryRefusesAnyOtherDsn(string $dsn, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains($message);
        new MediaImageProviderFactory($this->library, $this->urls)->create(new Dsn($dsn));
    }

    private function url(string $id, int $version, string $file): string
    {
        $path = \sprintf('/media/%s/%d/%s', $id, $version, $file);
        // The mark of a format, at its width; the file itself has none.
        $mark = 1 === preg_match('/^(\w+)(?:@(\d+))?\./', $file, $named) ? '&r='.$this->library->addressMark($named[1], isset($named[2]) ? (int) $named[2] : null) : '';

        return $path.'?signature='.$this->signer->signature($path, null).$mark;
    }
}
