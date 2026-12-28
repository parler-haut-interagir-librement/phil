<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\MenuBuilderUi\Domain\Model\StoredOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\OutlineEntry;
use Phil\MenuBuilderUi\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\MenuBuilderUi\Infrastructure\Doctrine\DoctrineOutlineRepository;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the menus `Main` and `main`
 * stay apart.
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
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_menu_outline']);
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

        $outlines = new DoctrineOutlineRepository($entityManager);
        self::assertNull($outlines->find('main'));
        self::assertSame(1, $outlines->write('main', $this->outline('Events'), 0, $this->at('2026-12-02')));
        self::assertSame(2, $outlines->write('main', null, 1, $this->at('2026-12-02')));

        foreach (['Main' => [3, $this->outline('Games')], 'main' => [2, null]] as $menu => [$revision, $outline]) {
            $stored = $outlines->find($menu);
            self::assertInstanceOf(StoredOutline::class, $stored, $menu);
            self::assertSame($revision, $stored->revision(), $menu);
            self::assertEquals($outline, $stored->outline(), $menu);
        }
    }

    /**
     * Rows written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $entityManager->persist(new StoredOutline('Main', $this->outline('Games')->toJson(), 3, $this->at('2026-12-01')));
        $entityManager->persist(new StoredOutline('footer', null, 1, $this->at('2026-12-01')));

        $entityManager->flush();
        $entityManager->clear();
    }

    private function outline(string $label): MenuOutline
    {
        return MenuOutline::of(OutlineEntry::of('a', ['en' => $label], 'home'));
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

        $this->connection ??= DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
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
