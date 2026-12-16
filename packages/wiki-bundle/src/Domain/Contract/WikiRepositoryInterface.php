<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Contract;

use Phil\WikiBundle\Domain\Model\Category;
use Phil\WikiBundle\Domain\Model\Link;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Redirect;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Domain\ValueObject\WantedPage;

/**
 * Where the pages, their revisions, links, redirects and categories are kept. Each write is saved when the method
 * returns, or when the outermost `transactional()` call returns.
 */
interface WikiRepositoryInterface
{
    /**
     * Runs the work as one unit: every write it makes is saved together, or none when it throws.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function transactional(callable $work): mixed;

    public function find(string $id): ?Page;

    public function findBySlug(string $wiki, string $slug): ?Page;

    public function save(Page $page): void;

    /** Removes the page with its revisions, its links, its categories and the redirects to it. */
    public function remove(Page $page): void;

    /**
     * The pages under a parent, or at the top of the wiki when null, in their order; ties fall to the identifier.
     *
     * @return list<Page>
     */
    public function children(string $wiki, ?string $parentId, int $limit): array;

    /**
     * The pages under any of the parents, by parent, then in their order, at most so many.
     *
     * @param list<string> $parentIds
     *
     * @return list<Page>
     */
    public function childrenOf(string $wiki, array $parentIds, int $limit): array;

    public function countChildren(string $wiki, ?string $parentId): int;

    /**
     * The pages of a wiki, the latest changed first, then by identifier.
     *
     * @return list<Page>
     */
    public function recent(string $wiki, int $limit, int $offset): array;

    /**
     * The titles of the pages of a wiki by slug, in slug order, at most so many; a slug of digits only is an integer
     * key, as PHP makes it.
     *
     * @return array<int|string, string>
     */
    public function titles(string $wiki, int $limit): array;

    /**
     * Which of the slugs a page or a redirect of the wiki holds.
     *
     * @param list<string> $slugs
     *
     * @return list<string>
     */
    public function existingSlugs(string $wiki, array $slugs): array;

    /**
     * The pages no link of the wiki points to, by title then identifier.
     *
     * @return list<Page>
     */
    public function orphans(string $wiki, int $limit, int $offset): array;

    /**
     * The titles linked to from the pages named that no page nor redirect holds, the most linked first, then by slug;
     * the links of the other pages are not counted.
     *
     * @param list<string> $sourceIds
     *
     * @return list<WantedPage>
     */
    public function wanted(string $wiki, array $sourceIds, int $limit, int $offset): array;

    /**
     * The pages of the wiki that link to a title no page nor redirect holds, by identifier.
     *
     * @return list<Page>
     */
    public function wantedSources(string $wiki, int $limit, int $offset): array;

    /**
     * The pages of a wiki in slug order, at most so many.
     *
     * @return list<Page>
     */
    public function bySlug(string $wiki, int $limit): array;

    public function revision(string $pageId, int $number): ?Revision;

    public function saveRevision(Revision $revision): void;

    /**
     * The revisions of a page, the newest first.
     *
     * @return list<Revision>
     */
    public function history(string $pageId, int $limit, int $offset): array;

    /**
     * Gives every revision of an author to another member, and returns how many changed.
     */
    public function reassign(string $author, string $replacement): int;

    /**
     * Replaces the links found in a page.
     *
     * @param list<Link> $links
     */
    public function replaceLinks(string $pageId, array $links): void;

    /**
     * @return list<Link>
     */
    public function linksFrom(string $pageId): array;

    /**
     * The pages of the wiki that link to any of the slugs, by title then identifier, each once.
     *
     * @param list<string> $slugs
     *
     * @return list<Page>
     */
    public function linking(string $wiki, array $slugs, int $limit, int $offset): array;

    public function redirect(string $wiki, string $slug): ?Redirect;

    public function saveRedirect(Redirect $redirect): void;

    public function removeRedirect(Redirect $redirect): void;

    /**
     * @return list<Redirect>
     */
    public function redirectsTo(string $pageId): array;

    /**
     * Replaces the categories of a page.
     *
     * @param list<Category> $categories
     */
    public function replaceCategories(string $pageId, array $categories): void;

    /**
     * @return list<Category>
     */
    public function categoriesOf(string $pageId): array;

    /**
     * The pages filed under a category of the wiki, by its key, by title then identifier.
     *
     * @return list<Page>
     */
    public function inCategory(string $wiki, string $key, int $limit, int $offset): array;
}
