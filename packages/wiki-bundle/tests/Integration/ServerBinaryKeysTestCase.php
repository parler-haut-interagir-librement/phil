<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Integration;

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
use Phil\WikiBundle\Domain\Model\Category;
use Phil\WikiBundle\Domain\Model\Link;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Redirect;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\WikiBundle\Infrastructure\Doctrine\DoctrineWikiRepository;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the revisions of `Ann`, `ann`, `ánn` and `Ann` followed by a space, and the wikis `Club` and
 * `club`, stay apart.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private const string PAGE = '01JKT00000000000000000000A';

    private const string OTHER = '01JKT00000000000000000000B';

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
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_wiki_category', 'phil_wiki_link', 'phil_wiki_page', 'phil_wiki_redirect', 'phil_wiki_revision']);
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

        $wiki = new DoctrineWikiRepository($entityManager);
        $at = $this->at('2026-12-02');

        foreach (['ann', 'ánn', 'Ann '] as $author) {
            self::assertSame(0, $wiki->reassign($author, 'former'), $author);
        }

        self::assertNull($wiki->findBySlug('club', 'home'));
        self::assertNull($wiki->redirect('club', 'start'));
        self::assertSame([[], [], [], []], [$wiki->recent('club', 10, 0), $wiki->existingSlugs('club', ['home', 'start']), $wiki->linking('club', ['rules'], 10, 0), $wiki->inCategory('club', 'été', 10, 0)]);

        $page = new Page(self::OTHER, 'club', 'Home', $at);
        $wiki->save($page);
        $wiki->saveRevision(new Revision('01JKR00000000000000000000B', self::OTHER, 1, 'ann', 'Home', '{}', '', $at));
        $wiki->saveRedirect(new Redirect('club', 'start', self::OTHER));
        $wiki->replaceCategories(self::PAGE, [new Category(self::PAGE, 'Club', 'Été'), new Category(self::PAGE, 'Club', 'Ete')]);

        $entityManager->clear();

        self::assertSame([self::PAGE, self::OTHER], [$wiki->findBySlug('Club', 'home')?->id(), $wiki->findBySlug('club', 'home')?->id()]);
        self::assertSame([self::PAGE, self::OTHER], [$wiki->redirect('Club', 'start')?->pageId(), $wiki->redirect('club', 'start')?->pageId()]);
        self::assertSame(['ete', 'été'], array_map(static fn (Category $category): string => $category->key(), $wiki->categoriesOf(self::PAGE)));
        self::assertSame(1, $wiki->reassign('ann', 'former'));
        self::assertSame(['Ann', 'former'], [$wiki->revision(self::PAGE, 1)?->author(), $wiki->revision(self::OTHER, 1)?->author()]);
        self::assertSame(1, $wiki->reassign('Ann', 'former'));
    }

    /**
     * The rows, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $at = $this->at('2026-12-01');
        $entityManager->persist(new Page(self::PAGE, 'Club', 'Home', $at));
        $entityManager->persist(new Revision('01JKR00000000000000000000A', self::PAGE, 1, 'Ann', 'Home', '{}', '', $at));
        $entityManager->persist(new Link(self::PAGE, 'Club', 'rules', 'Rules'));
        $entityManager->persist(new Redirect('Club', 'start', self::PAGE));
        $entityManager->persist(new Category(self::PAGE, 'Club', 'Été'));

        $entityManager->flush();
        $entityManager->clear();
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
