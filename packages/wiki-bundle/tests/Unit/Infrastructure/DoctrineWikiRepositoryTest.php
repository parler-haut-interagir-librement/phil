<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\WikiBundle\Domain\Contract\WikiRepositoryInterface;
use Phil\WikiBundle\Domain\Model\Category;
use Phil\WikiBundle\Domain\Model\Link;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Redirect;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Infrastructure\Doctrine\DoctrineWikiRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;

#[CoversClass(DoctrineWikiRepository::class)]
final class DoctrineWikiRepositoryTest extends RepositoryContract
{
    private EntityManager $entityManager;

    #[Override]
    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
    }

    #[Override]
    protected function store(): WikiRepositoryInterface
    {
        return new DoctrineWikiRepository($this->entityManager);
    }

    #[Override]
    protected function refresh(): void
    {
        $this->entityManager->clear();
    }

    public function testEveryInstantIsKeptInUtc(): void
    {
        $types = [];

        foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            foreach ($metadata->fieldMappings as $field => $mapping) {
                if (str_starts_with($mapping->type, 'datetime')) {
                    $types[$metadata->getName().'::'.$field] = $mapping->type;
                }
            }
        }

        self::assertNotSame([], $types);
        self::assertSame(array_fill_keys(array_keys($types), 'datetime_utc_immutable'), $types);
    }

    public function testTheTables(): void
    {
        self::assertSame(
            ['phil_wiki_page', 'phil_wiki_revision', 'phil_wiki_link', 'phil_wiki_redirect', 'phil_wiki_category'],
            array_map(fn (string $class): string => $this->entityManager->getClassMetadata($class)->getTableName(), [Page::class, Revision::class, Link::class, Redirect::class, Category::class]),
        );
    }

    public function testATransactionThatThrowsSavesNothing(): void
    {
        try {
            $this->store()->transactional(function (): never {
                $this->page(self::P1, 'Page');

                throw new RuntimeException('stop');
            });
        } catch (RuntimeException) {
        }

        $this->entityManager->clear();
        self::assertEquals(0, $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM phil_wiki_page'));
    }

    public function testNoQueryWithoutSlugs(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('createQueryBuilder');
        $repository = new DoctrineWikiRepository($entityManager);

        self::assertSame([], $repository->existingSlugs('w', []));
        self::assertSame([], $repository->linking('w', [], 10, 0));
        self::assertSame([], $repository->childrenOf('w', [], 10));
        self::assertSame([], $repository->childrenOf('w', [self::P1], 0));
    }

    /**
     * @param array<string, string> $order
     */
    private function readingOnly(array $order): DoctrineWikiRepository
    {
        $objects = $this->createMock(EntityRepository::class);
        $objects->expects($this->once())->method('findBy')->with(['pageId' => self::P1], $order)->willReturn([]);
        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($objects);

        return new DoctrineWikiRepository($entityManager);
    }

    public function testTheRowsOfAPageAreReadInTheirOrder(): void
    {
        self::assertSame([], $this->readingOnly(['targetSlug' => 'ASC'])->linksFrom(self::P1));
        self::assertSame([], $this->readingOnly(['slug' => 'ASC'])->redirectsTo(self::P1));
        self::assertSame([], $this->readingOnly(['key' => 'ASC'])->categoriesOf(self::P1));
    }

    public function testReassigningForgetsTheRevisionsLoaded(): void
    {
        $revision = new Revision('01JKR00000000000000000000A', self::P1, 1, 'alice', 'Page', 'x', '', $this->at('2026-12-01 10:00'));
        $this->entityManager->persist($revision);
        $this->entityManager->flush();

        self::assertSame(1, $this->store()->reassign('alice', 'ghost'));
        self::assertSame('ghost', $this->store()->revision(self::P1, 1)?->author());
        self::assertFalse($this->entityManager->contains($revision));
    }

    public function testRemovingSavesWhatWasPendingFirst(): void
    {
        $page = new Page(self::P1, 'w', 'Page', $this->at('2026-12-01 10:00'));
        $this->entityManager->persist($page);
        $this->entityManager->persist(new Revision('01JKR00000000000000000000A', self::P1, 1, 'alice', 'Page', 'x', '', $this->at('2026-12-01 10:00')));

        $this->store()->remove($page);
        $this->entityManager->clear();

        self::assertEquals(0, $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM phil_wiki_revision'));
    }

    public function testReassigningSavesWhatWasPendingFirst(): void
    {
        $this->entityManager->persist(new Revision('01JKR00000000000000000000A', self::P1, 1, 'alice', 'Page', 'x', '', $this->at('2026-12-01 10:00')));

        self::assertSame(1, $this->store()->reassign('alice', 'ghost'));
    }
}
