<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Infrastructure\Memory;

use Override;
use Phil\WikiBundle\Domain\Contract\WikiRepositoryInterface;
use Phil\WikiBundle\Domain\Model\Category;
use Phil\WikiBundle\Domain\Model\Link;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Redirect;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Domain\ValueObject\WantedPage;

/**
 * The wiki in memory, for tests and demonstrations: the objects saved are kept as they are, and lost with the process.
 * A transaction runs its work as it comes, without undoing it when it throws.
 */
final class InMemoryWikiRepository implements WikiRepositoryInterface
{
    /** @var array<string, Page> */
    private array $pages = [];

    /** @var array<string, array<int, Revision>> */
    private array $revisions = [];

    /** @var array<string, list<Link>> */
    private array $links = [];

    /** @var array<string, Redirect> */
    private array $redirects = [];

    /** @var array<string, list<Category>> */
    private array $categories = [];

    #[Override]
    public function transactional(callable $work): mixed
    {
        return $work();
    }

    #[Override]
    public function find(string $id): ?Page
    {
        return $this->pages[$id] ?? null;
    }

    #[Override]
    public function findBySlug(string $wiki, string $slug): ?Page
    {
        foreach ($this->pages as $page) {
            if ($page->wiki() === $wiki && $page->slug() === $slug) {
                return $page;
            }
        }

        return null;
    }

    #[Override]
    public function save(Page $page): void
    {
        $this->pages[$page->id()] = $page;
    }

    #[Override]
    public function remove(Page $page): void
    {
        unset($this->pages[$page->id()], $this->revisions[$page->id()], $this->links[$page->id()], $this->categories[$page->id()]);
        $this->redirects = array_filter($this->redirects, static fn (Redirect $redirect): bool => $redirect->pageId() !== $page->id());
    }

    #[Override]
    public function children(string $wiki, ?string $parentId, int $limit): array
    {
        $children = array_filter($this->pages, static fn (Page $page): bool => $page->wiki() === $wiki && $page->parentId() === $parentId);
        usort($children, static fn (Page $a, Page $b): int => [$a->position(), $a->id()] <=> [$b->position(), $b->id()]);

        return \array_slice($children, 0, $limit);
    }

    #[Override]
    public function childrenOf(string $wiki, array $parentIds, int $limit): array
    {
        $parents = array_flip($parentIds);
        $children = array_filter($this->pages, static fn (Page $page): bool => $page->wiki() === $wiki && null !== $page->parentId() && isset($parents[$page->parentId()]));
        usort($children, static fn (Page $a, Page $b): int => [$a->parentId(), $a->position(), $a->id()] <=> [$b->parentId(), $b->position(), $b->id()]);

        return \array_slice($children, 0, $limit);
    }

    #[Override]
    public function countChildren(string $wiki, ?string $parentId): int
    {
        return \count(array_filter($this->pages, static fn (Page $page): bool => $page->wiki() === $wiki && $page->parentId() === $parentId));
    }

    #[Override]
    public function recent(string $wiki, int $limit, int $offset): array
    {
        $pages = $this->inWiki($wiki);
        usort($pages, static fn (Page $a, Page $b): int => [$b->updatedAt(), $b->id()] <=> [$a->updatedAt(), $a->id()]);

        return \array_slice($pages, $offset, $limit);
    }

    #[Override]
    public function titles(string $wiki, int $limit): array
    {
        $titles = [];

        foreach ($this->inWiki($wiki) as $page) {
            $titles[$page->slug()] = $page->title();
        }

        ksort($titles, \SORT_STRING);

        return \array_slice($titles, 0, $limit, true);
    }

    #[Override]
    public function existingSlugs(string $wiki, array $slugs): array
    {
        return array_values(array_filter($slugs, fn (string $slug): bool => $this->findBySlug($wiki, $slug) instanceof Page || isset($this->redirects[$wiki."\n".$slug])));
    }

    #[Override]
    public function orphans(string $wiki, int $limit, int $offset): array
    {
        $targets = [];

        foreach ($this->links as $links) {
            foreach ($links as $link) {
                if ($link->wiki() === $wiki) {
                    $targets[$link->targetSlug()] = true;
                }
            }
        }

        $orphans = array_values(array_filter($this->inWiki($wiki), static fn (Page $page): bool => !isset($targets[$page->slug()])));

        return \array_slice($this->byTitle($orphans), $offset, $limit);
    }

    #[Override]
    public function wanted(string $wiki, array $sourceIds, int $limit, int $offset): array
    {
        /** @var array<int|string, array{string, int}> $wanted a slug of digits only is an integer key */
        $wanted = [];
        $sources = array_flip($sourceIds);
        $held = $this->held($wiki);

        foreach ($this->links as $pageId => $links) {
            if (!isset($sources[$pageId])) {
                continue;
            }

            foreach ($links as $link) {
                if ($link->wiki() !== $wiki || isset($held[$link->targetSlug()])) {
                    continue;
                }

                $wanted[$link->targetSlug()] ??= [$link->targetTitle(), 0];
                ++$wanted[$link->targetSlug()][1];
            }
        }

        $rows = [];

        foreach ($wanted as $slug => [$title, $count]) {
            $rows[] = new WantedPage((string) $slug, $title, $count);
        }

        usort($rows, static fn (WantedPage $a, WantedPage $b): int => [$b->links, $a->slug] <=> [$a->links, $b->slug]);

        return \array_slice($rows, $offset, $limit);
    }

    #[Override]
    public function wantedSources(string $wiki, int $limit, int $offset): array
    {
        $sources = [];
        $held = $this->held($wiki);

        foreach ($this->links as $pageId => $links) {
            foreach ($links as $link) {
                if (isset($this->pages[$pageId]) && $link->wiki() === $wiki && !isset($held[$link->targetSlug()])) {
                    $sources[$pageId] = $this->pages[$pageId];
                }
            }
        }

        ksort($sources, \SORT_STRING);

        return \array_slice(array_values($sources), $offset, $limit);
    }

    #[Override]
    public function bySlug(string $wiki, int $limit): array
    {
        $pages = $this->inWiki($wiki);
        usort($pages, static fn (Page $a, Page $b): int => strcmp($a->slug(), $b->slug()));

        return \array_slice($pages, 0, $limit);
    }

    #[Override]
    public function revision(string $pageId, int $number): ?Revision
    {
        return $this->revisions[$pageId][$number] ?? null;
    }

    #[Override]
    public function saveRevision(Revision $revision): void
    {
        $this->revisions[$revision->pageId()][$revision->number()] = $revision;
    }

    #[Override]
    public function history(string $pageId, int $limit, int $offset): array
    {
        $revisions = $this->revisions[$pageId] ?? [];
        krsort($revisions);

        return \array_slice(array_values($revisions), $offset, $limit);
    }

    #[Override]
    public function reassign(string $author, string $replacement): int
    {
        $changed = 0;

        foreach ($this->revisions as $revisions) {
            foreach ($revisions as $revision) {
                if ($revision->author() === $author) {
                    $revision->reassign($replacement);
                    ++$changed;
                }
            }
        }

        return $changed;
    }

    #[Override]
    public function replaceLinks(string $pageId, array $links): void
    {
        $this->links[$pageId] = $links;
    }

    #[Override]
    public function linksFrom(string $pageId): array
    {
        $links = $this->links[$pageId] ?? [];
        usort($links, static fn (Link $a, Link $b): int => strcmp($a->targetSlug(), $b->targetSlug()));

        return $links;
    }

    #[Override]
    public function linking(string $wiki, array $slugs, int $limit, int $offset): array
    {
        $linking = [];

        foreach ($this->links as $pageId => $links) {
            foreach ($links as $link) {
                if ($link->wiki() === $wiki && \in_array($link->targetSlug(), $slugs, true) && isset($this->pages[$pageId])) {
                    $linking[$pageId] = $this->pages[$pageId];
                }
            }
        }

        return \array_slice($this->byTitle(array_values($linking)), $offset, $limit);
    }

    #[Override]
    public function redirect(string $wiki, string $slug): ?Redirect
    {
        return $this->redirects[$wiki."\n".$slug] ?? null;
    }

    #[Override]
    public function saveRedirect(Redirect $redirect): void
    {
        $this->redirects[$redirect->wiki()."\n".$redirect->slug()] = $redirect;
    }

    #[Override]
    public function removeRedirect(Redirect $redirect): void
    {
        unset($this->redirects[$redirect->wiki()."\n".$redirect->slug()]);
    }

    #[Override]
    public function redirectsTo(string $pageId): array
    {
        $redirects = array_values(array_filter($this->redirects, static fn (Redirect $redirect): bool => $redirect->pageId() === $pageId));
        usort($redirects, static fn (Redirect $a, Redirect $b): int => strcmp($a->slug(), $b->slug()));

        return $redirects;
    }

    #[Override]
    public function replaceCategories(string $pageId, array $categories): void
    {
        $this->categories[$pageId] = $categories;
    }

    #[Override]
    public function categoriesOf(string $pageId): array
    {
        $categories = $this->categories[$pageId] ?? [];
        usort($categories, static fn (Category $a, Category $b): int => strcmp($a->key(), $b->key()));

        return $categories;
    }

    #[Override]
    public function inCategory(string $wiki, string $key, int $limit, int $offset): array
    {
        $pages = [];

        foreach ($this->categories as $pageId => $categories) {
            foreach ($categories as $category) {
                if ($category->wiki() === $wiki && $category->key() === $key && isset($this->pages[$pageId])) {
                    $pages[] = $this->pages[$pageId];
                }
            }
        }

        return \array_slice($this->byTitle($pages), $offset, $limit);
    }

    /**
     * The slugs a page or a redirect of the wiki holds.
     *
     * @return array<int|string, true>
     */
    private function held(string $wiki): array
    {
        $held = [];

        foreach ($this->inWiki($wiki) as $page) {
            $held[$page->slug()] = true;
        }

        foreach ($this->redirects as $redirect) {
            if ($redirect->wiki() === $wiki) {
                $held[$redirect->slug()] = true;
            }
        }

        return $held;
    }

    /**
     * @return list<Page>
     */
    private function inWiki(string $wiki): array
    {
        return array_values(array_filter($this->pages, static fn (Page $page): bool => $page->wiki() === $wiki));
    }

    /**
     * @param list<Page> $pages
     *
     * @return list<Page>
     */
    private function byTitle(array $pages): array
    {
        usort($pages, static fn (Page $a, Page $b): int => [$a->title(), $a->id()] <=> [$b->title(), $b->id()]);

        return $pages;
    }
}
