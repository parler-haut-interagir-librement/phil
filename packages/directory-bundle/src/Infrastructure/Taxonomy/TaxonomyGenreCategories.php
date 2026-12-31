<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Taxonomy;

use Override;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\DirectoryBundle\Application\Contract\GenreCategories;
use Phil\DirectoryBundle\Application\ListingCategory;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\Resource\ResourceReference;
use Phil\TaxonomyBundle\Application\CategoryNode;
use Phil\TaxonomyBundle\Application\Taxonomy;
use Phil\TaxonomyBundle\Domain\Model\Category;
use Phil\TaxonomyBundle\Domain\Repository\TaxonomyRepository;

/**
 * `GenreCategories` on the tree of phil/taxonomy-bundle: a listing is the resource `listing`, and the categories it has
 * outside the branch are never touched.
 */
final readonly class TaxonomyGenreCategories implements GenreCategories
{
    public function __construct(
        private Taxonomy $taxonomy,
        private TaxonomyRepository $repository,
    ) {
    }

    #[Override]
    public function identifiers(string $branch, array $categories): array
    {
        $root = $this->repository->categoryByKey($branch);
        $identifiers = [];

        foreach (array_unique($categories) as $given) {
            $category = $this->repository->category($given) ?? $this->repository->categoryByKey($given);

            if (!$root instanceof Category || !$category instanceof Category || !$root->isAncestorOf($category)) {
                throw ListingRefused::because(\sprintf('The category "%s" is not one of those under "%s".', $given, $branch));
            }

            $identifiers[$category->id] = $category->id;
        }

        return array_values($identifiers);
    }

    #[Override]
    public function assign(string $branch, ContentReference $listing, array $categories): void
    {
        $root = $this->repository->categoryByKey($branch);
        $elsewhere = array_filter(
            $this->taxonomy->categoriesOf($this->resource($listing)),
            static fn (Category $category): bool => !$root instanceof Category || !$root->isAncestorOf($category),
        );

        $this->taxonomy->categorize($this->resource($listing), [...array_values($elsewhere), ...$this->current($root, $listing, $categories)]);
    }

    #[Override]
    public function listingsIn(string $branch, string $category): ?array
    {
        $root = $this->repository->categoryByKey($branch);
        $found = $this->repository->categoryByKey($category);

        if (!$root instanceof Category || !$found instanceof Category || !$root->isAncestorOf($found)) {
            return null;
        }

        return array_map(static fn (ResourceReference $resource): string => $resource->id, $this->taxonomy->categorizedIn($found, resourceKind: 'listing'));
    }

    #[Override]
    public function all(string $branch, string $locale): array
    {
        return $this->flat($this->children($this->taxonomy->tree($locale), $branch), 0);
    }

    #[Override]
    public function of(string $branch, ContentReference $listing, array $categories, string $locale): array
    {
        $ids = array_map(static fn (Category $category): string => $category->id, $this->current($this->repository->categoryByKey($branch), $listing, $categories));

        return array_values(array_filter($this->all($branch, $locale), static fn (ListingCategory $category): bool => \in_array($category->id, $ids, true)));
    }

    /**
     * The categories a version names that are still in the branch. When one is gone — merged into another, which took
     * its listings —, those the listing is in now come with them.
     *
     * @param list<string> $ids
     *
     * @return list<Category>
     */
    private function current(?Category $root, ContentReference $listing, array $ids): array
    {
        $categories = $this->repository->categoriesWithIds($ids);

        if (\count($categories) < \count($ids)) {
            $categories = [...$categories, ...$this->taxonomy->categoriesOf($this->resource($listing))];
        }

        return array_values(array_filter($categories, static fn (Category $category): bool => $root instanceof Category && $root->isAncestorOf($category)));
    }

    /**
     * The nodes under the category of a key.
     *
     * @param list<CategoryNode> $nodes
     *
     * @return list<CategoryNode>
     */
    private function children(array $nodes, string $key): array
    {
        foreach ($nodes as $node) {
            $found = $node->category->key() === $key ? $node->children : $this->children($node->children, $key);

            if ([] !== $found) {
                return $found;
            }
        }

        return [];
    }

    /**
     * @param list<CategoryNode> $nodes
     *
     * @return list<ListingCategory>
     */
    private function flat(array $nodes, int $depth): array
    {
        $categories = [];

        foreach ($nodes as $node) {
            $categories = [...$categories, new ListingCategory($node->category->id, $node->category->key(), $node->name, $depth), ...$this->flat($node->children, $depth + 1)];
        }

        return $categories;
    }

    private function resource(ContentReference $listing): ResourceReference
    {
        return ResourceReference::of($listing->resourceKey, $listing->resourceId);
    }
}
