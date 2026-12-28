<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Configuration as DbalConfiguration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\DBAL\Types\TypeRegistry;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\GalleryBundle\Application\GalleryMaintenance;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\GalleryBundle\Domain\Visibility;
use Phil\GalleryBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\GalleryBundle\Infrastructure\Doctrine\DoctrineGalleryRepository;
use Phil\GalleryBundle\Tests\Fixture\World;
use Phil\MediaBundle\Domain\ValueObject\MediaId;
use Phil\MediaBundle\Infrastructure\Doctrine\MediaType;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the albums, the events and
 * the photos of `Ann`, `ann` and `ánn` stay apart.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $before = $this->entityManager();
        $this->createTables($before);
        $this->populate($before);

        $connection = $before->getConnection();
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_gallery_album', 'phil_gallery_photo']);
        $rows = $read();
        self::assertNotContains([], $rows);

        $entityManager = $this->entityManager(new BinaryKeysListener());
        $manager = $connection->createSchemaManager();

        foreach ($this->schema($entityManager)->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertEqualsCanonicalizing($rows, $read());

        $gallery = new DoctrineGalleryRepository($entityManager);
        $maintenance = new GalleryMaintenance(new World($gallery)->desk);

        foreach (['ann', 'ánn'] as $member) {
            self::assertSame(['albums' => [], 'photos' => []], $maintenance->export($member), $member);
            $maintenance->forgetMember($member);
        }

        self::assertSame([], $gallery->albumsOfEvent('con-1'));
        $this->write($entityManager, 3, 'ann', 'con-1');
        $entityManager->flush();
        $entityManager->clear();

        foreach (['Ann' => 'Album 1', 'ann' => 'Album 3'] as $member => $title) {
            $export = $maintenance->export($member);
            self::assertSame([$title], array_column($export['albums'], 'title'), $member);
            self::assertCount(1, $export['photos'], $member);
        }

        self::assertSame([['Album 1'], ['Album 3']], array_map(static fn (string $event): array => array_map(static fn (Album $album): string => $album->title(), $gallery->albumsOfEvent($event)), ['Con-1', 'con-1']));

        $maintenance->forgetMember('ann');
        $entityManager->clear();

        self::assertSame(['albums' => [], 'photos' => []], $maintenance->export('ann'));
        self::assertSame(['Album 1'], array_column($maintenance->export('Ann')['albums'], 'title'));
        self::assertCount(1, $maintenance->export('Ann')['photos']);
    }

    /**
     * Rows written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $this->write($entityManager, 1, 'Ann', 'Con-1');
        $this->write($entityManager, 2, 'bob', 'Con-2');

        $entityManager->flush();
        $entityManager->clear();
    }

    /**
     * An album of the member for an event, and the photo they contributed to it.
     */
    private function write(EntityManager $entityManager, int $number, string $member, string $event): void
    {
        $album = new Album(\sprintf('00000000-0000-7000-8000-%012d', $number), 'Album '.$number, null, $member, Visibility::Public, $this->at('2026-12-01'));
        $album->showEvent($event, $this->at('2026-12-01'));

        $entityManager->persist($album);
        $entityManager->persist(new Photo(\sprintf('00000000-0000-7000-8001-%012d', $number), $album->id(), MediaId::fromString('0192f3c4-1d2e-7a3b-8c4d-000000000001'), 0, $member, $this->at('2026-12-01')));
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    /**
     * Without the listener, the mapping is that of the version before, whose keys kept the default collation.
     */
    protected function entityManager(?BinaryKeysListener $listener = null): EntityManager
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        // A configuration without a type provider of its own gives the static registry of DBAL.
        $registry = new DbalConfiguration()->getTypeProvider();
        self::assertInstanceOf(TypeRegistry::class, $registry);

        if (!$registry->has(MediaType::NAME)) {
            $registry->register(MediaType::NAME, MediaType::class);
        }

        $this->connection ??= DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $config = new Configuration();
        $config->setMetadataDriverImpl(new AttributeDriver([\dirname(__DIR__, 2).'/src/Domain/Model']));
        $config->enableNativeLazyObjects(true);

        $entityManager = new EntityManager($this->connection, $config);

        if ($listener instanceof BinaryKeysListener) {
            $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, $listener);
        }

        return $entityManager;
    }

    protected function createTables(EntityManager $entityManager): void
    {
        $tool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    private function schema(EntityManager $entityManager): Schema
    {
        return new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());
    }

    protected function at(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day.' 10:00:00 UTC');
    }
}
