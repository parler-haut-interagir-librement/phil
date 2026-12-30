<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\WikiBundle\Application\Pages;
use Phil\WikiBundle\Domain\Exception\PageConflict;
use Phil\WikiBundle\Domain\Exception\RevisionNotFound;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Infrastructure\Doctrine\DoctrineWikiRepository;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\WikiBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Two members save one page from two processes: each has an entity manager of its own on the same database.
 */
#[CoversClass(DoctrineWikiRepository::class)]
#[CoversClass(Pages::class)]
final class ConcurrentSavesTest extends TestCase
{
    use AssertsThrown;

    private string $file;

    private EntityManager $managerOfAlice;

    private EntityManager $managerOfBob;

    private World $alice;

    private World $bob;

    private string $pageId;

    #[Override]
    protected function setUp(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'phil-wiki-');
        self::assertIsString($file);
        $this->file = $file;
        $this->managerOfAlice = $this->entityManager();
        $this->managerOfBob = $this->entityManager();
        new SchemaTool($this->managerOfAlice)->createSchema($this->managerOfAlice->getMetadataFactory()->getAllMetadata());
        $this->alice = new World(repository: new DoctrineWikiRepository($this->managerOfAlice));
        $this->bob = new World(repository: new DoctrineWikiRepository($this->managerOfBob));
        $this->pageId = $this->alice->pages->create(World::WIKI, 'alice', 'Page', World::doc('One'))->id();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->managerOfAlice->getConnection()->close();
        $this->managerOfBob->getConnection()->close();
        unlink($this->file);
    }

    public function testAnEditMadeOnTheContentBeforeAnAutosaveIsRefused(): void
    {
        $read = $this->bob->fingerprint($this->pageId, 1);
        $this->managerOfBob->clear();
        self::assertSame(1, $this->alice->pages->autosave($this->pageId, 'alice', static fn (): Document => World::doc('Amended'))->number());

        self::assertThrown(PageConflict::class, 'Revision 1 was amended since the edit was made on it.', fn (): Revision => $this->bob->pages->edit($this->pageId, 'bob', World::doc('Bob'), 1, $read));
        self::assertSame(['Amended'], $this->texts());
    }

    /**
     * Both editors opened revision 1 and save at once: the second is told, opens the newer revision and adds to it.
     */
    public function testTwoSavesAtOnceLoseNoText(): void
    {
        $readByAlice = $this->alice->fingerprint($this->pageId, 1);
        $readByBob = $this->bob->fingerprint($this->pageId, 1);

        self::assertSame(2, $this->alice->pages->edit($this->pageId, 'alice', World::doc('One', 'Alice'), 1, $readByAlice)->number());
        self::assertThrown(PageConflict::class, '', fn (): Revision => $this->bob->pages->edit($this->pageId, 'bob', World::doc('One', 'Bob'), 1, $readByBob));
        self::assertSame(['One', 'Alice'], $this->texts());

        $this->managerOfBob->clear();
        self::assertSame(3, $this->bob->edit($this->pageId, 'bob', World::doc('One', 'Alice', 'Bob'), 2)->number());
        self::assertSame(['One', 'Alice', 'Bob'], $this->texts());
    }

    /**
     * Bob's process read the page before Alice's save: the lock reads it again, and the entity manager stays open to
     * show the newer content.
     */
    public function testAnEditOvertakenAfterItsReadIsRefused(): void
    {
        $this->bob->repository->find($this->pageId);
        $this->bob->repository->revision($this->pageId, 1);

        $this->alice->pages->autosave($this->pageId, 'alice', static fn (): Document => World::doc('Amended'));

        self::assertThrown(PageConflict::class, 'The page was saved by another edit in the meantime.', fn (): Revision => $this->bob->edit($this->pageId, 'bob', World::doc('Bob'), 1));
        self::assertTrue($this->managerOfBob->isOpen());
        self::assertStringContainsString('Amended', $this->bob->repository->revision($this->pageId, 1)?->content() ?? '');
        self::assertSame(['Amended'], $this->texts());
    }

    public function testAnAutosaveOvertakenKeepsBothChanges(): void
    {
        $this->bob->repository->find($this->pageId);
        $this->bob->repository->revision($this->pageId, 1);

        $append = static fn (string $id): callable => static fn (Document $content): Document => $content->withBlocks([...$content->blocks, new Block($id, 'paragraph', ['text' => $id])]);
        $this->alice->edit($this->pageId, 'alice', World::doc('Edited'), 1);

        self::assertSame(3, $this->bob->pages->autosave($this->pageId, 'bob', $append('bob'))->number());
        self::assertSame(['Edited', 'bob'], $this->texts());
    }

    public function testAPageDeletedMeanwhileIsNotSaved(): void
    {
        $this->bob->repository->find($this->pageId);
        $page = $this->alice->repository->find($this->pageId);
        self::assertInstanceOf(Page::class, $page);
        $this->bob->repository->revision($this->pageId, 1);
        $this->alice->repository->remove($page);

        $stale = $this->bob->repository->find($this->pageId);
        self::assertInstanceOf(Page::class, $stale);
        self::assertNull($this->managerOfBob->wrapInTransaction(fn (): ?Revision => new DoctrineWikiRepository($this->managerOfBob)->lockLatest($stale)));
        self::assertThrown(RevisionNotFound::class, '', fn (): Revision => $this->bob->edit($this->pageId, 'bob', World::doc('Bob'), 1));
    }

    public function testAPageDeletedWhileItsAutosaveIsMadeIsReportedMissing(): void
    {
        $this->bob->repository->find($this->pageId);

        self::assertThrown(RevisionNotFound::class, '', fn (): Revision => $this->bob->pages->autosave($this->pageId, 'bob', function (): Document {
            $page = $this->alice->repository->find($this->pageId);
            self::assertInstanceOf(Page::class, $page);
            $this->alice->repository->remove($page);

            return World::doc('Bob');
        }));
    }

    /**
     * @return list<string>
     */
    private function texts(): array
    {
        $this->managerOfAlice->clear();
        $page = $this->alice->repository->find($this->pageId);
        self::assertInstanceOf(Page::class, $page);
        $latest = $this->alice->repository->revision($this->pageId, $page->latestRevision());
        self::assertInstanceOf(Revision::class, $latest);

        return $this->alice->content->texts($this->alice->content->decode($latest->content()));
    }

    private function entityManager(): EntityManager
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        return new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->file]), $configuration);
    }
}
