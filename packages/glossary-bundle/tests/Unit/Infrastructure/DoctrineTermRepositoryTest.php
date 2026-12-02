<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\GlossaryBundle\Domain\Contract\TermRepositoryInterface;
use Phil\GlossaryBundle\Domain\Model\Term;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Phil\GlossaryBundle\Infrastructure\Doctrine\DoctrineTermRepository;
use Phil\GlossaryBundle\Infrastructure\Doctrine\TablePrefixListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use stdClass;

#[CoversClass(DoctrineTermRepository::class)]
#[CoversClass(TablePrefixListener::class)]
final class DoctrineTermRepositoryTest extends TestCase
{
    private function entityManager(string $prefix = TablePrefixListener::DEFAULT): EntityManager
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $events = new EventManager();
        $events->addEventListener(Events::loadClassMetadata, new TablePrefixListener($prefix));

        $entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration, $events);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        return $entityManager;
    }

    public function testTermsAreKeptReadAndRemoved(): void
    {
        $entityManager = $this->entityManager();
        $repository = new DoctrineTermRepository($entityManager);
        $scope = GlossaryScope::of('default', 'fr');
        $at = new DateTimeImmutable('2026-12-01 10:00:00');
        $entry = GlossaryEntry::create(null, 'ISBN', 'An identifier.', ['ISBNs'], ['Isbn'], 'International Standard Book Number', true, false, 'fr');

        $repository->save(new Term($scope, GlossaryEntry::create(null, 'Zèbre', 'Stripes.'), $at));
        $repository->save(new Term($scope, $entry, $at));
        $repository->save(new Term(GlossaryScope::of('default', 'en'), GlossaryEntry::create(null, 'Abri', 'Shelter.'), $at));

        $entityManager->clear();

        self::assertSame(['isbn', 'zebre'], array_map(static fn (Term $term): string => $term->slug(), $repository->inScope($scope)));
        $found = $repository->find($scope, 'isbn');
        self::assertNotNull($found);
        self::assertEquals($entry, $found->entry());
        self::assertEquals($at, $found->updatedAt());
        self::assertNull($repository->find($scope, 'abri'));

        $repository->remove($found);
        $entityManager->clear();
        self::assertNull($repository->find($scope, 'isbn'));
        self::assertSame('phil_glossary_term', $entityManager->getClassMetadata(Term::class)->getTableName());
    }

    public function testTheTableTakesThePrefix(): void
    {
        $entityManager = $this->entityManager('app_words');

        self::assertSame('app_words_term', $entityManager->getClassMetadata(Term::class)->getTableName());
        self::assertTrue($entityManager->getConnection()->createSchemaManager()->tablesExist(['app_words_term']));
    }

    public function testASlugIsUniqueInItsScope(): void
    {
        $entityManager = $this->entityManager();
        $repository = new DoctrineTermRepository($entityManager);
        $at = new DateTimeImmutable('2026-12-01 10:00:00');
        $repository->save(new Term(GlossaryScope::of('default', 'fr'), GlossaryEntry::create(null, 'ISBN', 'One.'), $at));
        $repository->save(new Term(GlossaryScope::of('rules', 'fr'), GlossaryEntry::create(null, 'ISBN', 'Two.'), $at));

        $this->expectException(UniqueConstraintViolationException::class);
        $repository->save(new Term(GlossaryScope::of('default', 'fr'), GlossaryEntry::create(null, 'ISBN', 'Three.'), $at));
    }

    public function testTheTermsAreAskedForByScopeInTheOrderOfTheirSlugs(): void
    {
        $scope = GlossaryScope::of('rules', 'fr');
        $found = [];
        $one = null;
        $objects = $this->createMock(EntityRepository::class);
        $objects->expects($this->once())->method('findBy')
            ->with(['glossary' => 'rules', 'locale' => 'fr'], ['slug' => 'ASC'], TermRepositoryInterface::MAX_TERMS)
            ->willReturn($found);
        $objects->expects($this->once())->method('findOneBy')->with(['glossary' => 'rules', 'locale' => 'fr', 'slug' => 'isbn'])->willReturn($one);
        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($objects);
        $repository = new DoctrineTermRepository($entityManager);

        self::assertSame([], $repository->inScope($scope));
        self::assertNull($repository->find($scope, 'isbn'));
    }

    public function testAnotherEntityKeepsItsTable(): void
    {
        $entityManager = self::createStub(EntityManagerInterface::class);
        $metadata = new ClassMetadata(stdClass::class);
        new TablePrefixListener('app_words')->loadClassMetadata(new LoadClassMetadataEventArgs($metadata, $entityManager));

        self::assertFalse(new ReflectionProperty($metadata, 'table')->isInitialized($metadata));
    }
}
