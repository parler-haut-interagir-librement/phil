<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidAd;
use Phil\ClassifiedsBundle\Integration\Media\MediaPhotoStore;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\Images;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Application\UrlSigner;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\Model\MediaCollection;
use Phil\MediaBundle\Infrastructure\Doctrine\DoctrineMediaRepository;
use Phil\MediaBundle\Infrastructure\Image\GdImageProcessor;
use Phil\MediaBundle\Infrastructure\Storage\FilesystemStorage;
use Phil\MediaBundle\Infrastructure\Twig\MediaExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(MediaPhotoStore::class)]
final class MediaPhotoStoreTest extends TestCase
{
    private string $directory;

    private DoctrineMediaRepository $media;

    private MediaLibrary $library;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-classifieds-media-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname((string) new ReflectionClass(Media::class)->getFileName())], true);
        $configuration->enableNativeLazyObjects(true);

        $entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $this->media = new DoctrineMediaRepository($entityManager);
        $this->library = new MediaLibrary($this->media, new FilesystemStorage($this->directory.'/files'), new GdImageProcessor(), new MockClock(World::NOW), maxBytes: 5_000);
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testAPhotoIsKeptWithoutTheNameOfItsFile(): void
    {
        $store = $this->store();
        $first = $store->add($this->image('IMG_ada_kitchen.png'));
        $second = $store->add($this->image('b.png'));
        $kept = $this->media->get($first);

        self::assertSame(['photo', 'ads', 'Classified ads'], [$kept?->file()->filename, $kept?->collection()?->key, $kept?->collection()?->name()]);
        self::assertSame($kept?->collection(), $this->media->get($second)?->collection());
        self::assertCount(1, $this->media->collections());
        self::assertSame([$first, $second], array_keys($store->images($first, 'gone', $second)));
    }

    public function testTheWholeImageHasASizeAndAFormatHasNone(): void
    {
        $id = $this->store()->add($this->image('a.png'));
        $whole = $this->store()->images($id)[$id];
        $thumb = $this->store('thumb')->images($id)[$id];

        self::assertSame([8, 6, null, null], [$whole->width, $whole->height, $thumb->width, $thumb->height]);
        self::assertStringContainsString('/'.$id.'/1/original.webp?signature=', $whole->url);
        self::assertStringContainsString('/'.$id.'/1/thumb.webp?signature=', $thumb->url);
        self::assertSame([], $this->store()->images());
    }

    public function testAMediumOfAnotherCollectionIsLeftAlone(): void
    {
        $logo = MediaCollection::create('logos', 'Logos');
        $this->media->save($logo);
        $image = $this->image('a.png');
        $foreign = $this->library->upload($image, 'logo.png', $logo)->id;
        $loose = $this->library->upload($image, 'loose.png')->id;
        $photo = $this->store()->add($image);

        self::assertSame([$photo], array_keys($this->store()->images($foreign, $loose, $photo)));
        $this->store()->remove($foreign, $loose, $photo, 'gone');
        self::assertSame([true, true, false], [$this->media->get($foreign) instanceof Media, $this->media->get($loose) instanceof Media, $this->media->get($photo) instanceof Media]);
        $this->store()->remove();
    }

    /**
     * The library has bounds of its own, lower than those of the ads.
     */
    public function testAPhotoTheLibraryRefusesIsARefusalOfTheAd(): void
    {
        $path = $this->directory.'/heavy.png';
        file_put_contents($path, str_pad((string) file_get_contents($this->image('a.png')), 5_001, "\0"));

        try {
            $this->store()->add($path);
            self::fail('The library took the photo.');
        } catch (InvalidAd $invalidAd) {
            self::assertSame(AdProblem::InvalidPhoto, $invalidAd->problem);
            self::assertInstanceOf(InvalidMedia::class, $invalidAd->getPrevious());
        }
    }

    private function store(string $format = 'original'): MediaPhotoStore
    {
        $routes = new RouteCollection();
        $routes->add('phil_media_format', new Route('/{id}/{version}/{format}.{type}'));

        $clock = new MockClock(World::NOW);

        return new MediaPhotoStore($this->library, $this->media, new MediaExtension(new UrlGenerator($routes, new RequestContext()), new UrlSigner('a secret for the tests only'), $clock), 'ads', $format);
    }

    private function image(string $name): string
    {
        $path = $this->directory.'/'.$name;
        Images::png($path, 8, 6);

        return $path;
    }
}
