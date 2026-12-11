<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Infrastructure\Taxonomy;

use Override;
use Phil\GalleryBundle\Application\Contract\PhotoTerms;
use Phil\Resource\ResourceReference;
use Phil\TaxonomyBundle\Domain\Model\Assignment;
use Phil\TaxonomyBundle\Domain\Repository\TaxonomyRepository;

/**
 * The photos tagged and filed by phil/taxonomy-bundle, as resources of the kind `gallery.photo`: those given every
 * tag, among those in one of the categories or in a category below one.
 */
final readonly class TaxonomyPhotoTerms implements PhotoTerms
{
    public const string RESOURCE_KIND = 'gallery.photo';

    public function __construct(
        private TaxonomyRepository $taxonomy,
    ) {
    }

    #[Override]
    public function photosWith(array $tags, array $categories): array
    {
        $sets = [];

        foreach ($tags as $tag) {
            $sets[] = $this->photos(Assignment::TAG, [$tag]);
        }

        if ([] !== $categories) {
            $branches = [];

            foreach ($this->taxonomy->categoriesWithIds($categories) as $category) {
                array_push($branches, ...$this->taxonomy->branchIds($category));
            }

            $sets[] = [] === $branches ? [] : $this->photos(Assignment::CATEGORY, array_values(array_unique($branches)));
        }

        if ([] === $sets) {
            return [];
        }

        return array_values(array_intersect(...$sets));
    }

    /**
     * @param list<string> $terms
     *
     * @return list<string>
     */
    private function photos(string $termType, array $terms): array
    {
        return array_map(
            static fn (ResourceReference $resource): string => $resource->id,
            $this->taxonomy->resourcesWith($termType, $terms, self::RESOURCE_KIND),
        );
    }
}
