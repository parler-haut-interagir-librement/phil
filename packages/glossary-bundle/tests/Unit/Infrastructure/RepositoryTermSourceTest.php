<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\GlossaryBundle\Domain\Model\Term;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Phil\GlossaryBundle\Infrastructure\Memory\InMemoryTermRepository;
use Phil\GlossaryBundle\Infrastructure\Repository\RepositoryTermSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RepositoryTermSource::class)]
final class RepositoryTermSourceTest extends TestCase
{
    public function testTheEntriesOfTheRepositoryAreReadEachTime(): void
    {
        $repository = new InMemoryTermRepository();
        $source = new RepositoryTermSource($repository);
        $scope = GlossaryScope::of('default', 'fr');

        self::assertSame([], $source->entries($scope));
        $repository->save(new Term($scope, GlossaryEntry::create(null, 'ISBN', 'An identifier.'), new DateTimeImmutable()));
        $repository->save(new Term(GlossaryScope::of('default', 'en'), GlossaryEntry::create(null, 'Book', 'Pages.'), new DateTimeImmutable()));

        $source->invalidate($scope);

        self::assertEquals([GlossaryEntry::create(null, 'ISBN', 'An identifier.')], $source->entries($scope));
    }
}
