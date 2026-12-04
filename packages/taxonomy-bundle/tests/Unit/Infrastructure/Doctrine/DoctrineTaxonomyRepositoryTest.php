<?php

declare(strict_types=1);

namespace Phil\TaxonomyBundle\Tests\Unit\Infrastructure\Doctrine;

use Phil\TaxonomyBundle\Domain\Model\Category;
use Phil\TaxonomyBundle\Infrastructure\Doctrine\DoctrineTaxonomyRepository;
use Phil\TaxonomyBundle\Tests\Unit\Fixtures\Database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DoctrineTaxonomyRepository::class)]
final class DoctrineTaxonomyRepositoryTest extends TestCase
{
    /**
     * A path holding the wildcards of LIKE, or its escape character, finds its own branch and no other: rows written
     * by hand, since the bundle's identifiers hold none of them.
     */
    public function testTheBranchOfAPathWithWildcardsIsItsOwn(): void
    {
        $entityManager = Database::entityManager();
        $connection = $entityManager->getConnection();

        foreach ([
            ['r_1', null, '/r_1/'],
            ['c', 'r_1', '/r_1/c/'],
            ['rx1', null, '/rx1/'],
            ['d', 'rx1', '/rx1/d/'],
            ['p%', null, '/p%/'],
            ['pq', null, '/pq/'],
            ['e!', null, '/e!/'],
            ['f', 'e!', '/e!/f/'],
        ] as $position => [$id, $parent, $path]) {
            $connection->insert('phil_taxonomy_category', ['id' => $id, 'category_key' => $id, 'parent' => $parent, 'path' => $path, 'position' => $position]);
        }

        $repository = new DoctrineTaxonomyRepository($entityManager);
        $branch = static function (string $id) use ($entityManager, $repository): array {
            $ids = $repository->branchIds($entityManager->find(Category::class, $id) ?? self::fail(\sprintf('No category %s.', $id)));
            sort($ids);

            return $ids;
        };

        self::assertSame(['c', 'r_1'], $branch('r_1'));
        self::assertSame(['p%'], $branch('p%'));
        self::assertSame(['e!', 'f'], $branch('e!'));
        self::assertSame(['d', 'rx1'], $branch('rx1'));
    }
}
