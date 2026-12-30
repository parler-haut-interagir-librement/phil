<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Integration;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\WikiBundle\Domain\Exception\PageConflict;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Infrastructure\Doctrine\DoctrineWikiRepository;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\WikiBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\TestCase;

/**
 * Two members save one page at once, each on a connection of its own to a real server read from the environment.
 */
abstract class ServerConcurrentSavesTestCase extends TestCase
{
    use AssertsThrown;

    /** @var list<EntityManager> */
    private array $managers = [];

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    /**
     * The statement that makes a connection give up on a lock after a second.
     */
    abstract protected function impatience(): string;

    #[Override]
    protected function tearDown(): void
    {
        foreach ($this->managers as $manager) {
            $manager->getConnection()->close();
        }

        $this->managers = [];
    }

    /**
     * Bob's transaction read the page before Alice's save, as that of a lease of phil/edit-lock-bundle does: on MySQL a
     * plain read would still answer from its snapshot.
     */
    public function testAnAutosaveInATransactionOpenedBeforeKeepsBothChanges(): void
    {
        $alice = $this->entityManager();
        $bob = $this->entityManager();
        $this->createTables($alice);
        $worldOfAlice = new World(repository: new DoctrineWikiRepository($alice));
        $world = new World(repository: new DoctrineWikiRepository($bob));
        $pageId = $worldOfAlice->pages->create(World::WIKI, 'alice', 'Page', World::doc('One'))->id();

        $bob->beginTransaction();
        self::assertInstanceOf(Page::class, $bob->find(Page::class, $pageId));
        self::assertInstanceOf(Revision::class, $world->repository->revision($pageId, 1));
        $worldOfAlice->edit($pageId, 'alice', World::doc('Edited'), 1);

        $saved = $world->pages->autosave($pageId, 'bob', static fn (Document $content): Document => $content->withBlocks([...$content->blocks, new Block('bob', 'paragraph', ['text' => 'Bob'])]));
        $bob->commit();

        self::assertSame(3, $saved->number());
        self::assertSame(['Edited', 'Bob'], $world->content->texts($world->content->decode($saved->content())));
    }

    public function testASaveWaitsForTheOneThatHoldsThePage(): void
    {
        $alice = $this->entityManager();
        $bob = $this->entityManager();
        $this->createTables($alice);
        $pagesOfAlice = new World(repository: new DoctrineWikiRepository($alice))->pages;
        $pageId = $pagesOfAlice->create(World::WIKI, 'alice', 'Page', World::doc('One'))->id();
        $bob->getConnection()->executeStatement($this->impatience());

        $read = new World(repository: new DoctrineWikiRepository($bob))->fingerprint($pageId, 1);

        $alice->beginTransaction();
        $pagesOfAlice->autosave($pageId, 'alice', static fn (): Document => World::doc('Amended'));

        try {
            new World(repository: new DoctrineWikiRepository($bob))->pages->edit($pageId, 'bob', World::doc('Bob'), 1, $read);
            self::fail('A page was saved while another transaction held it.');
        } catch (DriverException) {
        }

        $alice->commit();
        $alice->clear();

        $again = new World(repository: new DoctrineWikiRepository($this->entityManager()))->pages;
        self::assertThrown(PageConflict::class, 'Revision 1 was amended since the edit was made on it.', static fn (): Revision => $again->edit($pageId, 'bob', World::doc('Bob'), 1, $read));

        $revision = new DoctrineWikiRepository($alice)->revision($pageId, 1);
        self::assertStringContainsString('Amended', $revision?->content() ?? '');
    }

    private function entityManager(): EntityManager
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $manager = new EntityManager(DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql'])->parse($url)), $configuration);
        $this->managers[] = $manager;

        return $manager;
    }

    /**
     * Only the tables of the wiki are created afresh: the server is shared with the tests of other packages.
     */
    private function createTables(EntityManager $entityManager): void
    {
        $connection = $entityManager->getConnection();

        foreach (new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata())->getTables() as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table->getObjectName()->toString());
            $connection->createSchemaManager()->createTable($table);
        }
    }
}
