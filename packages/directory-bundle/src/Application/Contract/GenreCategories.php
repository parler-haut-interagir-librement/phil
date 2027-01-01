<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application\Contract;

use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\DirectoryBundle\Application\ListingCategory;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;

/**
 * The categories of a genre: those under one category of the site's tree, the branch, named by its key.
 */
interface GenreCategories
{
    /**
     * The identifiers of the categories given, each by its key or its identifier.
     *
     * @param list<string> $categories
     *
     * @return list<string>
     *
     * @throws ListingRefused when one is not in the branch
     */
    public function identifiers(string $branch, array $categories): array;

    /**
     * Puts a listing in exactly these categories of the branch: what its published version says.
     *
     * @param list<string> $categories identifiers
     */
    public function assign(string $branch, ContentReference $listing, array $categories): void;

    /**
     * The identifiers of the listings in a category of the branch, by its key, and in those under it; `null` when the
     * branch has no such category.
     *
     * @return list<string>|null
     */
    public function listingsIn(string $branch, string $category): ?array;

    /**
     * Every category of the branch, in the order of the tree, named in a language.
     *
     * @return list<ListingCategory>
     */
    public function all(string $branch, string $locale): array;

    /**
     * The categories a version of a listing names, in the order of the tree. A category merged into another since then
     * stands for those the listing is in now.
     *
     * @param list<string> $categories identifiers
     *
     * @return list<ListingCategory>
     */
    public function of(string $branch, ContentReference $listing, array $categories, string $locale): array;
}
