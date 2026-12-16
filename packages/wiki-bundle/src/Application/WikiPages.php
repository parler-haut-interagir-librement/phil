<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Application;

use Phil\WikiBundle\Domain\Enum\WikiAction;
use Phil\WikiBundle\Domain\Exception\ActionNotAllowed;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Exception\PageNotFound;
use Phil\WikiBundle\Domain\Exception\RevisionNotFound;
use Phil\WikiBundle\Domain\Identifier;
use Phil\WikiBundle\Domain\Model\Category;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Redirect;
use Phil\WikiBundle\Domain\Slugs;
use Phil\WikiBundle\Domain\ValueObject\WantedPage;

/**
 * What a reader sees of a wiki: a page by its slug, following a redirect, its ancestors and children, the pages that
 * link to it, the pages of a category, the latest changes, and the maintenance lists — wanted pages and orphans.
 *
 * Each listing holds only the pages the policy lets the reader read: a page the reader may not open never takes a place
 * in a list, nor gives away its title. The service holds no state between calls.
 */
final readonly class WikiPages
{
    /** The most titles compared when suggesting a page for a mistyped one. */
    public const int MAX_SUGGESTION_SCAN = 5_000;

    /** The most pages read to fill one filtered listing, whatever the policy leaves out. */
    public const int MAX_SCAN = 1_000;

    public function __construct(
        private WikiAccess $access,
        private Levels $levels,
    ) {
    }

    /**
     * A page by its slug or its title, or the page a former slug redirects to.
     *
     * @throws PageNotFound     when neither a page nor a redirect holds the slug
     * @throws ActionNotAllowed when the policy refuses the reader the page
     */
    public function open(string $wiki, string $slugOrTitle, ?string $reader = null): PageView
    {
        $wiki = Identifier::wiki($wiki);

        try {
            $slug = Slugs::of($slugOrTitle);
        } catch (InvalidWiki) {
            throw PageNotFound::of($slugOrTitle);
        }

        $repository = $this->access->repository;
        $page = $repository->findBySlug($wiki, $slug);
        $redirectedFrom = null;

        if (!$page instanceof Page) {
            $redirect = $repository->redirect($wiki, $slug) ?? throw PageNotFound::of($slugOrTitle);
            $page = $repository->find($redirect->pageId()) ?? throw PageNotFound::of($slugOrTitle);
            $redirectedFrom = $slug;
        }

        return $this->view($page, $reader, $redirectedFrom);
    }

    /**
     * A page by its identifier.
     */
    public function get(string $pageId, ?string $reader = null): PageView
    {
        return $this->view($this->access->page($pageId), $reader);
    }

    /**
     * The pages above a page, from the top of the wiki down to its parent.
     *
     * @return list<Page>
     */
    public function ancestors(string $pageId, ?string $reader = null): array
    {
        $page = $this->readable($pageId, $reader);
        $ancestors = [];

        for ($parentId = $page->parentId(); null !== $parentId && \count($ancestors) <= Levels::MAX_DEPTH;) {
            $parent = $this->access->repository->find($parentId);

            if (!$parent instanceof Page) {
                break;
            }

            array_unshift($ancestors, $parent);
            $parentId = $parent->parentId();
        }

        return $ancestors;
    }

    /**
     * The pages under a page, or at the top of the wiki when the page is null, in their order.
     *
     * @return list<Page>
     */
    public function children(string $wiki, ?string $pageId, ?string $reader = null, int $limit = Identifier::MAX_PAGE): array
    {
        $wiki = Identifier::wiki($wiki);
        Identifier::page($limit, 0);
        $this->access->allow(WikiAction::Read, $reader, $wiki);
        $parentId = null === $pageId ? null : $this->readable($pageId, $reader)->id();

        return $this->filter($this->access->repository->children($wiki, $parentId, Pages::MAX_CHILDREN), $reader, $limit);
    }

    /**
     * The pages that link to a page, by its slug or by a former slug that redirects to it, by title.
     *
     * @return list<Page>
     */
    public function backlinks(string $pageId, ?string $reader = null, int $limit = 50, int $offset = 0): array
    {
        Identifier::page($limit, $offset);
        $page = $this->readable($pageId, $reader);
        $slugs = [$page->slug(), ...array_map(static fn (Redirect $redirect): string => $redirect->slug(), $this->access->repository->redirectsTo($page->id()))];

        return $this->filtered(fn (int $size, int $from): array => $this->access->repository->linking($page->wiki(), $slugs, $size, $from), $reader, $limit, $offset);
    }

    /**
     * The pages of the wiki, the latest changed first.
     *
     * @return list<Page>
     */
    public function recent(string $wiki, ?string $reader = null, int $limit = 50, int $offset = 0): array
    {
        $wiki = $this->listable($wiki, $reader, $limit, $offset);

        return $this->filtered(fn (int $size, int $from): array => $this->access->repository->recent($wiki, $size, $from), $reader, $limit, $offset);
    }

    /**
     * The pages filed under a category, by title.
     *
     * @return list<Page>
     */
    public function category(string $wiki, string $category, ?string $reader = null, int $limit = 50, int $offset = 0): array
    {
        $wiki = $this->listable($wiki, $reader, $limit, $offset);
        $key = Category::keyOf(Identifier::category($category));

        return $this->filtered(fn (int $size, int $from): array => $this->access->repository->inCategory($wiki, $key, $size, $from), $reader, $limit, $offset);
    }

    /**
     * The categories a page is filed under.
     *
     * @return list<Category>
     */
    public function categoriesOf(string $pageId, ?string $reader = null): array
    {
        return $this->access->repository->categoriesOf($this->readable($pageId, $reader)->id());
    }

    /**
     * The pages no link points to.
     *
     * @return list<Page>
     */
    public function orphans(string $wiki, ?string $reader = null, int $limit = 50, int $offset = 0): array
    {
        $wiki = $this->listable($wiki, $reader, $limit, $offset);

        return $this->filtered(fn (int $size, int $from): array => $this->access->repository->orphans($wiki, $size, $from), $reader, $limit, $offset);
    }

    /**
     * The titles linked to while no page holds them, the most linked first, counting only the links of the pages the
     * reader may read — of the first of them by identifier, at most the most pages read for a listing.
     *
     * @return list<WantedPage>
     */
    public function wanted(string $wiki, ?string $reader = null, int $limit = 50, int $offset = 0): array
    {
        $wiki = $this->listable($wiki, $reader, $limit, $offset);
        $repository = $this->access->repository;
        $sources = $this->filtered(static fn (int $size, int $from): array => $repository->wantedSources($wiki, $size, $from), $reader, self::MAX_SCAN, 0);

        return $repository->wanted($wiki, array_map(static fn (Page $page): string => $page->id(), $sources), $limit, $offset);
    }

    /**
     * The pages whose slug is close to that of a title no page holds — a link with a typo —, the closest first, at most
     * so many. A slug of a page or a redirect gives no suggestion.
     *
     * @return list<Page>
     */
    public function suggest(string $wiki, string $title, ?string $reader = null, int $limit = 5): array
    {
        $wiki = $this->listable($wiki, $reader, $limit, 0);

        try {
            $slug = Slugs::of($title);
        } catch (InvalidWiki) {
            return [];
        }

        $repository = $this->access->repository;

        if ([] !== $repository->existingSlugs($wiki, [$slug])) {
            return [];
        }

        $close = [];
        $most = min(2, max(1, intdiv(\strlen($slug), 4)));

        foreach (array_keys($repository->titles($wiki, self::MAX_SUGGESTION_SCAN)) as $candidate) {
            $candidate = (string) $candidate;
            $distance = levenshtein($slug, $candidate);

            if ($distance <= $most) {
                $close[] = [$distance, $candidate];
            }
        }

        sort($close);
        $pages = [];

        foreach ($close as [, $candidate]) {
            $page = $repository->findBySlug($wiki, $candidate);

            if ($page instanceof Page && $this->access->readable($reader, $page)) {
                $pages[] = $page;
            }

            if (\count($pages) >= $limit) {
                break;
            }
        }

        return $pages;
    }

    /** The level name of a page, when the application names its depth. */
    public function levelOf(Page $page): ?string
    {
        return $this->levels->nameOf($page);
    }

    private function view(Page $page, ?string $reader, ?string $redirectedFrom = null): PageView
    {
        $this->access->allow(WikiAction::Read, $reader, $page->wiki(), $page);
        $revision = $this->access->repository->revision($page->id(), $page->latestRevision()) ?? throw RevisionNotFound::of($page->id(), $page->latestRevision());

        return new PageView($page, $revision, $this->levels->nameOf($page), $redirectedFrom);
    }

    private function readable(string $pageId, ?string $reader): Page
    {
        $page = $this->access->page($pageId);
        $this->access->allow(WikiAction::Read, $reader, $page->wiki(), $page);

        return $page;
    }

    private function listable(string $wiki, ?string $reader, int $limit, int $offset): string
    {
        $wiki = Identifier::wiki($wiki);
        Identifier::page($limit, $offset);
        $this->access->allow(WikiAction::Read, $reader, $wiki);

        return $wiki;
    }

    /**
     * @param list<Page> $pages
     *
     * @return list<Page>
     */
    private function filter(array $pages, ?string $reader, int $limit): array
    {
        return \array_slice(array_values(array_filter($pages, fn (Page $page): bool => $this->access->readable($reader, $page))), 0, $limit);
    }

    /**
     * Reads the store in batches until the readable pages fill the listing past the offset, the store runs out, or the
     * most pages were read.
     *
     * @param callable(int, int): list<Page> $read
     *
     * @return list<Page>
     */
    private function filtered(callable $read, ?string $reader, int $limit, int $offset): array
    {
        $readable = [];
        $from = 0;
        $size = min(Identifier::MAX_PAGE, $limit + $offset);

        while ($from < self::MAX_SCAN) {
            $batch = $read($size, $from);

            foreach ($batch as $page) {
                if ($this->access->readable($reader, $page)) {
                    $readable[] = $page;
                }
            }

            if (\count($batch) < $size || \count($readable) >= $offset + $limit) {
                break;
            }

            $from += $size;
        }

        return \array_slice($readable, $offset, $limit);
    }
}
