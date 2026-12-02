<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Application;

use Phil\GlossaryBundle\Application\Glossary;
use Phil\GlossaryBundle\Application\Rendering\GlossaryLinker;
use Phil\GlossaryBundle\Application\Terminology\SpellingCheck;
use Phil\GlossaryBundle\Application\Terms;
use Phil\GlossaryBundle\Domain\Contract\TermRepositoryInterface;
use Phil\GlossaryBundle\Domain\Exception\InvalidTerm;
use Phil\GlossaryBundle\Domain\Model\Term;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Phil\GlossaryBundle\Infrastructure\Memory\InMemoryTermRepository;
use Phil\GlossaryBundle\Infrastructure\Repository\RepositoryTermSource;
use Phil\GlossaryBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\GlossaryBundle\Tests\Unit\Fixture\FixedUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Terms::class)]
final class TermsTest extends TestCase
{
    use AssertsThrown;

    private InMemoryTermRepository $repository;

    private Glossary $glossary;

    private MockClock $clock;

    private Terms $terms;

    protected function setUp(): void
    {
        $this->repository = new InMemoryTermRepository();
        $urls = new FixedUrls();
        $this->glossary = new Glossary(new RepositoryTermSource($this->repository), $urls, new GlossaryLinker($urls), new SpellingCheck());
        $this->clock = new MockClock('2026-12-01 10:00:00 UTC');
        $this->terms = new Terms($this->repository, $this->glossary, $this->clock);
    }

    public function testDefiningATermIsSeenAtOnce(): void
    {
        $scope = GlossaryScope::of('default', 'fr');
        self::assertSame([], $this->glossary->entries($scope));

        $term = $this->terms->define($scope, GlossaryEntry::create(null, 'ISBN', 'An identifier.'));

        self::assertSame($term, $this->repository->find($scope, 'isbn'));
        self::assertEquals($this->clock->now(), $term->updatedAt());
        self::assertCount(1, $this->glossary->entries($scope));
    }

    public function testDefiningAnExistingSlugRevisesIt(): void
    {
        $scope = GlossaryScope::of('default', 'fr');
        $first = $this->terms->define($scope, GlossaryEntry::create(null, 'ISBN', 'An identifier.'));
        $this->clock->modify('+1 hour');
        $second = $this->terms->define($scope, GlossaryEntry::create(null, 'ISBN', 'The identifier of a book.'));

        self::assertSame($first, $second);
        self::assertSame('The identifier of a book.', $this->glossary->entry($scope, 'isbn')?->definition);
        self::assertEquals($this->clock->now(), $second->updatedAt());
    }

    public function testRevisingMayRenameTheSlug(): void
    {
        $scope = GlossaryScope::of('default', 'fr');
        $term = $this->terms->define($scope, GlossaryEntry::create(null, 'ISBN', 'An identifier.'));
        $renamed = $this->terms->revise($scope, 'isbn', GlossaryEntry::create('isbn-10', 'ISBN-10', 'Ten digits.'));

        self::assertSame($term->id(), $renamed->id());
        self::assertNull($this->glossary->entry($scope, 'isbn'));
        self::assertNotNull($this->glossary->entry($scope, 'isbn-10'));
    }

    public function testRenamingOntoAnotherTermIsRefused(): void
    {
        $scope = GlossaryScope::of('default', 'fr');
        $this->terms->define($scope, GlossaryEntry::create(null, 'ISBN', 'An identifier.'));
        $this->terms->define($scope, GlossaryEntry::create(null, 'ISSN', 'A serial.'));

        self::assertThrown(InvalidTerm::class, 'Another term of "default.fr" is "issn" already.', fn (): mixed => $this->terms->revise($scope, 'isbn', GlossaryEntry::create('issn', 'ISSN', 'Other.')));
    }

    public function testRevisingAnAbsentSlugDefinesIt(): void
    {
        $scope = GlossaryScope::of('default', 'fr');
        $this->terms->revise($scope, 'absent', GlossaryEntry::create(null, 'ISBN', 'An identifier.'));

        self::assertNotNull($this->repository->find($scope, 'isbn'));
        self::assertNull($this->repository->find($scope, 'absent'));
    }

    public function testRemovingATerm(): void
    {
        $scope = GlossaryScope::of('default', 'fr');
        $this->terms->define($scope, GlossaryEntry::create(null, 'ISBN', 'An identifier.'));
        $this->glossary->entries($scope);

        self::assertTrue($this->terms->remove($scope, 'isbn'));
        self::assertSame([], $this->glossary->entries($scope));
        self::assertFalse($this->terms->remove($scope, 'isbn'));
    }

    public function testAFullGlossaryTakesNoNewTerm(): void
    {
        $scope = GlossaryScope::of('default', 'fr');
        $repository = self::createStub(TermRepositoryInterface::class);
        $repository->method('find')->willReturn(null);
        $term = new Term($scope, GlossaryEntry::create(null, 'Book', 'Pages.'), $this->clock->now());
        $repository->method('inScope')->willReturn(array_fill(0, TermRepositoryInterface::MAX_TERMS, $term));
        $terms = new Terms($repository, $this->glossary, $this->clock);

        self::assertThrown(InvalidTerm::class, 'The glossary "default.fr" holds 10000 terms, the most it may.', static fn (): mixed => $terms->define($scope, GlossaryEntry::create(null, 'ISBN', 'An identifier.')));
    }

    public function testOneLessThanFullTakesANewTerm(): void
    {
        $scope = GlossaryScope::of('default', 'fr');
        $repository = $this->createMock(TermRepositoryInterface::class);
        $repository->method('find')->willReturn(null);
        $term = new Term($scope, GlossaryEntry::create(null, 'Book', 'Pages.'), $this->clock->now());
        $repository->method('inScope')->willReturn(array_fill(0, TermRepositoryInterface::MAX_TERMS - 1, $term));
        $repository->expects($this->once())->method('save');

        new Terms($repository, $this->glossary, $this->clock)->define($scope, GlossaryEntry::create(null, 'ISBN', 'An identifier.'));
    }
}
