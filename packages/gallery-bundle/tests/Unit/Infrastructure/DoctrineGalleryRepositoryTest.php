<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Configuration as DbalConfiguration;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Types\TypeRegistry;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\GalleryBundle\Domain\Repository\GalleryRepository;
use Phil\GalleryBundle\Domain\Visibility;
use Phil\GalleryBundle\Infrastructure\Doctrine\DoctrineGalleryRepository;
use Phil\MediaBundle\Domain\ValueObject\MediaId;
use Phil\MediaBundle\Infrastructure\Doctrine\MediaType;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrineGalleryRepository::class)]
#[CoversClass(Album::class)]
#[CoversClass(Photo::class)]
final class DoctrineGalleryRepositoryTest extends RepositoryContract
{
    private EntityManager $entityManager;

    #[Override]
    protected function setUp(): void
    {
        // A configuration without a type provider of its own gives the static registry of DBAL.
        $registry = new DbalConfiguration()->getTypeProvider();
        self::assertInstanceOf(TypeRegistry::class, $registry);

        if (!$registry->has(MediaType::NAME)) {
            $registry->register(MediaType::NAME, MediaType::class);
        }

        $configuration = new Configuration();
        $configuration->setMetadataDriverImpl(new AttributeDriver([\dirname(__DIR__, 3).'/src/Domain/Model']));
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
    }

    public function testTheVisibilityColumnFitsTheLongestVisibility(): void
    {
        self::assertSame(max(array_map(static fn (Visibility $visibility): int => \strlen($visibility->value), Visibility::cases())), $this->entityManager->getClassMetadata(Album::class)->getFieldMapping('visibility')->length);
    }

    #[Override]
    protected function store(): GalleryRepository
    {
        return new DoctrineGalleryRepository($this->entityManager);
    }

    #[Override]
    protected function refresh(): void
    {
        $this->entityManager->clear();
    }

    public function testTheTables(): void
    {
        self::assertSame(
            [Album::TABLE, Photo::TABLE],
            array_map(fn (string $class): string => $this->entityManager->getClassMetadata($class)->getTableName(), [Album::class, Photo::class]),
        );
        self::assertSame(MediaType::NAME, $this->entityManager->getClassMetadata(Photo::class)->getTypeOfField('media'));
    }

    public function testAnAlbumIsRemovedInOneTransaction(): void
    {
        $this->entityManager->getConnection()->executeStatement('CREATE TRIGGER refuse BEFORE DELETE ON '.Album::TABLE." BEGIN SELECT RAISE(ABORT, 'refused'); END");
        $album = new Album(self::id(1), 'Camp', null, 'ana', Visibility::Public, new DateTimeImmutable());
        $this->store()->save($album, new Photo(self::id(10), self::id(1), MediaId::fromString(self::MEDIA), 0, null, new DateTimeImmutable()));

        try {
            $this->store()->remove($album);
            self::fail('The trigger refuses the deletion.');
        } catch (Exception) {
            $this->refresh();
            self::assertNotNull($this->store()->photo(self::id(10)));
        }
    }
}
