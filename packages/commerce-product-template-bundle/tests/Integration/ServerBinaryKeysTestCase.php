<?php

declare(strict_types=1);

namespace Phil\CommerceProductTemplateBundle\Tests\Integration;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceProductTemplate\Artwork;
use Phil\CommerceProductTemplate\Design;
use Phil\CommerceProductTemplate\Label;
use Phil\CommerceProductTemplate\LanguageVersion;
use Phil\CommerceProductTemplate\Template;
use Phil\CommerceProductTemplateBundle\Domain\Model\GroupMember;
use Phil\CommerceProductTemplateBundle\Domain\Model\ProductDesign;
use Phil\CommerceProductTemplateBundle\Domain\Model\ProductGroup;
use Phil\CommerceProductTemplateBundle\Domain\Model\ProductTemplate;
use Phil\CommerceProductTemplateBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceProductTemplateBundle\Infrastructure\Doctrine\DesignJsonDefaultListener;
use Phil\CommerceProductTemplateBundle\Infrastructure\Doctrine\DoctrineProductGroupRepository;
use Phil\CommerceProductTemplateBundle\Tests\Unit\Support\Shirts;
use PHPUnit\Framework\TestCase;

/**
 * The module's tables on a real server read from the environment: they are created with the mapping the bundle gives the
 * ORM, codes and SKUs that differ by case each name their own row, and the tables of the version before are migrated with
 * their rows kept.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private ?EntityManager $entityManager = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function tearDown(): void
    {
        $this->entityManager?->getConnection()->close();
        $this->entityManager = null;
    }

    public function testADesignIsStoredWithItsPrintLayoutWithoutADatabaseDefaultOnMySql(): void
    {
        $entityManager = $this->fresh();
        $this->store($entityManager, 'NAQ001', 'unisex');

        self::assertSame([], $entityManager->find(ProductDesign::class, 'NAQ001')?->printLayout());
        self::assertSame(
            $entityManager->getConnection()->getDatabasePlatform() instanceof MySQLPlatform ? null : '[]',
            $this->schema($entityManager)->getTable('phil_commerce_product_design')->getColumn('print_layout')->getDefault(),
        );
    }

    public function testCodesAndSkusThatDifferByCaseNameTheirOwnRows(): void
    {
        $entityManager = $this->fresh();
        $this->store($entityManager, 'NAQ001', 'unisex');
        $groups = new DoctrineProductGroupRepository($entityManager);

        self::assertNull($entityManager->find(ProductDesign::class, 'naq001'));
        self::assertNull($entityManager->find(ProductTemplate::class, 'UNISEX'));
        self::assertNull($groups->find('naq001:unisex'));
        self::assertNull($groups->findMember('naq001-m'));
        self::assertSame([], $groups->membersOf('naq001:unisex'));

        $this->store($entityManager, 'naq001', 'UNISEX');

        foreach (['NAQ001' => 'unisex', 'naq001' => 'UNISEX'] as $design => $template) {
            self::assertSame($design, $entityManager->find(ProductDesign::class, $design)?->design()->code);
            self::assertSame([$design.'-M'], array_map(static fn (GroupMember $member): string => $member->sku, $groups->membersOf($design.':'.$template)));
        }
    }

    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $connection = $entityManager->getConnection();
        $before = $this->entityManager();
        $this->createTables($entityManager, $this->schema($before));
        $before->getConnection()->close();

        $this->store($entityManager, 'NAQ001', 'unisex');
        $tables = array_map(static fn (string $class): string => $entityManager->getClassMetadata($class)->getTableName(), array_keys(BinaryKeysListener::FIELDS));
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), $tables);
        $rows = $read();
        self::assertNotContains([], $rows, 'every table holds a row before the migration');

        $manager = $connection->createSchemaManager();

        foreach ($this->schema($entityManager)->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertSame($rows, $read());

        $this->store($entityManager, 'naq001', 'UNISEX');
        self::assertNotSame($rows, $read());
    }

    /**
     * A design, its template, their group and one member, flushed.
     */
    private function store(EntityManager $entityManager, string $design, string $template): void
    {
        $shirt = Shirts::template();
        $group = ProductGroup::of($design, $template);

        foreach ([
            Shirts::productTemplate(Template::of($template, $shirt->name, $shirt->skuPattern, $shirt->pricing, $shirt->axes(), $shirt->faces(), $shirt->exclusions)),
            ProductDesign::create(Design::of($design, Label::of(['fr' => 'Le gnome']), [LanguageVersion::of('F', 'fr')], [Artwork::of('front', 'art/front.png')])),
            $group,
            GroupMember::of($design.'-M', $group->id, ['size' => 'M'], 'F'),
        ] as $entity) {
            $entityManager->persist($entity);
        }

        $entityManager->flush();
        $entityManager->clear();
    }

    /**
     * The module's tables created afresh: only those, since the server is shared with the tests of other packages.
     */
    private function fresh(): EntityManager
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager, $this->schema($entityManager));

        return $entityManager;
    }

    /**
     * Without the listener, the mapping is that of a version whose keys kept the default collation.
     */
    private function entityManager(?BinaryKeysListener $listener = null): EntityManager
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $entityManager = new EntityManager(DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url)), $config);
        $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new DesignJsonDefaultListener());

        if ($listener instanceof BinaryKeysListener) {
            $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, $listener);
            $this->entityManager = $entityManager;
        }

        return $entityManager;
    }

    private function schema(EntityManager $entityManager): Schema
    {
        return new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());
    }

    private function createTables(EntityManager $entityManager, Schema $schema): void
    {
        $manager = $entityManager->getConnection()->createSchemaManager();
        new SchemaTool($entityManager)->dropSchema($entityManager->getMetadataFactory()->getAllMetadata());

        foreach ($schema->getTables() as $table) {
            $manager->createTable($table);
        }
    }
}
