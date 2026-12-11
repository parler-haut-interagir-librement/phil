<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Infrastructure;

use Phil\GalleryBundle\Infrastructure\Taxonomy\TaxonomyPhotoTerms;
use Phil\Resource\ResourceReference;
use Phil\Slug\Slug;
use Phil\TaxonomyBundle\Domain\Model\Assignment;
use Phil\TaxonomyBundle\Domain\Model\Category;
use Phil\TaxonomyBundle\Domain\Repository\TaxonomyRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaxonomyPhotoTerms::class)]
final class TaxonomyPhotoTermsTest extends TestCase
{
    /** @var list<array{string, list<string>, ?string}> */
    private array $asked = [];

    public function testThePhotosGivenEveryTag(): void
    {
        $terms = new TaxonomyPhotoTerms($this->taxonomy(['tag' => ['lake' => ['p1', 'p2', 'p3'], 'sunset' => ['p2', 'p3', 'p4']]]));

        self::assertSame(['p2', 'p3'], $terms->photosWith(['lake', 'sunset'], []));
        self::assertSame([[Assignment::TAG, ['lake'], 'gallery.photo'], [Assignment::TAG, ['sunset'], 'gallery.photo']], $this->asked);
    }

    public function testThePhotosInACategoryOrBelow(): void
    {
        $root = Category::create(Slug::fromString('trips'));
        $child = Category::create(Slug::fromString('lakes'), $root);
        $other = Category::create(Slug::fromString('city'));
        $terms = new TaxonomyPhotoTerms($this->taxonomy(
            ['category' => [$root->id => ['p1'], $child->id => ['p2'], $other->id => ['p3']], 'tag' => ['lake' => ['p2', 'p3']]],
            [$root->id => $root, $other->id => $other],
            [$root->id => [$root->id, $child->id], $other->id => [$other->id]],
        ));

        self::assertSame(['p1', 'p2', 'p3'], $terms->photosWith([], [$root->id, $other->id, 'gone']));
        self::assertSame([Assignment::CATEGORY, [$root->id, $child->id, $other->id], 'gallery.photo'], $this->asked[0]);
        self::assertSame(['p2', 'p3'], $terms->photosWith(['lake'], [$root->id, $other->id]));
        self::assertSame([], $terms->photosWith(['lake'], ['gone']));
    }

    public function testABranchCountedOnce(): void
    {
        $root = Category::create(Slug::fromString('trips'));
        $child = Category::create(Slug::fromString('lakes'), $root);
        $grandchild = Category::create(Slug::fromString('ponds'), $child);
        $terms = new TaxonomyPhotoTerms($this->taxonomy(
            ['category' => [$root->id => ['p1'], $child->id => ['p2'], $grandchild->id => ['p3']]],
            [$root->id => $root, $child->id => $child],
            [$root->id => [$root->id, $child->id], $child->id => [$child->id, $grandchild->id]],
        ));

        self::assertSame(['p1', 'p2', 'p3'], $terms->photosWith([], [$root->id, $child->id]));
        self::assertSame([Assignment::CATEGORY, [$root->id, $child->id, $grandchild->id], 'gallery.photo'], $this->asked[0]);
    }

    public function testNoTerms(): void
    {
        self::assertSame([], new TaxonomyPhotoTerms($this->taxonomy([]))->photosWith([], []));
        self::assertSame([], $this->asked);
    }

    /**
     * @param array<string, array<string, list<string>>> $resources  the photos by term, by term type
     * @param array<string, Category>                    $categories
     * @param array<string, list<string>>                $branches
     */
    private function taxonomy(array $resources, array $categories = [], array $branches = []): TaxonomyRepository
    {
        $taxonomy = self::createStub(TaxonomyRepository::class);
        $taxonomy->method('resourcesWith')->willReturnCallback(function (string $termType, array $termIds, ?string $kind) use ($resources): array {
            // A repository may read the ids as a list: holes in the keys would bind them out of place.
            self::assertTrue(array_is_list($termIds));
            $termIds = array_values(array_filter($termIds, is_string(...)));
            $this->asked[] = [$termType, $termIds, $kind];
            $found = [];

            foreach ($termIds as $termId) {
                foreach ($resources[$termType][$termId] ?? [] as $photo) {
                    $found[$photo] = ResourceReference::of('gallery.photo', $photo);
                }
            }

            return array_values($found);
        });
        $taxonomy->method('categoriesWithIds')->willReturnCallback(static fn (array $ids): array => array_values(array_filter($categories, static fn (Category $category): bool => \in_array($category->id, $ids, true))));
        $taxonomy->method('branchIds')->willReturnCallback(static fn (Category $category): array => $branches[$category->id]);

        return $taxonomy;
    }
}
