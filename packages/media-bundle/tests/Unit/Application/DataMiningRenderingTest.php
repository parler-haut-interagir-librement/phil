<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Application;

use Phil\CreationDisclosure\DigitalSourceType;
use Phil\MediaBundle\Application\ImageFormat;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Application\Xmp\SourceTypeXmp;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Infrastructure\CreationDisclosure\CreationDisclosureSourceType;
use Phil\MediaBundle\Infrastructure\Doctrine\DoctrineMediaRepository;
use Phil\MediaBundle\Infrastructure\Image\GdImageProcessor;
use Phil\MediaBundle\Infrastructure\Storage\FilesystemStorage;
use Phil\MediaBundle\Tests\Unit\Fixtures\Database;
use Phil\MediaBundle\Tests\Unit\Fixtures\Images;
use Phil\MediaBundle\Tests\Unit\Fixtures\Metadata;
use Phil\MediaBundle\Tests\Unit\Fixtures\ReservedMining;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\NativeClock;

#[CoversClass(MediaLibrary::class)]
#[CoversClass(SourceTypeXmp::class)]
final class DataMiningRenderingTest extends TestCase
{
    private const string PROHIBITED = 'http://ns.useplus.org/ldf/vocab/DMI-PROHIBITED-AIMLTRAINING';

    private const string GENERATED = Metadata::URI.'trainedAlgorithmicMedia';

    private string $directory;

    private ReservedMining $mining;

    private MediaLibrary $library;

    protected function setUp(): void
    {
        $this->directory = Images::directory();
        $this->mining = new ReservedMining();
        $this->library = new MediaLibrary(new DoctrineMediaRepository(Database::entityManager()), new FilesystemStorage($this->directory), new GdImageProcessor(), new NativeClock(), ['thumb' => ImageFormat::of('thumb', 40, 40)], sourceTypes: new CreationDisclosureSourceType(), dataMining: $this->mining);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function types(): iterable
    {
        foreach (array_keys(MediaLibrary::TYPES) as $type) {
            yield $type => [$type];
        }
    }

    #[DataProvider('types')]
    public function testARenderingCarriesTheReservationBesideTheSourceTypeInOnePacket(string $type): void
    {
        $media = $this->upload();
        $media->disclose(DigitalSourceType::TrainedAlgorithmicMedia);

        $this->mining->reserve($media, self::PROHIBITED, 'Ask first.');

        $rendered = $this->library->rendered($media, 'thumb', $type);

        self::assertCount(1, Metadata::packets($rendered));
        self::assertSame([SourceTypeXmp::XMP_PROPERTY => self::GENERATED, SourceTypeXmp::DATA_MINING_PROPERTY => self::PROHIBITED, 'plus:OtherConstraints' => 'Ask first.'], Metadata::properties(Metadata::packets($rendered)[0]));
        self::assertSame($rendered, $this->library->rendered($media, 'thumb', $type));
    }

    public function testAReservationAloneIsWrittenWithoutASourceType(): void
    {
        $media = $this->upload();
        $this->mining->reserve($media, self::PROHIBITED);

        $rendered = $this->library->rendered($media, 'thumb', 'png');

        self::assertSame([SourceTypeXmp::DATA_MINING_PROPERTY => self::PROHIBITED], Metadata::properties(Metadata::packets($rendered)[0]));
        self::assertFileExists(\sprintf('%s/formats/%s/1/thumb-50-50-%s-%s.png', $this->directory, $media->id, $this->library->format('thumb')->fingerprint(), hash('xxh3', SourceTypeXmp::packet(null, self::PROHIBITED))));
    }

    public function testDeclaringOrChangingTheReservationRendersAnew(): void
    {
        $media = $this->upload();
        $media->disclose(DigitalSourceType::TrainedAlgorithmicMedia);

        $marked = $this->library->rendered($media, 'thumb', 'webp');
        $this->mining->reserve($media, self::PROHIBITED);
        $reserved = $this->library->rendered($media, 'thumb', 'webp');
        $this->mining->reserve($media, self::PROHIBITED, 'Ask first.');
        $constrained = $this->library->rendered($media, 'thumb', 'webp');

        self::assertStringNotContainsString('DataMining', $marked);
        self::assertStringContainsString(self::PROHIBITED, $reserved);
        self::assertStringNotContainsString('Ask first.', $reserved);
        self::assertStringContainsString('Ask first.', $constrained);
        $files = glob(\sprintf('%s/formats/%s/1/*', $this->directory, $media->id));
        self::assertIsArray($files);
        self::assertCount(3, $files);
        self::assertContains(\sprintf('%s/formats/%s/1/thumb-50-50-%s-%s.webp', $this->directory, $media->id, $this->library->format('thumb')->fingerprint(), hash('xxh3', self::GENERATED)), $files);
        self::assertContains(\sprintf('%s/formats/%s/1/thumb-50-50-%s-%s.webp', $this->directory, $media->id, $this->library->format('thumb')->fingerprint(), hash('xxh3', SourceTypeXmp::packet(self::GENERATED, self::PROHIBITED, 'Ask first.'))), $files);
    }

    public function testThePublicOriginalKeepsOnlyItsSourceTypeAndReservation(): void
    {
        $jpeg = Images::jpeg(60, 40);
        $media = $this->upload("\xFF\xD8".Metadata::exifWithGps().substr($jpeg, 2), 'photo.jpg');
        $this->mining->reserve($media, self::PROHIBITED);

        $served = $this->library->publicOriginal($media);

        self::assertStringNotContainsString('Exif', $served);
        self::assertSame([SourceTypeXmp::DATA_MINING_PROPERTY => self::PROHIBITED], Metadata::properties(Metadata::packets($served)[0]));
        self::assertFileExists(\sprintf('%s/formats/%s/1/original-stripped-%s', $this->directory, $media->id, hash('xxh3', SourceTypeXmp::packet(null, self::PROHIBITED))));
    }

    public function testTheConstraintsAreReadOnlyWithATerm(): void
    {
        $media = $this->upload();
        $media->disclose(DigitalSourceType::TrainedAlgorithmicMedia);

        $this->library->rendered($media, 'thumb', 'png');

        self::assertSame(0, $this->mining->constraintsRead);
    }

    private function upload(string $contents = '', string $filename = 'a.png'): Media
    {
        $path = $this->directory.'/upload-'.bin2hex(random_bytes(4));
        file_put_contents($path, '' === $contents ? Images::png() : $contents);

        return $this->library->upload($path, $filename);
    }
}
