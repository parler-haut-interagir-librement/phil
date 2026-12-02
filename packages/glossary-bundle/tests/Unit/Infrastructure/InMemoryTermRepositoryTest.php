<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\GlossaryBundle\Domain\Contract\TermRepositoryInterface;
use Phil\GlossaryBundle\Domain\Model\Term;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Phil\GlossaryBundle\Infrastructure\Memory\InMemoryTermRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryTermRepository::class)]
final class InMemoryTermRepositoryTest extends TestCase
{
    public function testTheTermsOfAScopeBySlug(): void
    {
        $repository = new InMemoryTermRepository();
        $fr = GlossaryScope::of('default', 'fr');
        $at = new DateTimeImmutable('2026-12-01 10:00:00 UTC');
        $zebra = new Term($fr, GlossaryEntry::create(null, 'Zèbre', 'Stripes.'), $at);
        $abri = new Term($fr, GlossaryEntry::create(null, 'Abri', 'Shelter.'), $at);
        $english = new Term(GlossaryScope::of('default', 'en'), GlossaryEntry::create(null, 'Abri', 'Shelter.'), $at);
        $other = new Term(GlossaryScope::of('rules', 'fr'), GlossaryEntry::create(null, 'Abri', 'Shelter.'), $at);

        foreach ([$zebra, $abri, $english, $other] as $term) {
            $repository->save($term);
        }

        self::assertSame([$abri, $zebra], $repository->inScope($fr));
        self::assertSame($abri, $repository->find($fr, 'abri'));
        self::assertSame($english, $repository->find(GlossaryScope::of('default', 'en'), 'abri'));
        self::assertNull($repository->find($fr, 'nothing'));

        $repository->remove($abri);
        self::assertSame([$zebra], $repository->inScope($fr));
        self::assertNull($repository->find($fr, 'abri'));

        $repository->reset();
        self::assertSame([], $repository->inScope($fr));
    }

    public function testAtMostTheMostTermsAreRead(): void
    {
        $repository = new InMemoryTermRepository();
        $scope = GlossaryScope::of('default', 'fr');
        $at = new DateTimeImmutable('2026-12-01 10:00:00 UTC');

        for ($i = 0; $i <= TermRepositoryInterface::MAX_TERMS; ++$i) {
            $repository->save(new Term($scope, GlossaryEntry::create('t'.$i, 'Term '.$i, 'A term.'), $at));
        }

        self::assertCount(TermRepositoryInterface::MAX_TERMS, $repository->inScope($scope));
    }
}
